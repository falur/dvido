<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MessageDirection;
use App\Enum\MessageType;
use App\Repository\MessageRepository;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;

#[Entity(repository: MessageRepository::class, table: 'messages')]
class Message
{
    #[Column(type: 'primary')]
    public int $id;

    #[BelongsTo(target: TelegramUser::class)]
    public TelegramUser $telegramUser;

    #[Column(type: 'string', typecast: MessageDirection::class)]
    public MessageDirection $direction;

    #[Column(type: 'bigInteger', nullable: true)]
    public ?int $telegramMessageId = null;

    #[Column(type: 'text', nullable: true)]
    public ?string $text = null;

    #[Column(type: 'string', typecast: MessageType::class)]
    public MessageType $type;

    #[BelongsTo(target: Download::class, nullable: true)]
    public ?Download $download = null;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }
}
