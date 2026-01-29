<?php

declare(strict_types=1);

use App\Application\Config\Platform;

return [
    'botToken' => env('TELEGRAM_BOT_TOKEN', ''),
    'webhookSecret' => env('TELEGRAM_WEBHOOK_SECRET', ''),

    'ytDlpPath' => env('YT_DLP_PATH', '/usr/local/bin/yt-dlp'),
    'downloadDir' => directory('runtime') . 'downloads',
    'maxFileSize' => 50 * 1024 * 1024, // 50 MB

    'platforms' => [
        new Platform(name: 'youtube', pattern: '#(youtube\.com|youtu\.be)#i', label: 'YouTube'),
        new Platform(name: 'tiktok', pattern: '#tiktok\.com#i', label: 'TikTok'),
        new Platform(name: 'instagram', pattern: '#instagram\.com/(reel|p)/#i', label: 'Instagram Reels'),
        new Platform(name: 'vk', pattern: '#vk\.com/video#i', label: 'VK Video'),
        new Platform(name: 'rutube', pattern: '#rutube\.ru/video/#i', label: 'Rutube'),
    ],
];
