<?php

declare(strict_types=1);

namespace App\Application\Config;

use Spiral\Core\InjectableConfig;

final class TelegramConfig extends InjectableConfig
{
    public const string CONFIG = 'telegram';

    protected array $config = [
        'botToken' => '',
        'webhookSecret' => '',
        'ytDlpPath' => '/usr/local/bin/yt-dlp',
        'downloadDir' => '',
        'maxFileSize' => 50 * 1024 * 1024,
        'platforms' => [],
    ];

    public function getBotToken(): string
    {
        return (string) ($this->config['botToken'] ?? '');
    }

    public function getWebhookSecret(): string
    {
        return (string) ($this->config['webhookSecret'] ?? '');
    }

    public function getYtDlpPath(): string
    {
        return (string) ($this->config['ytDlpPath'] ?? '/usr/local/bin/yt-dlp');
    }

    public function getDownloadDir(): string
    {
        return (string) ($this->config['downloadDir'] ?? '');
    }

    public function getMaxFileSize(): int
    {
        return (int) ($this->config['maxFileSize'] ?? 50 * 1024 * 1024);
    }

    /**
     * @return list<Platform>
     */
    public function getPlatforms(): array
    {
        /** @var list<Platform> */
        return $this->config['platforms'] ?? [];
    }
}
