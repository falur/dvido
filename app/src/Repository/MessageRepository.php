<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Message;
use Cycle\ORM\Select\Repository;

/**
 * @extends Repository<Message>
 */
final class MessageRepository extends Repository
{
    /**
     * @return list<Message>
     */
    public function findByUserPaginated(int $userId, int $limit, int $offset): array
    {
        return $this->select()
            ->where('telegramUser.id', $userId)
            ->orderBy('createdAt', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->fetchAll();
    }

    public function countByUser(int $userId): int
    {
        return $this->select()
            ->where('telegramUser.id', $userId)
            ->count();
    }
}
