# Audio Download Feature Implementation Plan

> **For agentic workers:** REQUIRED: Use superpowers:subagent-driven-development (if subagents available) or superpowers:executing-plans to implement this plan. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add audio downloading support with auto-detection by URL pattern, inline buttons for ambiguous URLs, and MP3 delivery via Telegram's sendAudio API.

**Architecture:** Separate `DownloadAudioUseCase` alongside existing `DownloadVideoUseCase`, with shared logic extracted into `DownloadService` (composition). Platform config extended with `mediaType` field. New `MediaTypeCallbackHandler` for inline button responses.

**Tech Stack:** PHP 8.5+, Spiral Framework, Nutgram, yt-dlp, Cycle ORM, RoadRunner queues

**Spec:** `docs/superpowers/specs/2026-03-15-audio-download-design.md`

---

## Chunk 1: Foundation (Enums, Config, DTOs, Migration)

### Task 1: Create MediaType enum

**Files:**
- Create: `app/src/Enum/MediaType.php`

- [ ] **Step 1: Create the enum file**

```php
<?php

declare(strict_types=1);

namespace App\Enum;

enum MediaType: string
{
    case Video = 'video';
    case Audio = 'audio';
}
```

- [ ] **Step 2: Run static analysis to verify**

Run: `composer psalm`
Expected: No new errors related to MediaType

- [ ] **Step 3: Commit**

```bash
git add app/src/Enum/MediaType.php
git commit -m "feat: add MediaType enum (video/audio)"
```

---

### Task 2: Add Audio case to MessageType enum

**Files:**
- Modify: `app/src/Enum/MessageType.php:7-13`

- [ ] **Step 1: Add Audio case**

In `app/src/Enum/MessageType.php`, add after line 11 (`case Document = 'document';`):

```php
    case Audio = 'audio';
```

Full enum should be:
```php
enum MessageType: string
{
    case Text = 'text';
    case Video = 'video';
    case Document = 'document';
    case Audio = 'audio';
    case Command = 'command';
}
```

- [ ] **Step 2: Run static analysis**

Run: `composer psalm`
Expected: PASS

- [ ] **Step 3: Commit**

```bash
git add app/src/Enum/MessageType.php
git commit -m "feat: add Audio case to MessageType enum"
```

---

### Task 3: Extend Platform config with mediaType

**Files:**
- Modify: `app/src/Application/Config/Platform.php:7-17`
- Modify: `app/config/telegram.php:14-20`

- [ ] **Step 1: Add mediaType to Platform class**

Replace `app/src/Application/Config/Platform.php` content:

```php
<?php

declare(strict_types=1);

namespace App\Application\Config;

use App\Enum\MediaType;

final readonly class Platform
{
    /**
     * @param non-empty-string $pattern
     */
    public function __construct(
        public string $name,
        public string $pattern,
        public string $label,
        public ?MediaType $mediaType = null,
    ) {}
}
```

`mediaType` is nullable — `null` means ambiguous (show inline buttons).

- [ ] **Step 2: Update platform config with new entries and ordering**

Replace `app/config/telegram.php` content:

```php
<?php

declare(strict_types=1);

use App\Application\Config\Platform;
use App\Enum\MediaType;

return [
    'botToken' => env('TELEGRAM_BOT_TOKEN', ''),

    'ytDlpPath' => env('YT_DLP_PATH', '/usr/local/bin/yt-dlp'),
    'downloadDir' => directory('runtime') . 'downloads',
    'maxFileSize' => 50 * 1024 * 1024, // 50 MB

    // IMPORTANT: Order matters! More specific patterns MUST come before general ones.
    // Audio-specific patterns (music.youtube.com) must precede general (youtube.com).
    'platforms' => [
        new Platform(name: 'youtube_music', pattern: '#music\.youtube\.com#i', label: 'YouTube Music', mediaType: MediaType::Audio),
        new Platform(name: 'vk_audio', pattern: '#vk\.com/(audio|music)#i', label: 'VK Музыка', mediaType: MediaType::Audio),
        new Platform(name: 'youtube', pattern: '#(youtube\.com|youtu\.be)#i', label: 'YouTube', mediaType: null),
        new Platform(name: 'vk', pattern: '#vk\.com/video#i', label: 'VK Video', mediaType: null),
        new Platform(name: 'tiktok', pattern: '#tiktok\.com#i', label: 'TikTok', mediaType: MediaType::Video),
        new Platform(name: 'instagram', pattern: '#instagram\.com/(reels?|p)/#i', label: 'Instagram Reels', mediaType: MediaType::Video),
        new Platform(name: 'rutube', pattern: '#rutube\.ru/video/#i', label: 'Rutube', mediaType: MediaType::Video),
    ],
];
```

- [ ] **Step 3: Run static analysis**

Run: `composer psalm`
Expected: PASS

- [ ] **Step 4: Commit**

```bash
git add app/src/Application/Config/Platform.php app/config/telegram.php
git commit -m "feat: extend Platform with mediaType, add audio platform patterns"
```

---

### Task 4: Create ResolvedPlatformDto and rename ResolveMediaPlatformUseCase

**Files:**
- Create: `app/src/UseCase/Dto/ResolvedPlatformDto.php`
- Modify: `app/src/UseCase/ResolveVideoPlatformUseCase.php` → rename to `app/src/UseCase/ResolveMediaPlatformUseCase.php`

- [ ] **Step 1: Create ResolvedPlatformDto**

```php
<?php

declare(strict_types=1);

namespace App\UseCase\Dto;

use App\Enum\MediaType;

final readonly class ResolvedPlatformDto
{
    public function __construct(
        public string $name,
        public string $label,
        public ?MediaType $mediaType,
    ) {}
}
```

- [ ] **Step 2: Rename and update ResolveVideoPlatformUseCase → ResolveMediaPlatformUseCase**

Delete `app/src/UseCase/ResolveVideoPlatformUseCase.php` and create `app/src/UseCase/ResolveMediaPlatformUseCase.php`:

```php
<?php

declare(strict_types=1);

namespace App\UseCase;

use App\Application\Config\TelegramConfig;
use App\UseCase\Dto\ResolvedPlatformDto;

final class ResolveMediaPlatformUseCase
{
    public function __construct(
        private readonly TelegramConfig $config,
    ) {}

    public function execute(string $url): ?ResolvedPlatformDto
    {
        foreach ($this->config->getPlatforms() as $platform) {
            if (\preg_match($platform->pattern, $url)) {
                return new ResolvedPlatformDto(
                    name: $platform->name,
                    label: $platform->label,
                    mediaType: $platform->mediaType,
                );
            }
        }

        return null;
    }
}
```

- [ ] **Step 3: Run static analysis**

Run: `composer psalm`
Expected: May show errors in `UrlMessageHandler` referencing old class — that's expected, will be fixed in Task 12.

- [ ] **Step 4: Commit**

```bash
git add app/src/UseCase/Dto/ResolvedPlatformDto.php app/src/UseCase/ResolveMediaPlatformUseCase.php
git rm app/src/UseCase/ResolveVideoPlatformUseCase.php
git commit -m "feat: rename ResolveVideoPlatformUseCase to ResolveMediaPlatformUseCase, return ResolvedPlatformDto"
```

---

### Task 5: Extend entity, DTOs, and UseCases with mediaType

**Files:**
- Modify: `app/src/Entity/Download.php:15-51`
- Modify: `app/src/UseCase/Dto/CreateDownloadDto.php:9-16`
- Modify: `app/src/UseCase/CreateDownloadUseCase.php:17-28`
- Modify: `app/src/UseCase/Dto/UpdateDownloadDto.php:9-17`
- Modify: `app/src/UseCase/UpdateDownloadUseCase.php:17-37`

- [ ] **Step 1: Add mediaType to Download entity**

In `app/src/Entity/Download.php`, add after line 27 (`public string $platform;`):

```php
    #[Column(type: 'string', nullable: true, typecast: \App\Enum\MediaType::class)]
    public ?\App\Enum\MediaType $mediaType = null;
```

Also add the import at the top (after line 7):
```php
use App\Enum\MediaType;
```

And update the property to use the short name:
```php
    #[Column(type: 'string', nullable: true, typecast: MediaType::class)]
    public ?MediaType $mediaType = null;
```

- [ ] **Step 2: Add mediaType to CreateDownloadDto**

Replace `app/src/UseCase/Dto/CreateDownloadDto.php`:

```php
<?php

declare(strict_types=1);

namespace App\UseCase\Dto;

use App\Entity\TelegramUser;
use App\Enum\MediaType;

final readonly class CreateDownloadDto
{
    public function __construct(
        public TelegramUser $telegramUser,
        public string $url,
        public string $platform,
        public ?MediaType $mediaType = null,
    ) {}
}
```

- [ ] **Step 3: Update CreateDownloadUseCase to set mediaType**

In `app/src/UseCase/CreateDownloadUseCase.php`, add after line 22 (`$download->platform = $dto->platform;`):

```php
        $download->mediaType = $dto->mediaType;
```

- [ ] **Step 4: Add mediaType to UpdateDownloadDto**

In `app/src/UseCase/Dto/UpdateDownloadDto.php`, add `use App\Enum\MediaType;` import and add a `mediaType` parameter:

```php
<?php

declare(strict_types=1);

namespace App\UseCase\Dto;

use App\Enum\DownloadStatus;
use App\Enum\MediaType;

final readonly class UpdateDownloadDto
{
    public function __construct(
        public DownloadStatus $status,
        public ?int $fileSize = null,
        public ?string $errorMessage = null,
        public ?\DateTimeImmutable $completedAt = null,
        public ?MediaType $mediaType = null,
    ) {}
}
```

- [ ] **Step 5: Update UpdateDownloadUseCase to set mediaType**

In `app/src/UseCase/UpdateDownloadUseCase.php`, add after the `completedAt` block (after line 31):

```php
        if ($dto->mediaType !== null) {
            $download->mediaType = $dto->mediaType;
        }
```

- [ ] **Step 6: Run static analysis**

Run: `composer psalm`
Expected: PASS (or errors only in UrlMessageHandler which references old class)

- [ ] **Step 7: Commit**

```bash
git add app/src/Entity/Download.php app/src/UseCase/Dto/CreateDownloadDto.php app/src/UseCase/CreateDownloadUseCase.php app/src/UseCase/Dto/UpdateDownloadDto.php app/src/UseCase/UpdateDownloadUseCase.php
git commit -m "feat: add mediaType to Download entity, DTOs, and UseCases"
```

---

### Task 6: Create database migration for media_type column

**Files:**
- Create: `app/database/migrations/20260315.000000_0_0_default_add_media_type_to_downloads.php`

- [ ] **Step 1: Create migration file**

```php
<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultAddMediaTypeToDownloads extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('downloads')
            ->addColumn('media_type', 'string', [
                'nullable' => true,
                'defaultValue' => null,
                'size' => 255,
                'comment' => '',
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('downloads')
            ->dropColumn('media_type')
            ->update();
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add app/database/migrations/20260315.000000_0_0_default_add_media_type_to_downloads.php
git commit -m "feat: add media_type column to downloads table"
```

---

## Chunk 2: DownloadService and DownloadAudioUseCase

### Task 7: Create DownloadService (shared logic)

**Files:**
- Create: `app/src/Service/DownloadService.php`

- [ ] **Step 1: Create DownloadService**

```php
<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Download;
use App\Enum\DownloadStatus;
use App\Enum\MessageDirection;
use App\Enum\MessageType;
use App\Repository\DownloadRepository;
use App\UseCase\CreateMessageUseCase;
use App\UseCase\Dto\CreateMessageDto;
use App\UseCase\Dto\UpdateDownloadDto;
use App\UseCase\UpdateDownloadUseCase;
use Psr\Log\LoggerInterface;

final readonly class DownloadService
{
    public function __construct(
        private DownloadRepository $downloadRepository,
        private UpdateDownloadUseCase $updateDownload,
        private CreateMessageUseCase $createMessage,
        private LoggerInterface $logger,
    ) {}

    public function getDownload(int $downloadId): Download
    {
        $download = $this->downloadRepository->findByPK($downloadId);

        if ($download === null) {
            throw new \RuntimeException(\sprintf('Download #%d not found', $downloadId));
        }

        return $download;
    }

    public function updateStatus(Download $download, DownloadStatus $status): void
    {
        $this->updateDownload->execute($download, new UpdateDownloadDto(
            status: $status,
        ));
    }

    public function markDownloaded(Download $download, int|null $fileSize): void
    {
        $this->updateDownload->execute($download, new UpdateDownloadDto(
            status: DownloadStatus::Downloaded,
            fileSize: $fileSize,
        ));
    }

    public function markCompleted(Download $download): void
    {
        $this->updateDownload->execute($download, new UpdateDownloadDto(
            status: DownloadStatus::Sent,
            completedAt: new \DateTimeImmutable(),
        ));
    }

    public function markFailed(Download $download, string $errorMessage): void
    {
        $this->updateDownload->execute($download, new UpdateDownloadDto(
            status: DownloadStatus::Failed,
            errorMessage: $errorMessage,
        ));
    }

    public function createOutputMessage(
        Download $download,
        MessageType $type,
        ?int $telegramMessageId = null,
    ): void {
        $this->createMessage->execute(new CreateMessageDto(
            telegramUser: $download->telegramUser,
            direction: MessageDirection::Outgoing,
            type: $type,
            telegramMessageId: $telegramMessageId,
            download: $download,
        ));
    }

    public function cleanupFile(?string $filePath): void
    {
        if ($filePath !== null && \file_exists($filePath)) {
            @\unlink($filePath);
        }
    }

    public function logError(\Throwable $e): void
    {
        $this->logger->error($e->getMessage(), $e->getTrace());
    }
}
```

- [ ] **Step 2: Run static analysis**

Run: `composer psalm`
Expected: PASS

- [ ] **Step 3: Commit**

```bash
git add app/src/Service/DownloadService.php
git commit -m "feat: add DownloadService with shared download logic"
```

---

### Task 8: Refactor DownloadVideoUseCase to use DownloadService

**Files:**
- Modify: `app/src/UseCase/DownloadVideoUseCase.php:1-191`

- [ ] **Step 1: Refactor DownloadVideoUseCase**

Replace the entire file `app/src/UseCase/DownloadVideoUseCase.php`:

```php
<?php

declare(strict_types=1);

namespace App\UseCase;

use App\Application\Config\TelegramConfig;
use App\Enum\DownloadStatus;
use App\Enum\MessageType;
use App\Service\DownloadService;
use Psr\Log\LoggerInterface;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Internal\InputFile;
use Spiral\Translator\TranslatorInterface;

final readonly class DownloadVideoUseCase
{
    public function __construct(
        private DownloadService $downloadService,
        private Nutgram $bot,
        private TranslatorInterface $translator,
        private TelegramConfig $config,
        private LoggerInterface $logger,
    ) {}

    public function execute(int $downloadId): void
    {
        $download = $this->downloadService->getDownload($downloadId);
        $filePath = null;

        try {
            $this->downloadService->updateStatus($download, DownloadStatus::Downloading);

            $filePath = $this->downloadVideo($download->url);
            $rawSize = \filesize($filePath);
            $fileSize = $rawSize !== false && $rawSize > 0 ? $rawSize : null;

            $this->downloadService->markDownloaded($download, $fileSize);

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

            $this->downloadService->updateStatus($download, DownloadStatus::Sending);

            $file = \fopen($filePath, 'r');

            if ($file === false) {
                throw new \RuntimeException('Failed to open downloaded file: ' . $filePath);
            }

            $chatId = $download->telegramUser->telegramId;

            try {
                $sentMessage = $this->bot->sendVideo(
                    video: InputFile::make($file),
                    chat_id: $chatId,
                    caption: $this->translator->trans('video_caption', ['platform' => $download->platform]),
                );
            } finally {
                if (\is_resource($file)) {
                    \fclose($file);
                }
            }

            $this->downloadService->createOutputMessage(
                $download,
                MessageType::Video,
                $sentMessage?->message_id,
            );

            $this->downloadService->markCompleted($download);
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

    private function downloadVideo(string $url): string
    {
        $this->logger->info('Downloading video from ' . $url);
        $downloadDir = $this->config->getDownloadDir();

        if (!\is_dir($downloadDir)) {
            \mkdir($downloadDir, 0755, true);
        }

        $outputTemplate = $downloadDir . '/' . \uniqid('video_', true) . '.%(ext)s';
        $ytDlpPath = $this->config->getYtDlpPath();

        $command = [
            $ytDlpPath,
            '-f', 'best[height<=480]/bestvideo[height<=480]+bestaudio/best',
            '--no-playlist',
            '--concurrent-fragments', '4',
            '-o', $outputTemplate,
            $url,
        ];

        $process = new \Symfony\Component\Process\Process($command);
        $process->setTimeout(300);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new \RuntimeException('yt-dlp failed: ' . $process->getErrorOutput());
        }

        $outputPrefix = \str_replace('.%(ext)s', '', $outputTemplate);
        $files = \glob($outputPrefix . '.*');

        if ($files === false || $files === []) {
            throw new \RuntimeException('Downloaded file not found');
        }

        $this->logger->info('Downloaded video to ' . $files[0]);

        return $files[0];
    }
}
```

Key changes from original:
- Uses `DownloadService` instead of direct `DownloadRepository`, `UpdateDownloadUseCase`, `CreateMessageUseCase`
- **Bug fix:** if `sendVideo` throws, exception propagates to outer catch → marks as Failed (previously continued to mark as Sent)
- **Bug fix:** removed double file deletion (was in both `executeSendFileToTelegram` and `finally` block)
- Preserves info-level logging for debugging

- [ ] **Step 2: Run static analysis**

Run: `composer psalm`
Expected: PASS

- [ ] **Step 3: Run existing tests**

Run: `composer test`
Expected: PASS

- [ ] **Step 4: Commit**

```bash
git add app/src/UseCase/DownloadVideoUseCase.php
git commit -m "refactor: use DownloadService in DownloadVideoUseCase, fix send error handling"
```

---

### Task 9: Create DownloadAudioUseCase

**Files:**
- Create: `app/src/UseCase/DownloadAudioUseCase.php`

- [ ] **Step 1: Create DownloadAudioUseCase**

```php
<?php

declare(strict_types=1);

namespace App\UseCase;

use App\Application\Config\TelegramConfig;
use App\Enum\DownloadStatus;
use App\Enum\MessageType;
use App\Service\DownloadService;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Internal\InputFile;
use Spiral\Translator\TranslatorInterface;

final readonly class DownloadAudioUseCase
{
    public function __construct(
        private DownloadService $downloadService,
        private Nutgram $bot,
        private TranslatorInterface $translator,
        private TelegramConfig $config,
    ) {}

    public function execute(int $downloadId): void
    {
        $download = $this->downloadService->getDownload($downloadId);
        $filePath = null;
        $infoJsonPath = null;

        try {
            $this->downloadService->updateStatus($download, DownloadStatus::Downloading);

            [$filePath, $infoJsonPath] = $this->downloadAudio($download->url);
            $rawSize = \filesize($filePath);
            $fileSize = $rawSize !== false && $rawSize > 0 ? $rawSize : null;

            $this->downloadService->markDownloaded($download, $fileSize);

            $metadata = $this->extractMetadata($infoJsonPath);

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

            $this->downloadService->updateStatus($download, DownloadStatus::Sending);

            $file = \fopen($filePath, 'r');

            if ($file === false) {
                throw new \RuntimeException('Failed to open downloaded file: ' . $filePath);
            }

            $chatId = $download->telegramUser->telegramId;

            try {
                $sentMessage = $this->bot->sendAudio(
                    audio: InputFile::make($file),
                    chat_id: $chatId,
                    caption: $this->translator->trans('audio_caption', ['platform' => $download->platform]),
                    title: $metadata['title'] ?? null,
                    performer: $metadata['performer'] ?? null,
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
        } catch (\Throwable $e) {
            $this->downloadService->logError($e);

            $this->downloadService->markFailed($download, $e->getMessage());

            $this->bot->sendMessage(
                text: $this->translator->trans('download_failed'),
                chat_id: $download->telegramUser->telegramId,
            );
        } finally {
            $this->downloadService->cleanupFile($filePath);
            $this->downloadService->cleanupFile($infoJsonPath);
        }
    }

    /**
     * @return array{0: string, 1: string|null} [audioFilePath, infoJsonPath]
     */
    private function downloadAudio(string $url): array
    {
        $downloadDir = $this->config->getDownloadDir();

        if (!\is_dir($downloadDir)) {
            \mkdir($downloadDir, 0755, true);
        }

        $outputTemplate = $downloadDir . '/' . \uniqid('audio_', true) . '.%(ext)s';
        $ytDlpPath = $this->config->getYtDlpPath();

        $command = [
            $ytDlpPath,
            '-x',
            '--audio-format', 'mp3',
            '--audio-quality', '0',
            '--no-playlist',
            '--concurrent-fragments', '4',
            '--write-info-json',
            '-o', $outputTemplate,
            $url,
        ];

        $process = new \Symfony\Component\Process\Process($command);
        $process->setTimeout(300);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new \RuntimeException('yt-dlp failed: ' . $process->getErrorOutput());
        }

        $outputPrefix = \str_replace('.%(ext)s', '', $outputTemplate);

        // Find the audio file (exclude .info.json)
        $allFiles = \glob($outputPrefix . '.*') ?: [];
        $audioFile = null;
        $infoJsonFile = null;

        foreach ($allFiles as $file) {
            if (\str_ends_with($file, '.info.json')) {
                $infoJsonFile = $file;
            } else {
                $audioFile = $file;
            }
        }

        if ($audioFile === null) {
            throw new \RuntimeException('Downloaded audio file not found');
        }

        return [$audioFile, $infoJsonFile];
    }

    /**
     * @return array{title: ?string, performer: ?string}
     */
    private function extractMetadata(?string $infoJsonPath): array
    {
        if ($infoJsonPath === null || !\file_exists($infoJsonPath)) {
            return ['title' => null, 'performer' => null];
        }

        $json = \file_get_contents($infoJsonPath);

        if ($json === false) {
            return ['title' => null, 'performer' => null];
        }

        $data = \json_decode($json, true);

        if (!\is_array($data)) {
            return ['title' => null, 'performer' => null];
        }

        return [
            'title' => isset($data['title']) && \is_string($data['title']) ? $data['title'] : null,
            'performer' => isset($data['artist']) && \is_string($data['artist'])
                ? $data['artist']
                : (isset($data['uploader']) && \is_string($data['uploader']) ? $data['uploader'] : null),
        ];
    }
}
```

- [ ] **Step 2: Run static analysis**

Run: `composer psalm`
Expected: PASS

- [ ] **Step 3: Commit**

```bash
git add app/src/UseCase/DownloadAudioUseCase.php
git commit -m "feat: add DownloadAudioUseCase with MP3 extraction and metadata"
```

---

### Task 10: Create DownloadAudioJob and DownloadAudioPayload

**Files:**
- Create: `app/src/Endpoint/Job/DownloadAudioJob.php`
- Create: `app/src/Endpoint/Job/DownloadAudioPayload.php`

- [ ] **Step 1: Create DownloadAudioPayload**

```php
<?php

declare(strict_types=1);

namespace App\Endpoint\Job;

final readonly class DownloadAudioPayload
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

- [ ] **Step 2: Create DownloadAudioJob**

```php
<?php

declare(strict_types=1);

namespace App\Endpoint\Job;

use App\UseCase\DownloadAudioUseCase;
use Spiral\Queue\JobHandler;

final class DownloadAudioJob extends JobHandler
{
    public function invoke(DownloadAudioUseCase $useCase, array $payload): void
    {
        $dto = DownloadAudioPayload::fromArray($payload);

        $useCase->execute($dto->downloadId);
    }
}
```

- [ ] **Step 3: Run static analysis**

Run: `composer psalm`
Expected: PASS

- [ ] **Step 4: Commit**

```bash
git add app/src/Endpoint/Job/DownloadAudioJob.php app/src/Endpoint/Job/DownloadAudioPayload.php
git commit -m "feat: add DownloadAudioJob and DownloadAudioPayload"
```

---

## Chunk 3: Handlers, Routes, and Localization

### Task 11: Update localization files

**Files:**
- Modify: `app/locale/en/messages.en.php`
- Modify: `app/locale/ru/messages.ru.php`

- [ ] **Step 1: Update English locale**

Replace `app/locale/en/messages.en.php`:

```php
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
];
```

- [ ] **Step 2: Update Russian locale**

Replace `app/locale/ru/messages.ru.php`:

```php
<?php

declare(strict_types=1);

return [
    'greeting' => <<<'TEXT'
Привет! 👋
Я — твой личный помощник по загрузке медиа! 📥
Просто скинь мне ссылку с одной из поддерживаемых платформ, и я скачаю для тебя видео или аудио! 🚀

Поддерживаемые платформы:
{platforms}

Готов к работе! Жду твою ссылку! 🔗
TEXT,
    'url_not_supported' => <<<'TEXT'
Эта ссылка не поддерживается.

Поддерживаемые платформы:
{platforms}
TEXT,
    'video_queued' => 'Видео добавлено в очередь. Скачиваю с {platform}...',
    'audio_queued' => 'Аудио добавлено в очередь. Скачиваю с {platform}...',
    'video_caption' => 'Видео с {platform}',
    'audio_caption' => 'Аудио с {platform}',
    'choose_media_type' => 'Что хотите скачать?',
    'button_video' => '🎬 Видео',
    'button_audio' => '🎵 Аудио',
    'download_failed' => 'Не удалось скачать. Попробуйте позже.',
    'file_too_large' => 'Файл слишком большой ({size} МБ). Telegram позволяет отправлять файлы до {limit} МБ.',
    'fallback_hint' => 'Отправьте мне ссылку для скачивания. Используйте /start, чтобы увидеть поддерживаемые платформы.',
];
```

- [ ] **Step 3: Commit**

```bash
git add app/locale/en/messages.en.php app/locale/ru/messages.ru.php
git commit -m "feat: update localization with audio download messages"
```

---

### Task 12: Update UrlMessageHandler for media type branching

**Files:**
- Modify: `app/src/Endpoint/Telegram/Handler/UrlMessageHandler.php:1-79`

- [ ] **Step 1: Rewrite UrlMessageHandler**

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
use App\Enum\MediaType;
use App\Enum\MessageDirection;
use App\Enum\MessageType;
use App\UseCase\CreateDownloadUseCase;
use App\UseCase\CreateMessageUseCase;
use App\UseCase\Dto\CreateDownloadDto;
use App\UseCase\Dto\CreateMessageDto;
use App\UseCase\RegisterTelegramUserUseCase;
use App\UseCase\ResolveMediaPlatformUseCase;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;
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

- [ ] **Step 2: Run static analysis**

Run: `composer psalm`
Expected: PASS

- [ ] **Step 3: Commit**

```bash
git add app/src/Endpoint/Telegram/Handler/UrlMessageHandler.php
git commit -m "feat: update UrlMessageHandler with media type branching and inline buttons"
```

---

### Task 13: Create MediaTypeCallbackHandler

**Files:**
- Create: `app/src/Endpoint/Telegram/Handler/MediaTypeCallbackHandler.php`

- [ ] **Step 1: Create the callback handler**

```php
<?php

declare(strict_types=1);

namespace App\Endpoint\Telegram\Handler;

use App\Endpoint\Job\DownloadAudioJob;
use App\Endpoint\Job\DownloadAudioPayload;
use App\Endpoint\Job\DownloadVideoJob;
use App\Endpoint\Job\DownloadVideoPayload;
use App\Enum\MediaType;
use App\Repository\DownloadRepository;
use App\UseCase\Dto\UpdateDownloadDto;
use App\UseCase\UpdateDownloadUseCase;
use SergiX44\Nutgram\Nutgram;
use Spiral\Queue\QueueInterface;
use Spiral\Translator\TranslatorInterface;

final readonly class MediaTypeCallbackHandler
{
    public function __construct(
        private DownloadRepository $downloadRepository,
        private UpdateDownloadUseCase $updateDownload,
        private QueueInterface $queue,
        private TranslatorInterface $translator,
    ) {}

    public function __invoke(Nutgram $bot): void
    {
        $callbackQuery = $bot->callbackQuery();

        if ($callbackQuery === null || $callbackQuery->data === null) {
            return;
        }

        $parts = \explode(':', $callbackQuery->data);

        if (\count($parts) !== 3 || $parts[0] !== 'media') {
            return;
        }

        $downloadId = (int) $parts[1];
        $type = $parts[2];

        $mediaType = MediaType::tryFrom($type);

        if ($mediaType === null) {
            $bot->answerCallbackQuery(text: 'Invalid selection.');
            return;
        }

        $download = $this->downloadRepository->findByPK($downloadId);

        if ($download === null) {
            $bot->answerCallbackQuery(text: 'Download not found.');
            return;
        }

        // Security: verify the callback sender owns the download
        if ($download->telegramUser->telegramId !== $callbackQuery->from->id) {
            $bot->answerCallbackQuery(text: 'Access denied.');
            return;
        }

        // Update download with chosen media type
        $this->updateDownload->execute($download, new UpdateDownloadDto(
            status: $download->status,
            mediaType: $mediaType,
        ));

        // Push appropriate job
        if ($mediaType === MediaType::Video) {
            $this->queue->push(
                DownloadVideoJob::class,
                new DownloadVideoPayload($download->id)->toArray(),
            );

            $queuedText = $this->translator->trans('video_queued', ['platform' => $download->platform]);
        } else {
            $this->queue->push(
                DownloadAudioJob::class,
                new DownloadAudioPayload($download->id)->toArray(),
            );

            $queuedText = $this->translator->trans('audio_queued', ['platform' => $download->platform]);
        }

        // Edit original message: remove inline keyboard, show status
        $bot->editMessageText(
            text: $queuedText,
            message_id: $callbackQuery->message?->message_id,
            chat_id: $callbackQuery->message?->chat?->id,
        );

        $bot->answerCallbackQuery();
    }
}
```

- [ ] **Step 2: Run static analysis**

Run: `composer psalm`
Expected: PASS

- [ ] **Step 3: Commit**

```bash
git add app/src/Endpoint/Telegram/Handler/MediaTypeCallbackHandler.php
git commit -m "feat: add MediaTypeCallbackHandler for inline button responses"
```

---

### Task 14: Update routes.php

**Files:**
- Modify: `app/src/Endpoint/Telegram/routes.php:1-20`

- [ ] **Step 1: Add callback query handler to routes**

Replace `app/src/Endpoint/Telegram/routes.php`:

```php
<?php

declare(strict_types=1);

use App\Endpoint\Telegram\Handler\FallbackHandler;
use App\Endpoint\Telegram\Handler\MediaTypeCallbackHandler;
use App\Endpoint\Telegram\Handler\StartCommandHandler;
use App\Endpoint\Telegram\Handler\UrlMessageHandler;
use App\Endpoint\Telegram\Middleware\SetLocaleMiddleware;
use SergiX44\Nutgram\Nutgram;

return static function (Nutgram $bot): void {
    $bot->middleware(SetLocaleMiddleware::class);

    $bot->onCommand('start', StartCommandHandler::class)
        ->description('Start the bot');

    $bot->onText('(https?://\S+)', UrlMessageHandler::class);

    $bot->onCallbackQueryData('media:{id}:{type}', MediaTypeCallbackHandler::class);

    $bot->onMessage(FallbackHandler::class);
};
```

- [ ] **Step 2: Run static analysis**

Run: `composer psalm`
Expected: PASS

- [ ] **Step 3: Run full test suite**

Run: `composer test`
Expected: PASS

- [ ] **Step 4: Commit**

```bash
git add app/src/Endpoint/Telegram/routes.php
git commit -m "feat: add callback query route for media type selection"
```

---

## Chunk 4: Final Verification

### Task 15: Full verification pass

- [ ] **Step 1: Run code style fixer**

Run: `composer cs:fix`

- [ ] **Step 2: Run static analysis**

Run: `composer psalm`
Expected: PASS with no new errors

- [ ] **Step 3: Run tests**

Run: `composer test`
Expected: All tests pass

- [ ] **Step 4: Commit any fixes from cs:fix**

```bash
git add -A
git commit -m "style: apply code style fixes"
```

(Only if cs:fix made changes)

- [ ] **Step 5: Review the full diff**

Run: `git log --oneline` to verify all commits are in order.
Run: `git diff main~N..HEAD --stat` to see all changed files.

Verify:
- All new files exist and are committed
- Old `ResolveVideoPlatformUseCase.php` is deleted
- Migration file exists
- No untracked files left behind
