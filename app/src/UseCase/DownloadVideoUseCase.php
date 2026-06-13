<?php

declare(strict_types=1);

namespace App\UseCase;

use App\Application\Config\TelegramConfig;
use App\Enum\DownloadStatus;
use App\Enum\MessageType;
use App\Service\DownloadService;
use Psr\Log\LoggerInterface;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Internal\InputFile;
use Spiral\Translator\TranslatorInterface;

final readonly class DownloadVideoUseCase
{
    public function __construct(
        private DownloadService $downloadService,
        private Nutgram $bot,
        private TranslatorInterface $translator,
        private TelegramConfig $config,
        private LoggerInterface $logger,
    ) {}

    public function execute(int $downloadId): void
    {
        // Atomic claim: returns null if another worker is already processing
        // (or has already finished) this download. Prevents the same video
        // from being downloaded and sent multiple times when a job ends up
        // queued twice — e.g. due to Telegram retrying a webhook delivery.
        $download = $this->downloadService->claimForProcessing($downloadId);

        if ($download === null) {
            $this->logger->info(\sprintf(
                'DownloadVideoUseCase: skipping #%d, already claimed',
                $downloadId,
            ));
            return;
        }

        $filePath = null;
        $infoJsonPath = null;
        $telegramDeliveryAttempted = false;

        try {
            [$filePath, $infoJsonPath] = $this->downloadVideo($download->url);
            $rawSize = \filesize($filePath);
            $fileSize = $rawSize !== false && $rawSize > 0 ? $rawSize : null;

            $this->downloadService->markDownloaded($download, $fileSize);
            $title = $this->extractTitle($infoJsonPath);

            $maxSize = $this->config->getMaxFileSize();

            if ($fileSize !== null && $fileSize > $maxSize) {
                $fileSizeMb = \intdiv($fileSize, 1024 * 1024);
                $maxSizeMb = \intdiv($maxSize, 1024 * 1024);

                $this->bot->sendMessage(
                    text: $this->translator->trans('file_too_large', [
                        'size' => $fileSizeMb,
                        'limit' => $maxSizeMb,
                    ]),
                    chat_id: $download->telegramUser->telegramId,
                );

                $this->downloadService->markFailed(
                    $download,
                    \sprintf('File too large: %d MB', $fileSizeMb),
                );

                return;
            }

            $this->downloadService->updateStatus($download, DownloadStatus::Sending);

            $file = \fopen($filePath, 'r');

            if ($file === false) {
                throw new \RuntimeException('Failed to open downloaded file: ' . $filePath);
            }

            $chatId = $download->telegramUser->telegramId;
            $telegramDeliveryAttempted = true;

            try {
                $sentMessage = $this->bot->sendVideo(
                    video: InputFile::make($file),
                    chat_id: $chatId,
                    caption: $title ?? $this->translator->trans('video_caption', ['platform' => $download->platform]),
                );
            } finally {
                \fclose($file);
            }

            $this->downloadService->createOutputMessage(
                $download,
                MessageType::Video,
                $sentMessage?->message_id,
            );

            $this->downloadService->markCompleted($download);
        } catch (\Throwable $e) {
            $this->downloadService->logError($e);

            $this->downloadService->markFailed($download, $e->getMessage());

            if ($this->shouldSendFailureNotice($telegramDeliveryAttempted)) {
                $this->bot->sendMessage(
                    text: $this->translator->trans('download_failed'),
                    chat_id: $download->telegramUser->telegramId,
                );
            }
        } finally {
            $this->downloadService->cleanupFile($filePath);
            $this->downloadService->cleanupFile($infoJsonPath);
        }
    }

    private function shouldSendFailureNotice(bool $telegramDeliveryAttempted): bool
    {
        return !$telegramDeliveryAttempted;
    }

    /**
     * @return array{0: string, 1: string|null} [videoFilePath, infoJsonPath]
     */
    private function downloadVideo(string $url): array
    {
        $this->logger->info('Downloading video from ' . $url);
        $downloadDir = $this->config->getDownloadDir();

        if (!\is_dir($downloadDir)) {
            \mkdir($downloadDir, 0755, true);
        }

        $ytDlpPath = $this->config->getYtDlpPath();
        $lastError = null;
        $networkFlags = $this->getNetworkFallbackFlags($url);

        foreach ($networkFlags as $attempt => $networkFlag) {
            $outputTemplate = $downloadDir . '/' . \uniqid('video_', true) . '.%(ext)s';
            $command = $this->buildYtDlpCommand($ytDlpPath, $outputTemplate, $url, $networkFlag);

            $process = new \Symfony\Component\Process\Process($command);
            $process->setTimeout($this->config->isLocal() ? 900 : 300);
            $process->run();

            if ($process->isSuccessful()) {
                [$file, $infoJsonPath] = $this->findDownloadedArtifacts($outputTemplate);
                $this->logger->info('Downloaded video to ' . $file);

                return [$file, $infoJsonPath];
            }

            $lastError = $process->getErrorOutput() . $process->getOutput();
            $this->cleanupDownloadAttempt($outputTemplate);

            if (!$this->isRetriableNetworkError($lastError) || $attempt === \array_key_last($networkFlags)) {
                break;
            }

            $this->logger->warning('yt-dlp network attempt failed, trying next route', [
                'network_flag' => $networkFlag ?? 'auto',
                'url' => $url,
            ]);
        }

        throw new \RuntimeException('yt-dlp failed: ' . $lastError);
    }

    /**
     * @return list<?string>
     */
    private function getNetworkFallbackFlags(string $url): array
    {
        if (!\preg_match('#(^|//)([^/]+\.)?instagram\.com/#i', $url)) {
            return [null];
        }

        return [null, '--force-ipv4', '--force-ipv6'];
    }

    /**
     * @return list<string>
     */
    private function buildYtDlpCommand(string $ytDlpPath, string $outputTemplate, string $url, ?string $networkFlag): array
    {
        $command = [
            $ytDlpPath,
            '-f', 'best[height<=480][ext=mp4]/bestvideo[height<=480][ext=mp4]+bestaudio[ext=m4a]/best[height<=480]/bestvideo[height<=480]+bestaudio/best',
            '--merge-output-format', 'mp4',
            '--max-filesize', $this->config->getMaxFileSizeFlag(),
            '--no-playlist',
            '--concurrent-fragments', '4',
            '--write-info-json',
            '--socket-timeout', '20',
            '--retries', '10',
            '--retry-sleep', 'linear=1:5:1',
            '--fragment-retries', '10',
        ];

        if ($networkFlag !== null) {
            $command[] = $networkFlag;
        }

        $cookiesPath = $this->config->getYtDlpCookiesPath();

        if ($cookiesPath !== null) {
            $command[] = '--cookies';
            $command[] = $cookiesPath;
        }

        $command[] = '-o';
        $command[] = $outputTemplate;
        $command[] = $url;

        return $command;
    }

    /**
     * @return array{0: string, 1: string|null} [videoFilePath, infoJsonPath]
     */
    private function findDownloadedArtifacts(string $outputTemplate): array
    {
        $outputPrefix = \str_replace('.%(ext)s', '', $outputTemplate);
        $files = \glob($outputPrefix . '.*');

        if ($files === false || $files === []) {
            throw new \RuntimeException('Downloaded file not found');
        }

        $videoFile = null;
        $infoJsonFile = null;

        foreach ($files as $file) {
            if (\str_ends_with($file, '.info.json')) {
                $infoJsonFile = $file;
            } else {
                $videoFile ??= $file;
            }
        }

        if ($videoFile === null) {
            throw new \RuntimeException('Downloaded video file not found');
        }

        return [$videoFile, $infoJsonFile];
    }

    private function extractTitle(?string $infoJsonPath): ?string
    {
        if ($infoJsonPath === null || !\file_exists($infoJsonPath)) {
            return null;
        }

        $json = \file_get_contents($infoJsonPath);

        if ($json === false) {
            return null;
        }

        $data = \json_decode($json, true);

        if (!\is_array($data) || !isset($data['title']) || !\is_string($data['title'])) {
            return null;
        }

        $title = \trim($data['title']);

        if ($title === '') {
            return null;
        }

        return \mb_substr($title, 0, 1024);
    }

    private function cleanupDownloadAttempt(string $outputTemplate): void
    {
        $outputPrefix = \str_replace('.%(ext)s', '', $outputTemplate);
        $files = \glob($outputPrefix . '.*');

        if ($files === false) {
            return;
        }

        foreach ($files as $file) {
            @\unlink($file);
        }
    }

    private function isRetriableNetworkError(string $errorOutput): bool
    {
        $normalizedError = \strtolower($errorOutput);
        $needles = [
            'no route to host',
            'network is unreachable',
            'couldn\'t connect to server',
            'connection timed out',
            'read timed out',
            'timed out',
            'timeout',
            'connection reset',
            'connection refused',
            'tls',
        ];

        foreach ($needles as $needle) {
            if (\str_contains($normalizedError, $needle)) {
                return true;
            }
        }

        return false;
    }
}
