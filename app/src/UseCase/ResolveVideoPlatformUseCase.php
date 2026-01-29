<?php

declare(strict_types=1);

namespace App\UseCase;

use App\Application\Config\TelegramConfig;

final class ResolveVideoPlatformUseCase
{
    public function __construct(
        private readonly TelegramConfig $config,
    ) {
    }

    public function execute(string $url): ?string
    {
        foreach ($this->config->getPlatforms() as $platform) {
            if (\preg_match($platform->pattern, $url)) {
                return $platform->name;
            }
        }

        return null;
    }
}
