<?php

declare(strict_types=1);

namespace App\UseCase\Dto;

use App\Enum\DownloadStatus;
use App\Enum\MediaType;

final readonly class UpdateDownloadDto
{
    public function __construct(
        public DownloadStatus $status,
        public ?int $fileSize = null,
        public ?string $errorMessage = null,
        public ?\DateTimeImmutable $completedAt = null,
        public ?MediaType $mediaType = null,
    ) {}
}
