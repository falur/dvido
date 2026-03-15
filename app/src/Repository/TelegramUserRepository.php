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
     * Check if user has VK token via direct DB query (bypasses ORM identity map).
     */
    public function hasVkToken(int $userId): bool
    {
        $data = $this->select()
            ->where('id', $userId)
            ->buildQuery()
            ->columns('vk_access_token')
            ->fetchAll();

        return isset($data[0]['vk_access_token']) && $data[0]['vk_access_token'] !== null;
    }

    /**
     * Get VK token via direct DB query (bypasses ORM identity map).
     */
    public function getVkToken(int $userId): ?string
    {
        $data = $this->select()
            ->where('id', $userId)
            ->buildQuery()
            ->columns('vk_access_token')
            ->fetchAll();

        return $data[0]['vk_access_token'] ?? null;
    }
}
