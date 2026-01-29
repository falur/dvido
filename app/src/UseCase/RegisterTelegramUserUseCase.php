<?php

declare(strict_types=1);

namespace App\UseCase;

use App\Entity\TelegramUser;
use App\Repository\TelegramUserRepository;
use Cycle\ORM\EntityManagerInterface;

final class RegisterTelegramUserUseCase
{
    public function __construct(
        private readonly TelegramUserRepository $repository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function execute(\SergiX44\Nutgram\Telegram\Types\User\User $user): TelegramUser
    {
        $telegramUser = $this->repository->findByTelegramId($user->id);

        if ($telegramUser === null) {
            $telegramUser = new TelegramUser();
            $telegramUser->telegramId = $user->id;
            $telegramUser->createdAt = new \DateTimeImmutable();
        }

        $telegramUser->username = $user->username;
        $telegramUser->firstName = $user->first_name;
        $telegramUser->lastName = $user->last_name;
        $telegramUser->languageCode = $user->language_code;
        $telegramUser->updatedAt = new \DateTimeImmutable();

        $this->entityManager->persist($telegramUser);
        $this->entityManager->run();

        return $telegramUser;
    }
}
