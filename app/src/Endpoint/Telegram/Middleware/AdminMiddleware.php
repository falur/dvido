<?php

declare(strict_types=1);

namespace App\Endpoint\Telegram\Middleware;

use App\Application\Config\TelegramConfig;
use SergiX44\Nutgram\Nutgram;

final readonly class AdminMiddleware
{
    public function __construct(
        private TelegramConfig $config,
    ) {}

    public function __invoke(Nutgram $bot, callable $next): void
    {
        $userId = $bot->user()?->id;

        if ($userId === null || !\in_array($userId, $this->config->getAdminIds(), true)) {
            return;
        }

        $next($bot);
    }
}
