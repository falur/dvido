<?php

declare(strict_types=1);

namespace App\UseCase\Dto;

use App\Enum\DownloadStatus;

final readonly class UpdateDownloadDto
{
    public function __construct(
        public DownloadStatus $status,
        public ?int $fileSize = null,
        public ?string $errorMessage = null,
        public ?\DateTimeImmutable $completedAt = null,
    ) {
    }
}
