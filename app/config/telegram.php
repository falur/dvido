<?php

declare(strict_types=1);

use App\Application\Config\Platform;
use App\Enum\MediaType;

return [
    'botToken' => env('TELEGRAM_BOT_TOKEN', ''),
    'apiUrl' => env('TELEGRAM_API_URL', '') ?: null,
    'webhookSecret' => env('TELEGRAM_WEBHOOK_SECRET', '') ?: null,
    'adminIds' => \array_filter(
        \array_map('intval', \explode(',', env('ADMIN_IDS', ''))),
        static fn(int $id): bool => $id > 0,
    ),

    'ytDlpPath' => env('YT_DLP_PATH', '/usr/local/bin/yt-dlp'),
    'ytDlpCookiesPath' => env('YT_DLP_COOKIES_PATH', '') ?: null,
    'downloadDir' => directory('runtime') . 'downloads',
    // IMPORTANT: Order matters! More specific patterns MUST come before general ones.
    // Audio-specific patterns (music.youtube.com) must precede general (youtube.com).
    'platforms' => [
        new Platform(name: 'youtube_music', pattern: '#music\.youtube\.com#i', label: 'YouTube Music', mediaType: MediaType::Audio),
        new Platform(name: 'youtube', pattern: '#(youtube\.com|youtu\.be)#i', label: 'YouTube', mediaType: null),
        new Platform(name: 'vk', pattern: '#(?:vk\.com|vkvideo\.ru)/video#i', label: 'VK Video', mediaType: null),
        new Platform(name: 'tiktok', pattern: '#tiktok\.com#i', label: 'TikTok', mediaType: MediaType::Video),
        new Platform(name: 'instagram', pattern: '#instagram\.com/(share/)?stories/#i', label: 'Instagram Stories', mediaType: MediaType::Video),
        new Platform(name: 'instagram', pattern: '#instagram\.com/(share/)?(reels?|p|tv)/#i', label: 'Instagram Reels / Posts', mediaType: MediaType::Video),
        new Platform(name: 'rutube', pattern: '#rutube\.ru/video/#i', label: 'Rutube', mediaType: MediaType::Video),
        new Platform(name: 'soundcloud', pattern: '#soundcloud\.com/#i', label: 'SoundCloud', mediaType: MediaType::Audio),
        new Platform(name: 'vimeo', pattern: '#vimeo\.com/#i', label: 'Vimeo', mediaType: MediaType::Video),
        new Platform(name: 'bandcamp', pattern: '#[a-z0-9-]+\.bandcamp\.com/#i', label: 'Bandcamp', mediaType: MediaType::Audio),
    ],
];
