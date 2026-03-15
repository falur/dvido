<?php

declare(strict_types=1);

namespace App\Service\Dto;

final readonly class VkAudioId
{
    public function __construct(
        public int $ownerId,
        public int $audioId,
        public ?string $accessKey = null,
    ) {}
}
