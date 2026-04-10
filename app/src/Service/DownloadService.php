<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Download;
use App\Enum\DownloadStatus;
use App\Enum\MessageDirection;
use App\Enum\MessageType;
use App\Repository\DownloadRepository;
use App\UseCase\CreateMessageUseCase;
use App\UseCase\Dto\CreateMessageDto;
use App\UseCase\Dto\UpdateDownloadDto;
use App\UseCase\UpdateDownloadUseCase;
use Cycle\Database\DatabaseInterface;
use Psr\Log\LoggerInterface;

final readonly class DownloadService
{
    public function __construct(
        private DownloadRepository $downloadRepository,
        private UpdateDownloadUseCase $updateDownload,
        private CreateMessageUseCase $createMessage,
        private DatabaseInterface $database,
        private LoggerInterface $logger,
    ) {}

    public function getDownload(int $downloadId): Download
    {
        $download = $this->downloadRepository->findByPK($downloadId);

        if ($download === null) {
            throw new \RuntimeException(\sprintf('Download #%d not found', $downloadId));
        }

        return $download;
    }

    /**
     * Atomically transition a download from `pending` to `downloading`.
     *
     * Returns the loaded entity if this caller won the race, or null if the
     * download was already claimed (or finished) by someone else. Used as the
     * second line of defence against the same downloadId being processed twice
     * — for example when Telegram retries a webhook delivery while the first
     * job is still in flight.
     */
    public function claimForProcessing(int $downloadId): ?Download
    {
        $affected = $this->database->execute(
            'UPDATE downloads SET status = ? WHERE id = ? AND status = ?',
            [
                DownloadStatus::Downloading->value,
                $downloadId,
                DownloadStatus::Pending->value,
            ],
        );

        if ($affected === 0) {
            return null;
        }

        return $this->getDownload($downloadId);
    }

    public function updateStatus(Download $download, DownloadStatus $status): void
    {
        $this->updateDownload->execute($download, new UpdateDownloadDto(
            status: $status,
        ));
    }

    public function markDownloaded(Download $download, int|null $fileSize): void
    {
        $this->updateDownload->execute($download, new UpdateDownloadDto(
            status: DownloadStatus::Downloaded,
            fileSize: $fileSize,
        ));
    }

    public function markCompleted(Download $download): void
    {
        $this->updateDownload->execute($download, new UpdateDownloadDto(
            status: DownloadStatus::Sent,
            completedAt: new \DateTimeImmutable(),
        ));
    }

    public function markFailed(Download $download, string $errorMessage): void
    {
        $this->updateDownload->execute($download, new UpdateDownloadDto(
            status: DownloadStatus::Failed,
            errorMessage: $errorMessage,
        ));
    }

    public function createOutputMessage(
        Download $download,
        MessageType $type,
        ?int $telegramMessageId = null,
    ): void {
        $this->createMessage->execute(new CreateMessageDto(
            telegramUser: $download->telegramUser,
            direction: MessageDirection::Outgoing,
            type: $type,
            telegramMessageId: $telegramMessageId,
            download: $download,
        ));
    }

    public function cleanupFile(?string $filePath): void
    {
        if ($filePath !== null && \file_exists($filePath)) {
            @\unlink($filePath);
        }
    }

    public function logError(\Throwable $e): void
    {
        $this->logger->error($e->getMessage(), $e->getTrace());
    }
}
