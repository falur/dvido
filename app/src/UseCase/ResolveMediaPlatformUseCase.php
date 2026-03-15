<?php

declare(strict_types=1);

namespace App\UseCase;

use App\Application\Config\TelegramConfig;
use App\UseCase\Dto\ResolvedPlatformDto;

final class ResolveMediaPlatformUseCase
{
    public function __construct(
        private readonly TelegramConfig $config,
    ) {}

    public function execute(string $url): ?ResolvedPlatformDto
    {
        foreach ($this->config->getPlatforms() as $platform) {
            if (\preg_match($platform->pattern, $url)) {
                return new ResolvedPlatformDto(
                    name: $platform->name,
                    label: $platform->label,
                    mediaType: $platform->mediaType,
                );
            }
        }

        return null;
    }
}
