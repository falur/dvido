<?php

declare(strict_types=1);

return [
    'greeting' => <<<'TEXT'
Hi! 👋
I'm your personal media download assistant! 📥
Just send me a link from one of the supported platforms, and I'll download the video or audio for you! 🚀

Supported platforms:
{platforms}

Ready to work! Waiting for your link! 🔗
TEXT,
    'url_not_supported' => <<<'TEXT'
This URL is not supported.

Supported platforms:
{platforms}
TEXT,
    'video_queued' => 'Video added to queue. Downloading from {platform}...',
    'audio_queued' => 'Audio added to queue. Downloading from {platform}...',
    'video_caption' => 'Video from {platform}',
    'audio_caption' => 'Audio from {platform}',
    'choose_media_type' => 'What would you like to download?',
    'button_video' => '🎬 Video',
    'button_audio' => '🎵 Audio',
    'download_failed' => 'Failed to download. Please try again later.',
    'file_too_large' => 'The file is too large ({size} MB). Telegram allows files up to {limit} MB.',
    'fallback_hint' => 'Please send me a URL to download. Use /start to see supported platforms.',
    'vk_auth_required' => <<<'TEXT'
To download audio from VK, please authorize your VK account.

1. Click the button below
2. Allow access on the VK page
3. Copy the entire URL from the address bar and send it to me
TEXT,
    'vk_auth_button' => '🔑 Login via VK',
    'vk_token_expired' => 'Your VK authorization has expired. Please re-authorize using the button below.',
    'vk_auth_success' => '✅ VK authorization successful! Now send me a VK audio link.',
    'vk_auth_success_with_downloads' => '✅ VK authorization successful! Downloading {count} pending audio...',
    'vk_token_invalid' => 'Could not extract VK token from the URL. Please try again.',
];
