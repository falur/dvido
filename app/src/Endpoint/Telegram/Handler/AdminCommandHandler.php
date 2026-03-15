<?php

declare(strict_types=1);

namespace App\Endpoint\Telegram\Handler;

use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

final readonly class AdminCommandHandler
{
    public function __invoke(Nutgram $bot): void
    {
        $bot->sendMessage(
            text: 'Админ-панель',
            reply_markup: InlineKeyboardMarkup::make()
                ->addRow(
                    InlineKeyboardButton::make(
                        text: 'Пользователи',
                        callback_data: 'admin:users:0',
                    ),
                ),
        );
    }
}
