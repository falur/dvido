<?php

declare(strict_types=1);

namespace App\Endpoint\Console;

use App\Application\Config\TelegramConfig;
use SergiX44\Nutgram\Nutgram;
use Spiral\Console\Attribute\AsCommand;
use Spiral\Console\Attribute\Argument;
use Spiral\Console\Command;

#[AsCommand(name: 'telegram:set-webhook', description: 'Set Telegram bot webhook URL')]
final class SetWebhookCommand extends Command
{
    #[Argument(description: 'The webhook URL')]
    private string $url;

    public function __invoke(Nutgram $bot, TelegramConfig $config): int
    {
        $secretToken = $config->getWebhookSecret();

        $bot->setWebhook(
            url: $this->url,
            secret_token: $secretToken,
        );

        $this->info("Webhook set to: {$this->url}");

        if ($secretToken !== null) {
            $this->info('Webhook secret token configured.');
        }

        return self::SUCCESS;
    }
}
