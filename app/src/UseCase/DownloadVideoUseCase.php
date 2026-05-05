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

        try {
            $filePath = $this->downloadVideo($download->url);
            $rawSize = \filesize($filePath);
            $fileSize = $rawSize !== false && $rawSize > 0 ? $rawSize : null;

            $this->downloadService->markDownloaded($download, $fileSize);

            $maxSize = $this->config->getMaxFileSize();

            if ($fileSize !== null && $fileSize > $maxSize) {
                $this->bot->sendMessage(
                    text: $this->translator->trans('file_too_large', [
                        'size' => (int) ($fileSize / 1024 / 1024),
                        'limit' => (int) ($maxSize / 1024 / 1024),
                    ]),
                    chat_id: $download->telegramUser->telegramId,
                );

                $this->downloadService->markFailed(
                    $download,
                    \sprintf('File too large: %d MB', (int) ($fileSize / 1024 / 1024)),
                );

                return;
            }

            $this->downloadService->updateStatus($download, DownloadStatus::Sending);

            $file = \fopen($filePath, 'r');

            if ($file === false) {
                throw new \RuntimeException('Failed to open downloaded file: ' . $filePath);
            }

            $chatId = $download->telegramUser->telegramId;

            try {
                $sentMessage = $this->bot->sendVideo(
                    video: InputFile::make($file),
                    chat_id: $chatId,
                    caption: $this->translator->trans('video_caption', ['platform' => $download->platform]),
                );
            } finally {
                if (\is_resource($file)) {
                    \fclose($file);
                }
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

            $this->bot->sendMessage(
                text: $this->translator->trans('download_failed'),
                chat_id: $download->telegramUser->telegramId,
            );
        } finally {
            $this->downloadService->cleanupFile($filePath);
        }
    }

    private function downloadVideo(string $url): string
    {
        $this->logger->info('Downloading video from ' . $url);
        $downloadDir = $this->config->getDownloadDir();

        if (!\is_dir($downloadDir)) {
            \mkdir($downloadDir, 0755, true);
        }

        $outputTemplate = $downloadDir . '/' . \uniqid('video_', true) . '.%(ext)s';
        $ytDlpPath = $this->config->getYtDlpPath();

        $command = [
            $ytDlpPath,
            '-f', 'best[height<=480][ext=mp4]/bestvideo[height<=480][ext=mp4]+bestaudio[ext=m4a]/best[height<=480]/bestvideo[height<=480]+bestaudio/best',
            '--merge-output-format', 'mp4',
            '--max-filesize', $this->config->getMaxFileSizeFlag(),
            '--no-playlist',
            '--concurrent-fragments', '4',
            '--socket-timeout', '20',
            '--retries', '10',
            '--retry-sleep', 'linear=1:5:1',
            '--fragment-retries', '10',
        ];

        // Instagram blackholes TLS handshakes from this server's IPv4 path
        // (Client Hello goes out, no Server Hello back, connect times out).
        // The IPv6 route to www.instagram.com / *.cdninstagram.com works fine,
        // so pin Instagram traffic to v6. Other platforms are left untouched
        // because their IPv4 path is healthy and their v6 reachability is not.
        if (\stripos($url, 'instagram.com') !== false) {
            $command[] = '--force-ipv6';
        }

        $command[] = '-o';
        $command[] = $outputTemplate;
        $command[] = $url;

        $process = new \Symfony\Component\Process\Process($command);
        $process->setTimeout($this->config->isLocal() ? 900 : 300);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new \RuntimeException('yt-dlp failed: ' . $process->getErrorOutput());
        }

        $outputPrefix = \str_replace('.%(ext)s', '', $outputTemplate);
        $files = \glob($outputPrefix . '.*');

        if ($files === false || $files === []) {
            throw new \RuntimeException('Downloaded file not found');
        }

        $this->logger->info('Downloaded video to ' . $files[0]);

        return $files[0];
    }
}
