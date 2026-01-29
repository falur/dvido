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
        return $this->config['botToken'];
    }

    public function getWebhookSecret(): string
    {
        return $this->config['webhookSecret'];
    }

    public function getYtDlpPath(): string
    {
        return $this->config['ytDlpPath'];
    }

    public function getDownloadDir(): string
    {
        return $this->config['downloadDir'];
    }

    public function getMaxFileSize(): int
    {
        return $this->config['maxFileSize'];
    }

    /**
     * @return Platform[]
     */
    public function getPlatforms(): array
    {
        return $this->config['platforms'];
    }
}
