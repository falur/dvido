<?php

declare(strict_types=1);

namespace App\UseCase;

use App\Entity\Download;
use App\UseCase\Dto\UpdateDownloadDto;
use Cycle\ORM\EntityManagerInterface;

final class UpdateDownloadUseCase
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {}

    public function execute(Download $download, UpdateDownloadDto $dto): Download
    {
        $download->status = $dto->status;

        if ($dto->fileSize !== null) {
            $download->fileSize = $dto->fileSize;
        }

        if ($dto->errorMessage !== null) {
            $download->errorMessage = $dto->errorMessage;
        }

        if ($dto->completedAt !== null) {
            $download->completedAt = $dto->completedAt;
        }

        if ($dto->mediaType !== null) {
            $download->mediaType = $dto->mediaType;
        }

        $this->entityManager->persist($download);
        $this->entityManager->run();

        return $download;
    }
}
