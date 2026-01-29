<?php

declare(strict_types=1);

namespace App\UseCase\Dto;

use App\Entity\TelegramUser;

final readonly class CreateDownloadDto
{
    public function __construct(
        public TelegramUser $telegramUser,
        public string $url,
        public string $platform,
    ) {
    }
}
