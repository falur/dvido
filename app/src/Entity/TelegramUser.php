<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TelegramUserRepository;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\HasMany;
use Cycle\Annotated\Annotation\Table\Index;

#[Entity(repository: TelegramUserRepository::class, table: 'telegram_users')]
#[Index(columns: ['telegram_id'], unique: true)]
class TelegramUser
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'bigInteger')]
    public int $telegramId;

    #[Column(type: 'string', nullable: true)]
    public ?string $username = null;

    #[Column(type: 'string')]
    public string $firstName;

    #[Column(type: 'string', nullable: true)]
    public ?string $lastName = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $languageCode = null;

    #[Column(type: 'text', nullable: true)]
    public ?string $vkAccessToken = null;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $updatedAt;

    #[HasMany(target: Download::class)]
    public iterable $downloads = [];

    #[HasMany(target: Message::class)]
    public iterable $messages = [];

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }
}
