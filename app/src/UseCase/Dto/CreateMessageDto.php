<?php

declare(strict_types=1);

namespace App\UseCase\Dto;

use App\Entity\Download;
use App\Entity\TelegramUser;
use App\Enum\MessageDirection;
use App\Enum\MessageType;

final readonly class CreateMessageDto
{
    public function __construct(
        public TelegramUser $telegramUser,
        public MessageDirection $direction,
        public MessageType $type,
        public ?int $telegramMessageId = null,
        public ?string $text = null,
        public ?Download $download = null,
    ) {
    }
}
