<?php

declare(strict_types=1);

namespace App\Application\Config;

use Spiral\Core\InjectableConfig;

final class TelegramConfig extends InjectableConfig
{
    public const string CONFIG = 'telegram';

    protected array $config = [
        'botToken' => '',
        'apiUrl' => null,
        'webhookSecret' => null,
        'ytDlpPath' => 'yt-dlp',
        'ytDlpCookiesPath' => null,
        'downloadDir' => '',
        'platforms' => [],
        'adminIds' => [],
    ];

    public function getBotToken(): string
    {
        return (string) ($this->config['botToken'] ?? '');
    }

    public function getYtDlpPath(): string
    {
        return (string) ($this->config['ytDlpPath'] ?? 'yt-dlp');
    }

    public function getYtDlpCookiesPath(): ?string
    {
        $path = $this->config['ytDlpCookiesPath'] ?? null;

        return \is_string($path) && $path !== '' ? $path : null;
    }

    public function getDownloadDir(): string
    {
        return (string) ($this->config['downloadDir'] ?? '');
    }

    public function getApiUrl(): ?string
    {
        $url = $this->config['apiUrl'] ?? null;

        return \is_string($url) && $url !== '' ? $url : null;
    }

    public function getWebhookSecret(): ?string
    {
        $secret = $this->config['webhookSecret'] ?? null;

        return \is_string($secret) && $secret !== '' ? $secret : null;
    }

    public function isLocal(): bool
    {
        return $this->getApiUrl() !== null;
    }

    public function getMaxFileSize(): int
    {
        return $this->isLocal() ? 2000 * 1024 * 1024 : 50 * 1024 * 1024;
    }

    public function getMaxFileSizeFlag(): string
    {
        return $this->isLocal() ? '2000M' : '50M';
    }

    /**
     * @return list<Platform>
     */
    public function getPlatforms(): array
    {
        /** @var list<Platform> */
        return $this->config['platforms'] ?? [];
    }

    /**
     * @return list<int>
     */
    public function getAdminIds(): array
    {
        /** @var list<int> */
        return $this->config['adminIds'] ?? [];
    }
}
