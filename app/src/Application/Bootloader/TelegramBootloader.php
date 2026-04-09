<?php

declare(strict_types=1);

namespace App\Application\Bootloader;

use App\Application\Config\TelegramConfig;
use App\Application\Container\SpiralContainerAdapter;
use Psr\Container\ContainerInterface;
use SergiX44\Nutgram\Configuration;
use SergiX44\Nutgram\Nutgram;
use Spiral\Boot\Bootloader\Bootloader;
use Spiral\Boot\DirectoriesInterface;

final class TelegramBootloader extends Bootloader
{
    protected const SINGLETONS = [
        Nutgram::class => [self::class, 'createBot'],
    ];

    public function boot(Nutgram $bot, DirectoriesInterface $dirs): void
    {
        /** @var callable(Nutgram): void $registerRoutes */
        $registerRoutes = require $dirs->get('app') . 'src/Endpoint/Telegram/routes.php';
        $registerRoutes($bot);
    }

    private function createBot(TelegramConfig $config, ContainerInterface $container): Nutgram
    {
        return new Nutgram(
            $config->getBotToken(),
            new Configuration(
                apiUrl: $config->getApiUrl() ?? Configuration::DEFAULT_API_URL,
                isLocal: $config->isLocal(),
                clientTimeout: $config->isLocal() ? 600 : 120,
                container: new SpiralContainerAdapter($container),
            ),
        );
    }
}
