<?php

declare(strict_types=1);

namespace App\Service;

use App\Application\Config\TelegramConfig;
use App\Service\Dto\VkAudioDto;
use App\Service\Dto\VkAudioId;
use Psr\Log\LoggerInterface;

final readonly class VkAudioService
{
    private const string VK_API_URL = 'https://api.vk.com/method/';
    private const string VK_API_VERSION = '5.131';

    public function __construct(
        private TelegramConfig $config,
        private LoggerInterface $logger,
    ) {}

    public function parseAudioId(string $url): VkAudioId
    {
        // Match: audio{owner_id}_{audio_id}_{access_key}
        // owner_id can be negative (community)
        if (\preg_match('#audio(-?\d+)_(\d+)(?:_([a-f0-9]+))?#i', $url, $matches)) {
            return new VkAudioId(
                ownerId: (int) $matches[1],
                audioId: (int) $matches[2],
                accessKey: $matches[3] ?? null,
            );
        }

        throw new \RuntimeException('Cannot parse VK audio ID from URL: ' . $url);
    }

    public function getAudio(VkAudioId $id, string $accessToken): VkAudioDto
    {
        $audios = $id->ownerId . '_' . $id->audioId;
        if ($id->accessKey !== null) {
            $audios .= '_' . $id->accessKey;
        }

        $url = self::VK_API_URL . 'audio.getById?' . \http_build_query([
            'audios' => $audios,
            'access_token' => $accessToken,
            'v' => self::VK_API_VERSION,
        ]);

        $this->logger->info('VK API request: audio.getById for ' . $audios);

        $response = @\file_get_contents($url);

        if ($response === false) {
            throw new \RuntimeException('VK API request failed');
        }

        $data = \json_decode($response, true);

        if (!\is_array($data)) {
            throw new \RuntimeException('VK API returned invalid JSON');
        }

        // Check for VK API errors
        if (isset($data['error'])) {
            $errorCode = (int) ($data['error']['error_code'] ?? 0);
            $errorMsg = (string) ($data['error']['error_msg'] ?? 'Unknown VK API error');

            // Token-related errors
            if (\in_array($errorCode, [5, 15, 201], true)) {
                throw new VkTokenExpiredException($errorMsg, $errorCode);
            }

            throw new \RuntimeException('VK API error: ' . $errorMsg, $errorCode);
        }

        $items = $data['response'] ?? [];

        if (!\is_array($items) || $items === []) {
            throw new \RuntimeException('VK audio not found');
        }

        $audio = $items[0];

        $audioUrl = (string) ($audio['url'] ?? '');
        if ($audioUrl === '') {
            throw new \RuntimeException('VK audio URL is empty — audio may be restricted');
        }

        return new VkAudioDto(
            url: $audioUrl,
            title: (string) ($audio['title'] ?? 'Unknown'),
            artist: (string) ($audio['artist'] ?? 'Unknown'),
            duration: (int) ($audio['duration'] ?? 0),
        );
    }

    public function downloadFile(string $audioUrl, string $destPath): void
    {
        $this->logger->info('Downloading VK audio to ' . $destPath);

        $downloadDir = \dirname($destPath);
        if (!\is_dir($downloadDir)) {
            \mkdir($downloadDir, 0755, true);
        }

        $context = \stream_context_create([
            'http' => [
                'timeout' => 300,
                'user_agent' => 'Mozilla/5.0',
            ],
        ]);

        $source = @\fopen($audioUrl, 'r', false, $context);

        if ($source === false) {
            throw new \RuntimeException('Failed to open VK audio URL for download');
        }

        $dest = @\fopen($destPath, 'w');

        if ($dest === false) {
            \fclose($source);
            throw new \RuntimeException('Failed to create destination file: ' . $destPath);
        }

        try {
            \stream_copy_to_stream($source, $dest);
        } finally {
            \fclose($source);
            \fclose($dest);
        }

        $this->logger->info('Downloaded VK audio to ' . $destPath);
    }

    public function buildOAuthUrl(): string
    {
        return 'https://oauth.vk.com/authorize?' . \http_build_query([
            'client_id' => $this->config->getVkAppId(),
            'redirect_uri' => 'https://oauth.vk.com/blank.html',
            'scope' => 'audio',
            'response_type' => 'token',
            'display' => 'page',
        ]);
    }

    /**
     * Parse access_token from VK OAuth blank.html redirect URL.
     * URL format: https://oauth.vk.com/blank.html#access_token=TOKEN&expires_in=0&user_id=12345
     */
    public function parseTokenFromUrl(string $url): string
    {
        // Token is in the URL fragment after #
        // VK tokens can be hex (old) or vk1.a.XXX format (new)
        if (\preg_match('#access_token=([a-zA-Z0-9._\-]+)#', $url, $matches)) {
            return $matches[1];
        }

        throw new \RuntimeException('Cannot parse VK access token from URL');
    }
}
