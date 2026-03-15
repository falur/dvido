<?php

declare(strict_types=1);

namespace App\Application\Config;

use Spiral\Core\InjectableConfig;

final class TelegramConfig extends InjectableConfig
{
    public const string CONFIG = 'telegram';

    protected array $config = [
        'botToken' => '',
        'ytDlpPath' => 'yt-dlp',
        'downloadDir' => '',
        'maxFileSize' => 50 * 1024 * 1024,
        'platforms' => [],
        'vkAppId' => '2685278',
        'vkCallbackUrl' => '',
    ];

    public function getBotToken(): string
    {
        return (string) ($this->config['botToken'] ?? '');
    }

    public function getYtDlpPath(): string
    {
        return (string) ($this->config['ytDlpPath'] ?? 'yt-dlp');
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

    public function getVkAppId(): string
    {
        return (string) ($this->config['vkAppId'] ?? '2685278');
    }

    public function getVkCallbackUrl(): string
    {
        return (string) ($this->config['vkCallbackUrl'] ?? '');
    }
}
