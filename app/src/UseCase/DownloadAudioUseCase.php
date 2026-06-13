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

final readonly class DownloadAudioUseCase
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
        // (or has already finished) this download. See DownloadVideoUseCase
        // for the rationale.
        $download = $this->downloadService->claimForProcessing($downloadId);

        if ($download === null) {
            $this->logger->info(\sprintf(
                'DownloadAudioUseCase: skipping #%d, already claimed',
                $downloadId,
            ));
            return;
        }

        $filePath = null;
        $infoJsonPath = null;

        try {
            [$filePath, $infoJsonPath] = $this->downloadAudio($download->url);
            $rawSize = \filesize($filePath);
            $fileSize = $rawSize !== false && $rawSize > 0 ? $rawSize : null;

            $this->downloadService->markDownloaded($download, $fileSize);

            $metadata = $this->extractMetadata($infoJsonPath);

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
                $sentMessage = $this->bot->sendAudio(
                    audio: InputFile::make($file),
                    chat_id: $chatId,
                    caption: $this->translator->trans('audio_caption', ['platform' => $download->platform]),
                    title: $metadata['title'] ?? null,
                    performer: $metadata['performer'] ?? null,
                );
            } finally {
                if (\is_resource($file)) {
                    \fclose($file);
                }
            }

            $this->downloadService->createOutputMessage(
                $download,
                MessageType::Audio,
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
            $this->downloadService->cleanupFile($infoJsonPath);
        }
    }

    /**
     * @return array{0: string, 1: string|null} [audioFilePath, infoJsonPath]
     */
    private function downloadAudio(string $url): array
    {
        $this->logger->info('Downloading audio from ' . $url);
        $downloadDir = $this->config->getDownloadDir();

        if (!\is_dir($downloadDir)) {
            \mkdir($downloadDir, 0755, true);
        }

        $outputTemplate = $downloadDir . '/' . \uniqid('audio_', true) . '.%(ext)s';
        $ytDlpPath = $this->config->getYtDlpPath();

        $command = [
            $ytDlpPath,
            '-x',
            '--audio-format', 'mp3',
            '--audio-quality', '0',
            '--max-filesize', $this->config->getMaxFileSizeFlag(),
            '--no-playlist',
            '--concurrent-fragments', '4',
            '--write-info-json',
            // See DownloadVideoUseCase for the rationale behind these retry
            // flags — Instagram CDN periodically drops TLS handshakes and the
            // default back-to-back retries fall inside the same bad window.
            '--socket-timeout', '20',
            '--retries', '10',
            '--retry-sleep', 'linear=1:5:1',
            '--fragment-retries', '10',
        ];

        $cookiesPath = $this->config->getYtDlpCookiesPath();

        if ($cookiesPath !== null) {
            $command[] = '--cookies';
            $command[] = $cookiesPath;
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

        // Find the audio file (exclude .info.json)
        $allFiles = \glob($outputPrefix . '.*') ?: [];
        $audioFile = null;
        $infoJsonFile = null;

        foreach ($allFiles as $file) {
            if (\str_ends_with($file, '.info.json')) {
                $infoJsonFile = $file;
            } else {
                $audioFile = $file;
            }
        }

        if ($audioFile === null) {
            throw new \RuntimeException('Downloaded audio file not found');
        }

        $this->logger->info('Downloaded audio to ' . $audioFile);

        return [$audioFile, $infoJsonFile];
    }

    /**
     * @return array{title: ?string, performer: ?string}
     */
    private function extractMetadata(?string $infoJsonPath): array
    {
        if ($infoJsonPath === null || !\file_exists($infoJsonPath)) {
            return ['title' => null, 'performer' => null];
        }

        $json = \file_get_contents($infoJsonPath);

        if ($json === false) {
            return ['title' => null, 'performer' => null];
        }

        $data = \json_decode($json, true);

        if (!\is_array($data)) {
            return ['title' => null, 'performer' => null];
        }

        return [
            'title' => isset($data['title']) && \is_string($data['title']) ? $data['title'] : null,
            'performer' => isset($data['artist']) && \is_string($data['artist'])
                ? $data['artist']
                : (isset($data['uploader']) && \is_string($data['uploader']) ? $data['uploader'] : null),
        ];
    }
}
