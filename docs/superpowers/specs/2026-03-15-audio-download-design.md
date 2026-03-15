# Audio Download Feature — Design Spec

## Overview

Add audio downloading support to the Telegram bot. The bot will auto-detect whether a URL points to audio or video content based on URL patterns. For ambiguous URLs, the bot presents inline buttons letting the user choose. Audio is extracted via yt-dlp, converted to MP3, and sent via Telegram's `sendAudio` API.

## Requirements

- Auto-detect media type (audio/video) from URL pattern
- For ambiguous URLs, show inline buttons "Video" / "Audio"
- Support all platforms that yt-dlp supports
- Send audio as MP3 via `sendAudio` (with title/performer metadata)
- Separate `DownloadAudioUseCase` with shared logic extracted into `DownloadService` (composition, no inheritance)

## Architecture

### 1. Media Type Detection

**New enum `MediaType`** (video / audio).

**Platform config** (`app/config/telegram.php`) — each platform entry gets a `mediaType` field.

**IMPORTANT: Ordering constraint.** More specific patterns MUST appear before general ones. This is a breaking change to the existing config array order. Audio-specific patterns (music.youtube.com, vk.com/audio) must be listed BEFORE their general counterparts (youtube.com, vk.com/video).

| Order | Regex Pattern | Platform | MediaType |
|-------|--------------|----------|-----------|
| 1 | `#music\.youtube\.com#i` | youtube_music | audio |
| 2 | `#vk\.com/(audio\|music)#i` | vk_audio | audio |
| 3 | `#(youtube\.com\|youtu\.be)#i` | youtube | ambiguous |
| 4 | `#vk\.com/video#i` | vk | ambiguous |
| 5 | `#tiktok\.com#i` | tiktok | video |
| 6 | `#instagram\.com/(reels?\|p)/#i` | instagram | video |
| 7 | `#rutube\.ru/video/#i` | rutube | video |

`ResolveVideoPlatformUseCase` is renamed to `ResolveMediaPlatformUseCase`. Return type changes from `?string` to a new **`ResolvedPlatformDto`**:

```php
class ResolvedPlatformDto {
    public function __construct(
        public readonly string $name,       // e.g. "youtube"
        public readonly string $label,      // e.g. "YouTube"
        public readonly ?MediaType $mediaType, // null = ambiguous
    ) {}
}
```

**Call sites that need updating:**
- `UrlMessageHandler` — currently uses `?string` return, needs to destructure DTO
- `CreateDownloadDto` — platform field stays string (uses `$dto->name`)
- Translation calls — use `$dto->label` for display

For URLs that don't match any configured platform — the bot responds with "unsupported platform" as it does today.

### 2. URL Handling Flow

**UrlMessageHandler** updated flow:
1. Resolve platform + mediaType via `ResolveMediaPlatformUseCase`
2. If result is null → "unsupported" message (unchanged)
3. Create Download entity (with `mediaType` field set, or null for ambiguous)
4. If `mediaType` = video → push `DownloadVideoJob`, send "video_queued" message
5. If `mediaType` = audio → push `DownloadAudioJob`, send "audio_queued" message
6. If `mediaType` = null (ambiguous) → send message with inline keyboard ("Video" / "Audio" buttons), do NOT push any job yet

**New `MediaTypeCallbackHandler`** — handles inline button presses:
- Registered in `routes.php` via `$bot->onCallbackQuery()`
- Callback data format: `media:{downloadId}:{type}` (e.g., `media:42:audio`)
- Flow:
  1. Parse callback data
  2. **Security: verify callback sender owns the download** — check that `$download->telegramUser->telegramId === $callbackQuery->from->id`. If not, answer callback with error and return.
  3. Update Download entity with chosen `mediaType`
  4. Push appropriate Job (`DownloadVideoJob` or `DownloadAudioJob`)
  5. Edit original message: remove inline keyboard, show "queued" status
  6. Answer callback query

### 3. DownloadService (Shared Logic)

**New service `DownloadService`** — injected into both UseCases via constructor. Contains:

- `getDownload(int $downloadId): Download` — fetch and validate
- `updateStatus(Download $download, DownloadStatus $status, ?string $error = null): void`
- `updateFileSize(Download $download, int $fileSize): void`
- `markCompleted(Download $download): void` — sets status=Sent + completedAt
- `markFailed(Download $download, string $error): void` — sets status=Failed + errorMessage
- `cleanupFile(?string $filePath): void` — unlinks file if exists
- `createOutputMessage(Download $download, int $chatId, int $telegramMessageId, MessageType $type): void` — creates Message entity for sent media

### 4. DownloadVideoUseCase (Refactored)

Refactored to use `DownloadService` for status management and cleanup. Core logic remains the same:
- yt-dlp format: `best[height<=480]/bestvideo[height<=480]+bestaudio/best`
- Sends via `$bot->sendVideo()`
- **Bug fix:** if `sendVideo` throws, mark download as Failed (not Sent). Current code continues to mark as Sent even on send failure — this must be fixed.

### 5. DownloadAudioUseCase (New)

**New `DownloadAudioUseCase`** — uses `DownloadService` for shared operations.

**yt-dlp command for audio:**
```
yt-dlp -x --audio-format mp3 --audio-quality 0 --no-playlist --concurrent-fragments 4 --write-info-json -o {template} {url}
```

Flags:
- `-x` — extract audio only
- `--audio-format mp3` — convert to MP3
- `--audio-quality 0` — best quality
- `--write-info-json` — writes `.info.json` file alongside the audio (used for metadata)

**Metadata extraction:** Parse the `.info.json` file written by yt-dlp (same download pass — no extra network request). Extract `title` and `artist`/`uploader` fields for `sendAudio` metadata. Clean up `.info.json` after reading.

**Sending:** `$bot->sendAudio(InputFile::make($file), chat_id, caption, title: $title, performer: $performer)`

**Error handling:** If `sendAudio` throws, mark download as Failed immediately. Do not continue to mark as Sent.

**File size limit:** Same 50 MB Telegram limit applies. Check after download, send error if exceeded.

### 6. New Job + Payload

- `DownloadAudioJob` — mirrors `DownloadVideoJob`, invokes `DownloadAudioUseCase`
- `DownloadAudioPayload` — mirrors `DownloadVideoPayload`

### 7. Database Changes

**Migration: Add `media_type` column to `downloads` table:**
- Column: `media_type` VARCHAR, nullable, default null
- Values: 'video', 'audio'
- Null means: not yet determined (ambiguous, waiting for user choice)

**New enum `MediaType`** (string-backed):
- `Video = 'video'`
- `Audio = 'audio'`

**Entity `Download`** — add `mediaType` property (nullable `MediaType` enum).

**Enum `MessageType`** — add `Audio` case.

**DTO `CreateDownloadDto`** — add nullable `mediaType` parameter. `CreateDownloadUseCase` sets it on the entity.

### 8. Localization

New and updated translation keys (both EN and RU):

| Key | EN | RU |
|-----|----|----|
| `greeting` | Updated to mention audio+video support | Updated |
| `audio_queued` | "Downloading audio from {platform}..." | "Скачиваю аудио с {platform}..." |
| `audio_caption` | "Audio from {platform}" | "Аудио с {platform}" |
| `choose_media_type` | "What would you like to download?" | "Что хотите скачать?" |
| `button_video` | "Video" | "Видео" |
| `button_audio` | "Audio" | "Аудио" |
| `file_too_large` | Made generic: "File is too large ({size} MB, limit {limit} MB)" | Generic version |

Note: single generic `file_too_large` key for both video and audio (no separate `audio_file_too_large`).

## Error Handling

- try/catch/finally with cleanup in both UseCases
- yt-dlp failure → status Failed, user notification
- `sendVideo`/`sendAudio` failure → status Failed (fix: do NOT mark as Sent on send error)
- File too large → status Failed, user notification with size info
- Timeout: 300 seconds (same as video)

## File Structure (New/Modified)

**New files:**
- `app/src/Enum/MediaType.php`
- `app/src/UseCase/DownloadAudioUseCase.php`
- `app/src/UseCase/Dto/ResolvedPlatformDto.php`
- `app/src/Service/DownloadService.php`
- `app/src/Endpoint/Job/DownloadAudioJob.php`
- `app/src/Endpoint/Job/DownloadAudioPayload.php`
- `app/src/Endpoint/Telegram/Handler/MediaTypeCallbackHandler.php`
- Migration file for `media_type` column

**Modified files:**
- `app/config/telegram.php` — expanded platform config with mediaType, reordered
- `app/src/Application/Config/Platform.php` — add mediaType field
- `app/src/UseCase/ResolveVideoPlatformUseCase.php` → rename to `ResolveMediaPlatformUseCase`, return `ResolvedPlatformDto`
- `app/src/UseCase/Dto/CreateDownloadDto.php` — add mediaType parameter
- `app/src/UseCase/CreateDownloadUseCase.php` — set mediaType on entity
- `app/src/UseCase/DownloadVideoUseCase.php` — refactor to use DownloadService, fix send error handling
- `app/src/Endpoint/Telegram/Handler/UrlMessageHandler.php` — branching by mediaType, use DTO
- `app/src/Endpoint/Telegram/routes.php` — add callback query handler
- `app/src/Entity/Download.php` — add mediaType property
- `app/src/Enum/MessageType.php` — add Audio case
- `app/locale/en/messages.en.php` — new keys, update greeting + file_too_large
- `app/locale/ru/messages.ru.php` — new keys, update greeting + file_too_large
