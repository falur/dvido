<?php

declare(strict_types=1);

namespace App\UseCase\Dto;

use App\Enum\MediaType;

final readonly class ResolvedPlatformDto
{
    public function __construct(
        public string $name,
        public string $label,
        public ?MediaType $mediaType,
    ) {}
}
