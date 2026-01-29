<?php

declare(strict_types=1);

namespace App\UseCase;

use App\Entity\Message;
use App\UseCase\Dto\CreateMessageDto;
use Cycle\ORM\EntityManagerInterface;

final class CreateMessageUseCase
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function execute(CreateMessageDto $dto): Message
    {
        $message = new Message();
        $message->telegramUser = $dto->telegramUser;
        $message->direction = $dto->direction;
        $message->type = $dto->type;
        $message->telegramMessageId = $dto->telegramMessageId;
        $message->text = $dto->text;
        $message->download = $dto->download;

        $this->entityManager->persist($message);
        $this->entityManager->run();

        return $message;
    }
}
