<?php

declare(strict_types=1);

return [
    'greeting' => <<<'TEXT'
Hi! 👋
I'm your personal video download assistant! 📥
Just send me a link from one of the supported platforms, and I'll download the video for you! 🚀

Supported platforms:
{platforms}

Ready to work! Waiting for your link! 🔗
TEXT,
    'url_not_supported' => 'This URL is not supported. Now supported only YouTube',
    'video_queued' => 'Video added to queue. Downloading from {platform}...',
    'video_caption' => 'Video from {platform}',
    'download_failed' => 'Failed to download the video. Please try again later.',
    'file_too_large' => 'The video is too large ({size} MB). Telegram allows files up to {limit} MB.',
    'fallback_hint' => 'Please send me a video URL to download. Use /start to see supported platforms.',
];
