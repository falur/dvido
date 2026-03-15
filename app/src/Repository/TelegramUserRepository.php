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

    /**
     * @return list<TelegramUser>
     */
    public function findPaginated(int $limit, int $offset): array
    {
        return $this->select()
            ->orderBy('createdAt', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->fetchAll();
    }

    public function count(): int
    {
        return $this->select()->count();
    }

}
