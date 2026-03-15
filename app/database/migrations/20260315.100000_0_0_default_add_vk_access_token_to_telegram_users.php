<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultAddVkAccessTokenToTelegramUsers extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('telegram_users')
            ->addColumn('vk_access_token', 'text', [
                'nullable' => true,
                'defaultValue' => null,
                'comment' => '',
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('telegram_users')
            ->dropColumn('vk_access_token')
            ->update();
    }
}
