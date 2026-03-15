<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\TelegramUser;
use Cycle\ORM\Select\Repository;

/**
 * @extends Repository<TelegramUser>
 */
final class TelegramUserRepository extends Repository
{
    public function findByTelegramId(int $telegramId): ?TelegramUser
    {
        return $this->findOne(['telegramId' => $telegramId]);
    }

}
