<?php

declare(strict_types=1);

namespace App\UseCase;

use App\Application\Config\TelegramConfig;
use App\Entity\Download;
use App\Enum\DownloadStatus;
use App\Enum\MessageDirection;
use App\Enum\MessageType;
use App\Repository\DownloadRepository;
use App\UseCase\Dto\CreateMessageDto;
use App\UseCase\Dto\UpdateDownloadDto;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Internal\InputFile;
use Spiral\Translator\TranslatorInterface;

final readonly class DownloadVideoUseCase
{
    public function __construct(
        private DownloadRepository $downloadRepository,
        private UpdateDownloadUseCase $updateDownload,
        private CreateMessageUseCase $createMessage,
        private Nutgram $bot,
        private TranslatorInterface $translator,
        private TelegramConfig $config,
    ) {}

    public function execute(int $downloadId): void
    {
        $download = $this->downloadRepository->findByPK($downloadId);

        if ($download === null) {
            throw new \RuntimeException(\sprintf('Download #%d not found', $downloadId));
        }

        try {
            [$filePath, $fileSize] = $this->executeDownloadFile($download);

            $this->executeSendFileToTelegram($download, $filePath, $fileSize);
        } catch (\Throwable $e) {
            $chatId = $download->telegramUser->telegramId;

            $this->updateDownload->execute($download, new UpdateDownloadDto(
                status: DownloadStatus::Failed,
                errorMessage: $e->getMessage(),
            ));

            $this->bot->sendMessage(
                text: $this->translator->trans('download_failed'),
                chat_id: $chatId,
            );

            if (isset($filePath) && \file_exists($filePath)) {
                @\unlink($filePath);
            }
        }
    }

    private function executeSendFileToTelegram(Download $download, string $filePath, int|null $fileSize): void
    {
        $this->updateDownload->execute($download, new UpdateDownloadDto(
            status: DownloadStatus::Sending,
        ));

        $file = \fopen($filePath, 'r');

        if ($file === false) {
            throw new \RuntimeException('Failed to open downloaded file: ' . $filePath);
        }

        $chatId = $download->telegramUser->telegramId;

        try {
            if ($fileSize !== null && $fileSize <= $this->config->getMaxFileSize()) {
                $sentMessage = $this->bot->sendVideo(
                    video: InputFile::make($file),
                    chat_id: $chatId,
                    caption: $this->translator->trans('video_caption', ['platform' => $download->platform]),
                );
            } else {
                $sentMessage = $this->bot->sendDocument(
                    document: InputFile::make($file),
                    chat_id: $chatId,
                    caption: $this->translator->trans('video_caption', ['platform' => $download->platform]),
                );
            }
        } finally {
            \fclose($file);
        }

        $messageType = $fileSize !== null && $fileSize <= $this->config->getMaxFileSize()
            ? MessageType::Video
            : MessageType::Document;

        $this->createMessage->execute(new CreateMessageDto(
            telegramUser: $download->telegramUser,
            direction: MessageDirection::Outgoing,
            type: $messageType,
            telegramMessageId: $sentMessage?->message_id,
            download: $download,
        ));

        $this->updateDownload->execute($download, new UpdateDownloadDto(
            status: DownloadStatus::Sent,
            completedAt: new \DateTimeImmutable(),
        ));

        @\unlink($filePath);
    }

    /**
     * @return array{0: string, 1: int|null}
     */
    private function executeDownloadFile(Download $download): array
    {
        $this->updateDownload->execute($download, new UpdateDownloadDto(
            status: DownloadStatus::Downloading,
        ));

        $filePath = $this->downloadVideo($download->url);
        $rawSize = \filesize($filePath);
        $fileSize = $rawSize !== false && $rawSize > 0 ? $rawSize : null;

        $this->updateDownload->execute($download, new UpdateDownloadDto(
            status: DownloadStatus::Downloaded,
            fileSize: $fileSize,
        ));

        return [$filePath, $fileSize];
    }

    private function downloadVideo(string $url): string
    {
        $downloadDir = $this->config->getDownloadDir();

        if (!\is_dir($downloadDir)) {
            \mkdir($downloadDir, 0755, true);
        }

        $outputTemplate = $downloadDir . '/' . \uniqid('video_', true) . '.%(ext)s';
        $ytDlpPath = $this->config->getYtDlpPath();

        $command = [
            $ytDlpPath,
            '--max-filesize', '50M',
            '--no-playlist',
            '-o', $outputTemplate,
            '--merge-output-format', 'mp4',
            $url,
        ];

        $process = new \Symfony\Component\Process\Process($command);
        $process->setTimeout(300);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new \RuntimeException('yt-dlp failed: ' . $process->getErrorOutput());
        }

        $outputPrefix = \str_replace('.%(ext)s', '', $outputTemplate);
        $files = \glob($outputPrefix . '.*');

        if ($files === false || $files === []) {
            throw new \RuntimeException('Downloaded file not found');
        }

        return $files[0];
    }
}
