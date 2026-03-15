<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\DownloadStatus;
use App\Enum\MediaType;
use App\Repository\DownloadRepository;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Relation\HasMany;

#[Entity(repository: DownloadRepository::class, table: 'downloads')]
class Download
{
    #[Column(type: 'primary')]
    public int $id;

    #[BelongsTo(target: TelegramUser::class)]
    public TelegramUser $telegramUser;

    #[Column(type: 'string')]
    public string $url;

    #[Column(type: 'string')]
    public string $platform;

    #[Column(type: 'string', nullable: true, typecast: MediaType::class)]
    public ?MediaType $mediaType = null;

    #[Column(type: 'string', typecast: DownloadStatus::class)]
    public DownloadStatus $status = DownloadStatus::Pending;

    #[Column(type: 'text', nullable: true)]
    public ?string $errorMessage = null;

    #[Column(type: 'bigInteger', nullable: true)]
    public ?int $fileSize = null;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $completedAt = null;

    #[HasMany(target: Message::class, nullable: true)]
    public iterable $messages = [];

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }
}
