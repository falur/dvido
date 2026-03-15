<?php

declare(strict_types=1);

namespace App\Service\Dto;

final readonly class VkAudioDto
{
    public function __construct(
        public string $url,
        public string $title,
        public string $artist,
        public int $duration,
    ) {}
}
