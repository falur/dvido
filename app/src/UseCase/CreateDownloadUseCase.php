<?php

declare(strict_types=1);

namespace App\UseCase;

use App\Entity\Download;
use App\UseCase\Dto\CreateDownloadDto;
use Cycle\ORM\EntityManagerInterface;

final class CreateDownloadUseCase
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {}

    public function execute(CreateDownloadDto $dto): Download
    {
        $download = new Download();
        $download->telegramUser = $dto->telegramUser;
        $download->url = $dto->url;
        $download->platform = $dto->platform;
        $download->mediaType = $dto->mediaType;

        $this->entityManager->persist($download);
        $this->entityManager->run();

        return $download;
    }
}
