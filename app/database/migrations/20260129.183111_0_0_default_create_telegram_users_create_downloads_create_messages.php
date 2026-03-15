<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefault0555d557cd79634d56a6f158c2e9d8a8 extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('telegram_users')
            ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('telegram_id', 'bigInteger', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('username', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
            ->addColumn('first_name', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
            ->addColumn('last_name', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
            ->addColumn('language_code', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'defaultValue' => null,
                'withTimezone' => false,
                'comment' => '',
            ])
            ->addColumn('updated_at', 'datetime', [
                'nullable' => false,
                'defaultValue' => null,
                'withTimezone' => false,
                'comment' => '',
            ])
            ->addIndex(['telegram_id'], ['name' => 'telegram_users_index_telegram_id_697ba76fae870', 'unique' => true])
            ->setPrimaryKeys(['id'])
            ->create();
        $this->table('downloads')
            ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('url', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
            ->addColumn('platform', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
            ->addColumn('status', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
            ->addColumn('error_message', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('file_size', 'bigInteger', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'defaultValue' => null,
                'withTimezone' => false,
                'comment' => '',
            ])
            ->addColumn('completed_at', 'datetime', [
                'nullable' => true,
                'defaultValue' => null,
                'withTimezone' => false,
                'comment' => '',
            ])
            ->addColumn('telegramUser_id', 'integer', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->addIndex(['telegramUser_id'], ['name' => 'downloads_index_telegramuser_id_697ba76fae697', 'unique' => false])
            ->addForeignKey(['telegramUser_id'], 'telegram_users', ['id'], [
                'name' => 'downloads_foreign_telegramuser_id_697ba76fae6a0',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->setPrimaryKeys(['id'])
            ->create();
        $this->table('messages')
            ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('direction', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
            ->addColumn('telegram_message_id', 'bigInteger', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('text', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('type', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'defaultValue' => null,
                'withTimezone' => false,
                'comment' => '',
            ])
            ->addColumn('telegramUser_id', 'integer', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('download_id', 'integer', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
            ->addIndex(['telegramUser_id'], ['name' => 'messages_index_telegramuser_id_697ba76fae7a1', 'unique' => false])
            ->addIndex(['download_id'], ['name' => 'messages_index_download_id_697ba76fae7cc', 'unique' => false])
            ->addForeignKey(['telegramUser_id'], 'telegram_users', ['id'], [
                'name' => 'messages_foreign_telegramuser_id_697ba76fae7a6',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['download_id'], 'downloads', ['id'], [
                'name' => 'messages_foreign_download_id_697ba76fae7d0',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('messages')->drop();
        $this->table('downloads')->drop();
        $this->table('telegram_users')->drop();
    }
}
