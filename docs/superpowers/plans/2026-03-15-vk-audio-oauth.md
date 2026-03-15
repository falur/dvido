# VK Audio OAuth Implementation Plan

> **For agentic workers:** REQUIRED: Use superpowers:subagent-driven-development (if subagents available) or superpowers:executing-plans to implement this plan. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add per-user VK OAuth so the bot can download VK audio via VK API instead of yt-dlp.

**Architecture:** Implicit OAuth flow via Kate Mobile app_id. JS callback page extracts token from URL fragment, POSTs to server. Server stores encrypted token per user, downloads audio via VK API `audio.getById`. Separate `DownloadVkAudioUseCase` with `VkAudioService`.

**Tech Stack:** PHP 8.5+, Spiral Framework (Encrypter, Router), Nutgram, Cycle ORM, VK API v5.131

**Spec:** `docs/superpowers/specs/2026-03-15-vk-audio-oauth-design.md`

---

## Chunk 1: Config, DB, Entity, DTOs

### Task 1: Add VK config to TelegramConfig

**Files:**
- Modify: `app/config/telegram.php`
- Modify: `app/src/Application/Config/TelegramConfig.php`
- Modify: `.env.sample`

- [ ] **Step 1: Add VK env vars to .env.sample**

Append after `DOWNLOAD_DIR=runtime/downloads` line in `.env.sample`:

```
# VK OAuth
VK_APP_ID=2685278
VK_CALLBACK_URL=https://your-domain.com/vk/callback
```

- [ ] **Step 2: Add VK config to telegram.php**

In `app/config/telegram.php`, add after `'maxFileSize'` line (line 13):

```php
    'vkAppId' => env('VK_APP_ID', '2685278'),
    'vkCallbackUrl' => env('VK_CALLBACK_URL', ''),
```

- [ ] **Step 3: Add getters to TelegramConfig**

In `app/src/Application/Config/TelegramConfig.php`, add to the `$config` defaults array (after `'platforms' => []`):

```php
        'vkAppId' => '2685278',
        'vkCallbackUrl' => '',
```

And add getter methods before the closing `}`:

```php
    public function getVkAppId(): string
    {
        return (string) ($this->config['vkAppId'] ?? '2685278');
    }

    public function getVkCallbackUrl(): string
    {
        return (string) ($this->config['vkCallbackUrl'] ?? '');
    }
```

- [ ] **Step 4: Commit**

```bash
git add app/config/telegram.php app/src/Application/Config/TelegramConfig.php .env.sample
git commit -m "feat: add VK OAuth config (vkAppId, vkCallbackUrl)"
```

---

### Task 2: Add vkAccessToken to TelegramUser entity + migration

**Files:**
- Modify: `app/src/Entity/TelegramUser.php`
- Create: `app/database/migrations/20260315.100000_0_0_default_add_vk_access_token_to_telegram_users.php`

- [ ] **Step 1: Add vkAccessToken property to TelegramUser**

In `app/src/Entity/TelegramUser.php`, add after line 33 (`public ?string $languageCode = null;`):

```php
    #[Column(type: 'text', nullable: true)]
    public ?string $vkAccessToken = null;
```

- [ ] **Step 2: Create migration**

Create `app/database/migrations/20260315.100000_0_0_default_add_vk_access_token_to_telegram_users.php`:

```php
<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultAddVkAccessTokenToTelegramUsers extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('telegram_users')
            ->addColumn('vk_access_token', 'text', [
                'nullable' => true,
                'defaultValue' => null,
                'comment' => '',
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('telegram_users')
            ->dropColumn('vk_access_token')
            ->update();
    }
}
```

- [ ] **Step 3: Commit**

```bash
git add app/src/Entity/TelegramUser.php app/database/migrations/20260315.100000_0_0_default_add_vk_access_token_to_telegram_users.php
git commit -m "feat: add vk_access_token to TelegramUser entity and migration"
```

---

### Task 3: Add localization keys

**Files:**
- Modify: `app/locale/en/messages.en.php`
- Modify: `app/locale/ru/messages.ru.php`

- [ ] **Step 1: Add EN keys**

In `app/locale/en/messages.en.php`, add before the closing `];`:

```php
    'vk_auth_required' => 'To download audio from VK, please authorize your VK account.',
    'vk_auth_button' => '🔑 Login via VK',
    'vk_token_expired' => 'Your VK authorization has expired. Please re-authorize.',
```

- [ ] **Step 2: Add RU keys**

In `app/locale/ru/messages.ru.php`, add before the closing `];`:

```php
    'vk_auth_required' => 'Для скачивания аудио из VK необходимо авторизоваться.',
    'vk_auth_button' => '🔑 Войти через VK',
    'vk_token_expired' => 'Авторизация VK истекла. Пожалуйста, авторизуйтесь заново.',
```

- [ ] **Step 3: Commit**

```bash
git add app/locale/en/messages.en.php app/locale/ru/messages.ru.php
git commit -m "feat: add VK auth localization keys"
```

---

### Task 4: Create VK DTOs

**Files:**
- Create: `app/src/Service/Dto/VkAudioId.php`
- Create: `app/src/Service/Dto/VkAudioDto.php`

- [ ] **Step 1: Create VkAudioId**

```php
<?php

declare(strict_types=1);

namespace App\Service\Dto;

final readonly class VkAudioId
{
    public function __construct(
        public int $ownerId,
        public int $audioId,
        public ?string $accessKey = null,
    ) {}
}
```

- [ ] **Step 2: Create VkAudioDto**

```php
<?php

declare(strict_types=1);

namespace App\Service\Dto;

final readonly class VkAudioDto
{
    public function __construct(
        public string $url,
        public string $title,
        public string $artist,
        public int $duration,
    ) {}
}
```

- [ ] **Step 3: Commit**

```bash
git add app/src/Service/Dto/VkAudioId.php app/src/Service/Dto/VkAudioDto.php
git commit -m "feat: add VkAudioId and VkAudioDto"
```

---

## Chunk 2: VkAudioService, UseCase, Job

### Task 5: Create VkAudioService

**Files:**
- Create: `app/src/Service/VkAudioService.php`

- [ ] **Step 1: Create VkAudioService**

```php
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

    public function buildOAuthUrl(string $encryptedState): string
    {
        return 'https://oauth.vk.com/authorize?' . \http_build_query([
            'client_id' => $this->config->getVkAppId(),
            'redirect_uri' => $this->config->getVkCallbackUrl(),
            'scope' => 'audio',
            'response_type' => 'token',
            'state' => $encryptedState,
        ]);
    }
}
```

- [ ] **Step 2: Create VkTokenExpiredException**

Create `app/src/Service/VkTokenExpiredException.php`:

```php
<?php

declare(strict_types=1);

namespace App\Service;

final class VkTokenExpiredException extends \RuntimeException
{
}
```

- [ ] **Step 3: Commit**

```bash
git add app/src/Service/VkAudioService.php app/src/Service/VkTokenExpiredException.php
git commit -m "feat: add VkAudioService with VK API integration"
```

---

### Task 6: Create DownloadVkAudioUseCase

**Files:**
- Create: `app/src/UseCase/DownloadVkAudioUseCase.php`

- [ ] **Step 1: Create the UseCase**

```php
<?php

declare(strict_types=1);

namespace App\UseCase;

use App\Application\Config\TelegramConfig;
use App\Enum\DownloadStatus;
use App\Enum\MessageType;
use App\Repository\TelegramUserRepository;
use App\Service\DownloadService;
use App\Service\VkAudioService;
use App\Service\VkTokenExpiredException;
use Cycle\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Internal\InputFile;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;
use Spiral\Encrypter\EncrypterInterface;
use Spiral\Translator\TranslatorInterface;

final readonly class DownloadVkAudioUseCase
{
    public function __construct(
        private DownloadService $downloadService,
        private VkAudioService $vkAudioService,
        private Nutgram $bot,
        private TranslatorInterface $translator,
        private TelegramConfig $config,
        private EncrypterInterface $encrypter,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
    ) {}

    public function execute(int $downloadId): void
    {
        $download = $this->downloadService->getDownload($downloadId);
        $filePath = null;

        try {
            // Get and decrypt VK token
            $encryptedToken = $download->telegramUser->vkAccessToken;

            if ($encryptedToken === null) {
                $this->downloadService->markFailed($download, 'VK token not found');
                $this->bot->sendMessage(
                    text: $this->translator->trans('vk_auth_required'),
                    chat_id: $download->telegramUser->telegramId,
                );
                return;
            }

            $accessToken = $this->encrypter->decrypt($encryptedToken);

            // Parse audio ID from URL
            $audioId = $this->vkAudioService->parseAudioId($download->url);

            // Get audio data from VK API
            $audioData = $this->vkAudioService->getAudio($audioId, $accessToken);

            // Download the file
            $this->downloadService->updateStatus($download, DownloadStatus::Downloading);

            $downloadDir = $this->config->getDownloadDir();
            if (!\is_dir($downloadDir)) {
                \mkdir($downloadDir, 0755, true);
            }

            $filePath = $downloadDir . '/' . \uniqid('vk_audio_', true) . '.mp3';
            $this->vkAudioService->downloadFile($audioData->url, $filePath);

            $rawSize = \filesize($filePath);
            $fileSize = $rawSize !== false && $rawSize > 0 ? $rawSize : null;

            $this->downloadService->markDownloaded($download, $fileSize);

            // Check file size
            $maxSize = $this->config->getMaxFileSize();
            if ($fileSize !== null && $fileSize > $maxSize) {
                $this->bot->sendMessage(
                    text: $this->translator->trans('file_too_large', [
                        'size' => (int) ($fileSize / 1024 / 1024),
                        'limit' => (int) ($maxSize / 1024 / 1024),
                    ]),
                    chat_id: $download->telegramUser->telegramId,
                );
                $this->downloadService->markFailed(
                    $download,
                    \sprintf('File too large: %d MB', (int) ($fileSize / 1024 / 1024)),
                );
                return;
            }

            // Send audio
            $this->downloadService->updateStatus($download, DownloadStatus::Sending);

            $file = \fopen($filePath, 'r');
            if ($file === false) {
                throw new \RuntimeException('Failed to open downloaded file: ' . $filePath);
            }

            try {
                $sentMessage = $this->bot->sendAudio(
                    audio: InputFile::make($file),
                    chat_id: $download->telegramUser->telegramId,
                    caption: $this->translator->trans('audio_caption', ['platform' => $download->platform]),
                    title: $audioData->title,
                    performer: $audioData->artist,
                );
            } finally {
                if (\is_resource($file)) {
                    \fclose($file);
                }
            }

            $this->downloadService->createOutputMessage(
                $download,
                MessageType::Audio,
                $sentMessage?->message_id,
            );

            $this->downloadService->markCompleted($download);
        } catch (VkTokenExpiredException $e) {
            $this->downloadService->logError($e);
            $this->downloadService->markFailed($download, $e->getMessage());

            // Clear expired token
            $download->telegramUser->vkAccessToken = null;
            $this->entityManager->persist($download->telegramUser);
            $this->entityManager->run();

            // Send re-auth message
            $state = $this->encrypter->encrypt(\json_encode([
                'telegram_user_id' => $download->telegramUser->telegramId,
                'download_id' => $download->id,
                'timestamp' => \time(),
            ]));

            $oauthUrl = $this->vkAudioService->buildOAuthUrl($state);

            $this->bot->sendMessage(
                text: $this->translator->trans('vk_token_expired'),
                chat_id: $download->telegramUser->telegramId,
                reply_markup: InlineKeyboardMarkup::make()
                    ->addRow(
                        InlineKeyboardButton::make(
                            text: $this->translator->trans('vk_auth_button'),
                            url: $oauthUrl,
                        ),
                    ),
            );
        } catch (\Throwable $e) {
            $this->downloadService->logError($e);
            $this->downloadService->markFailed($download, $e->getMessage());

            $this->bot->sendMessage(
                text: $this->translator->trans('download_failed'),
                chat_id: $download->telegramUser->telegramId,
            );
        } finally {
            $this->downloadService->cleanupFile($filePath);
        }
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add app/src/UseCase/DownloadVkAudioUseCase.php
git commit -m "feat: add DownloadVkAudioUseCase with VK API download and token expiry handling"
```

---

### Task 7: Create DownloadVkAudioJob + Payload

**Files:**
- Create: `app/src/Endpoint/Job/DownloadVkAudioJob.php`
- Create: `app/src/Endpoint/Job/DownloadVkAudioPayload.php`

- [ ] **Step 1: Create DownloadVkAudioPayload**

```php
<?php

declare(strict_types=1);

namespace App\Endpoint\Job;

final readonly class DownloadVkAudioPayload
{
    public function __construct(
        public int $downloadId,
    ) {}

    /**
     * @param array{downloadId: int|string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            downloadId: (int) $data['downloadId'],
        );
    }

    /**
     * @return array{downloadId: int}
     */
    public function toArray(): array
    {
        return [
            'downloadId' => $this->downloadId,
        ];
    }
}
```

- [ ] **Step 2: Create DownloadVkAudioJob**

```php
<?php

declare(strict_types=1);

namespace App\Endpoint\Job;

use App\UseCase\DownloadVkAudioUseCase;
use Spiral\Queue\JobHandler;

final class DownloadVkAudioJob extends JobHandler
{
    public function invoke(DownloadVkAudioUseCase $useCase, array $payload): void
    {
        $dto = DownloadVkAudioPayload::fromArray($payload);

        $useCase->execute($dto->downloadId);
    }
}
```

- [ ] **Step 3: Commit**

```bash
git add app/src/Endpoint/Job/DownloadVkAudioJob.php app/src/Endpoint/Job/DownloadVkAudioPayload.php
git commit -m "feat: add DownloadVkAudioJob and Payload"
```

---

## Chunk 3: OAuth Controller, Callback Page, Handler Updates

### Task 8: Create VkAuthController (callback + token endpoint)

**Files:**
- Create: `app/src/Endpoint/Web/VkAuthController.php`

- [ ] **Step 1: Create VkAuthController**

```php
<?php

declare(strict_types=1);

namespace App\Endpoint\Web;

use App\Endpoint\Job\DownloadVkAudioJob;
use App\Endpoint\Job\DownloadVkAudioPayload;
use App\Repository\DownloadRepository;
use App\Repository\TelegramUserRepository;
use Cycle\ORM\EntityManagerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Spiral\Encrypter\EncrypterInterface;
use Spiral\Http\ResponseWrapper;
use Spiral\Queue\QueueInterface;
use Spiral\Router\Annotation\Route;
use Spiral\Views\ViewsInterface;

final class VkAuthController
{
    public function __construct(
        private readonly ResponseWrapper $response,
        private readonly EncrypterInterface $encrypter,
        private readonly TelegramUserRepository $userRepository,
        private readonly DownloadRepository $downloadRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly QueueInterface $queue,
        private readonly ViewsInterface $views,
    ) {}

    #[Route(route: '/vk/callback', name: 'vk.callback', methods: ['GET'])]
    public function callback(): ResponseInterface
    {
        return $this->response->html(
            $this->views->render('vk-callback'),
        );
    }

    #[Route(route: '/api/vk/token', name: 'vk.token', methods: ['POST'])]
    public function token(ServerRequestInterface $request): ResponseInterface
    {
        $body = (string) $request->getBody();
        $data = \json_decode($body, true);

        if (!\is_array($data)) {
            return $this->response->json(['error' => 'Invalid JSON'], 400);
        }

        $accessToken = (string) ($data['access_token'] ?? '');
        $encryptedState = (string) ($data['state'] ?? '');

        if ($accessToken === '' || $encryptedState === '') {
            return $this->response->json(['error' => 'Missing required fields'], 400);
        }

        // Decrypt and validate state
        try {
            $stateJson = $this->encrypter->decrypt($encryptedState);
            $state = \json_decode($stateJson, true);
        } catch (\Throwable) {
            return $this->response->json(['error' => 'Invalid state'], 400);
        }

        if (!\is_array($state)) {
            return $this->response->json(['error' => 'Invalid state format'], 400);
        }

        $telegramUserId = (int) ($state['telegram_user_id'] ?? 0);
        $downloadId = (int) ($state['download_id'] ?? 0);
        $timestamp = (int) ($state['timestamp'] ?? 0);

        // Validate timestamp (10 minute window)
        if (\abs(\time() - $timestamp) > 600) {
            return $this->response->json(['error' => 'State expired'], 400);
        }

        // Find user
        $user = $this->userRepository->findByTelegramId($telegramUserId);

        if ($user === null) {
            return $this->response->json(['error' => 'User not found'], 400);
        }

        // Find download and verify ownership
        $download = $this->downloadRepository->findByPK($downloadId);

        if ($download === null || $download->telegramUser->telegramId !== $telegramUserId) {
            return $this->response->json(['error' => 'Download not found'], 400);
        }

        // Encrypt and save token
        $user->vkAccessToken = $this->encrypter->encrypt($accessToken);
        $this->entityManager->persist($user);
        $this->entityManager->run();

        // Push download job
        $this->queue->push(
            DownloadVkAudioJob::class,
            new DownloadVkAudioPayload($downloadId)->toArray(),
        );

        return $this->response->json(['success' => true]);
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add app/src/Endpoint/Web/VkAuthController.php
git commit -m "feat: add VkAuthController with OAuth callback and token endpoint"
```

---

### Task 9: Create VK callback HTML page

**Files:**
- Create: `app/views/vk-callback.dark.php`

- [ ] **Step 1: Create the callback page**

```php
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VK Authorization</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; background: #f5f5f5; }
        .card { background: white; border-radius: 12px; padding: 32px; max-width: 400px; text-align: center; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .spinner { border: 3px solid #f3f3f3; border-top: 3px solid #3498db; border-radius: 50%; width: 32px; height: 32px; animation: spin 1s linear infinite; margin: 16px auto; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
        .success { color: #27ae60; }
        .error { color: #e74c3c; }
        h2 { margin: 0 0 12px; }
        p { color: #666; margin: 8px 0; }
    </style>
</head>
<body>
    <div class="card">
        <div id="loading">
            <h2>⏳ Авторизация...</h2>
            <div class="spinner"></div>
            <p>Подождите, сохраняем данные...</p>
        </div>
        <div id="success" style="display:none">
            <h2 class="success">✅ Готово!</h2>
            <p>Авторизация прошла успешно.<br>Вернитесь в Telegram — аудио уже скачивается.</p>
        </div>
        <div id="error" style="display:none">
            <h2 class="error">❌ Ошибка</h2>
            <p id="error-msg"></p>
        </div>
    </div>
    <script>
        (function() {
            var hash = window.location.hash.substring(1);
            var params = new URLSearchParams(hash);

            var accessToken = params.get('access_token');
            var state = params.get('state');
            var error = params.get('error');

            function show(id) {
                document.getElementById('loading').style.display = 'none';
                document.getElementById('success').style.display = 'none';
                document.getElementById('error').style.display = 'none';
                document.getElementById(id).style.display = 'block';
            }

            function showError(msg) {
                document.getElementById('error-msg').textContent = msg;
                show('error');
            }

            if (error) {
                showError('VK denied access: ' + (params.get('error_description') || error));
                return;
            }

            if (!accessToken || !state) {
                showError('Missing authorization data. Please try again.');
                return;
            }

            fetch('/api/vk/token', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ access_token: accessToken, state: state })
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    show('success');
                } else {
                    showError(data.error || 'Unknown error');
                }
            })
            .catch(function(e) {
                showError('Network error. Please try again.');
            });

            // Clear token from URL for security
            if (window.history.replaceState) {
                window.history.replaceState(null, '', window.location.pathname);
            }
        })();
    </script>
</body>
</html>
```

- [ ] **Step 2: Commit**

```bash
git add app/views/vk-callback.dark.php
git commit -m "feat: add VK OAuth callback HTML page"
```

---

### Task 10: Update UrlMessageHandler for VK audio branching

**Files:**
- Modify: `app/src/Endpoint/Telegram/Handler/UrlMessageHandler.php`

- [ ] **Step 1: Update UrlMessageHandler**

Replace the entire file `app/src/Endpoint/Telegram/Handler/UrlMessageHandler.php`:

```php
<?php

declare(strict_types=1);

namespace App\Endpoint\Telegram\Handler;

use App\Application\Config\Platform;
use App\Application\Config\TelegramConfig;
use App\Endpoint\Job\DownloadAudioJob;
use App\Endpoint\Job\DownloadAudioPayload;
use App\Endpoint\Job\DownloadVideoJob;
use App\Endpoint\Job\DownloadVideoPayload;
use App\Endpoint\Job\DownloadVkAudioJob;
use App\Endpoint\Job\DownloadVkAudioPayload;
use App\Enum\MediaType;
use App\Enum\MessageDirection;
use App\Enum\MessageType;
use App\Service\VkAudioService;
use App\UseCase\CreateDownloadUseCase;
use App\UseCase\CreateMessageUseCase;
use App\UseCase\Dto\CreateDownloadDto;
use App\UseCase\Dto\CreateMessageDto;
use App\UseCase\RegisterTelegramUserUseCase;
use App\UseCase\ResolveMediaPlatformUseCase;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;
use Spiral\Encrypter\EncrypterInterface;
use Spiral\Queue\QueueInterface;
use Spiral\Translator\TranslatorInterface;

final readonly class UrlMessageHandler
{
    public function __construct(
        private ResolveMediaPlatformUseCase $resolveMediaPlatform,
        private RegisterTelegramUserUseCase $registerUser,
        private CreateMessageUseCase $createMessage,
        private CreateDownloadUseCase $createDownload,
        private QueueInterface $queue,
        private TranslatorInterface $translator,
        private TelegramConfig $telegramConfig,
        private EncrypterInterface $encrypter,
        private VkAudioService $vkAudioService,
    ) {}

    public function __invoke(Nutgram $bot, string $url): void
    {
        $user = $bot->user();
        $message = $bot->message();

        if ($user === null || $message === null) {
            throw new \RuntimeException('user or message not allowed');
        }

        $telegramUser = $this->registerUser->execute($user);

        $this->createMessage->execute(new CreateMessageDto(
            telegramUser: $telegramUser,
            direction: MessageDirection::Incoming,
            type: MessageType::Text,
            telegramMessageId: $message->message_id,
            text: $message->text,
        ));

        $resolved = $this->resolveMediaPlatform->execute($url);

        if ($resolved === null) {
            $platformsList = \implode("\n", \array_map(
                static fn(Platform $platform): string => "- {$platform->label}",
                $this->telegramConfig->getPlatforms(),
            ));

            $bot->sendMessage(text: $this->translator->trans('url_not_supported', ['platforms' => $platformsList]));
            return;
        }

        $download = $this->createDownload->execute(new CreateDownloadDto(
            telegramUser: $telegramUser,
            url: $url,
            platform: $resolved->name,
            mediaType: $resolved->mediaType,
        ));

        // VK Audio — special handling (VK API instead of yt-dlp)
        if ($resolved->name === 'vk_audio') {
            if ($telegramUser->vkAccessToken !== null) {
                $this->queue->push(
                    DownloadVkAudioJob::class,
                    new DownloadVkAudioPayload($download->id)->toArray(),
                );

                $bot->sendMessage(text: $this->translator->trans('audio_queued', ['platform' => $resolved->label]));
            } else {
                // Need VK auth — show login button
                $state = $this->encrypter->encrypt(\json_encode([
                    'telegram_user_id' => $telegramUser->telegramId,
                    'download_id' => $download->id,
                    'timestamp' => \time(),
                ]));

                $oauthUrl = $this->vkAudioService->buildOAuthUrl($state);

                $bot->sendMessage(
                    text: $this->translator->trans('vk_auth_required'),
                    reply_markup: InlineKeyboardMarkup::make()
                        ->addRow(
                            InlineKeyboardButton::make(
                                text: $this->translator->trans('vk_auth_button'),
                                url: $oauthUrl,
                            ),
                        ),
                );
            }
            return;
        }

        // Standard flow for other platforms
        if ($resolved->mediaType === MediaType::Video) {
            $this->queue->push(
                DownloadVideoJob::class,
                new DownloadVideoPayload($download->id)->toArray(),
            );

            $bot->sendMessage(text: $this->translator->trans('video_queued', ['platform' => $resolved->label]));
        } elseif ($resolved->mediaType === MediaType::Audio) {
            $this->queue->push(
                DownloadAudioJob::class,
                new DownloadAudioPayload($download->id)->toArray(),
            );

            $bot->sendMessage(text: $this->translator->trans('audio_queued', ['platform' => $resolved->label]));
        } else {
            // Ambiguous — show inline buttons
            $bot->sendMessage(
                text: $this->translator->trans('choose_media_type'),
                reply_markup: InlineKeyboardMarkup::make()
                    ->addRow(
                        InlineKeyboardButton::make(
                            text: $this->translator->trans('button_video'),
                            callback_data: "media:{$download->id}:video",
                        ),
                        InlineKeyboardButton::make(
                            text: $this->translator->trans('button_audio'),
                            callback_data: "media:{$download->id}:audio",
                        ),
                    ),
            );
        }
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add app/src/Endpoint/Telegram/Handler/UrlMessageHandler.php
git commit -m "feat: add VK audio platform-first branching with OAuth in UrlMessageHandler"
```

---

## Chunk 4: Final Verification

### Task 11: Final verification

- [ ] **Step 1: Run code style fixer**

Run: `composer cs:fix`

- [ ] **Step 2: Run static analysis**

Run: `composer psalm`
Expected: No new errors beyond existing baseline

- [ ] **Step 3: Run tests**

Run: `composer test`
Expected: All tests pass

- [ ] **Step 4: Commit any fixes**

```bash
git add -A
git commit -m "style: apply code style fixes"
```

(Only if cs:fix made changes to our files)

- [ ] **Step 5: Verify full diff**

Run: `git log --oneline` and `git diff HEAD~N..HEAD --stat -- app/` to verify all files.

Verify:
- New files: VkAudioService, VkTokenExpiredException, VkAudioId, VkAudioDto, DownloadVkAudioUseCase, DownloadVkAudioJob, DownloadVkAudioPayload, VkAuthController, vk-callback.dark.php, migration
- Modified: telegram.php config, TelegramConfig, TelegramUser entity, UrlMessageHandler, locales, .env.sample
