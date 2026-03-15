<?php

declare(strict_types=1);

namespace App\UseCase\Dto;

use App\Entity\TelegramUser;
use App\Enum\MediaType;

final readonly class CreateDownloadDto
{
    public function __construct(
        public TelegramUser $telegramUser,
        public string $url,
        public string $platform,
        public ?MediaType $mediaType = null,
    ) {}
}
