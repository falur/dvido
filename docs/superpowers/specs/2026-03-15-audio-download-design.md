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

**Platform config** (`app/config/telegram.php`) — each platform entry gets a `mediaType` field:

| Pattern | Platform | MediaType |
|---------|----------|-----------|
| `music.youtube.com` | youtube_music | audio |
| `vk.com/audio`, `vk.com/music` | vk_audio | audio |
| `tiktok.com` | tiktok | video |
| `instagram.com/(reels\|p)/` | instagram | video |
| `rutube.ru/video/` | rutube | video |
| `youtube.com`, `youtu.be` | youtube | ambiguous |
| `vk.com/video` | vk | ambiguous |

Platform matching order matters — more specific patterns (music.youtube.com) must be checked before general ones (youtube.com).

`ResolveVideoPlatformUseCase` is renamed to `ResolveMediaPlatformUseCase` and returns a result containing: platform name, platform label, and `MediaType` (video / audio / null for ambiguous).

For URLs that don't match any configured platform — the bot responds with "unsupported platform" as it does today.

### 2. URL Handling Flow

**UrlMessageHandler** updated flow:
1. Resolve platform + mediaType
2. If platform is null → "unsupported" message (unchanged)
3. Create Download entity (with `mediaType` field set, or null for ambiguous)
4. If `mediaType` = video → push `DownloadVideoJob`, send "video_queued" message
5. If `mediaType` = audio → push `DownloadAudioJob`, send "audio_queued" message
6. If `mediaType` = null (ambiguous) → send message with inline keyboard ("Video" / "Audio" buttons), do NOT push any job yet

**New `MediaTypeCallbackHandler`** — handles inline button presses:
- Registered in `routes.php` via `$bot->onCallbackQuery()`
- Callback data format: `media:{downloadId}:{type}` (e.g., `media:42:audio`)
- Flow:
  1. Parse callback data
  2. Update Download entity with chosen `mediaType`
  3. Push appropriate Job (`DownloadVideoJob` or `DownloadAudioJob`)
  4. Edit original message: remove inline keyboard, show "queued" status
  5. Answer callback query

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
- Error handling delegates to `DownloadService`

### 5. DownloadAudioUseCase (New)

**New `DownloadAudioUseCase`** — uses `DownloadService` for shared operations.

**yt-dlp command for audio:**
```
yt-dlp -x --audio-format mp3 --audio-quality 0 --no-playlist --concurrent-fragments 4 -o {template} {url}
```

Flags:
- `-x` — extract audio only
- `--audio-format mp3` — convert to MP3
- `--audio-quality 0` — best quality

**Metadata extraction:** Before downloading, run `yt-dlp --dump-json {url}` to get title and artist/uploader for `sendAudio` metadata.

**Sending:** `$bot->sendAudio(InputFile::make($file), chat_id, caption, title: $title, performer: $performer)`

**File size limit:** Same 50 MB Telegram limit applies.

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

### 8. Localization

New translation keys (both EN and RU):

| Key | EN | RU |
|-----|----|----|
| `greeting` | Updated to mention audio support | Updated |
| `audio_queued` | "Downloading audio from {platform}..." | "Скачиваю аудио с {platform}..." |
| `audio_caption` | "Audio from {platform}" | "Аудио с {platform}" |
| `choose_media_type` | "What would you like to download?" | "Что хотите скачать?" |
| `button_video` | "Video" | "Видео" |
| `button_audio` | "Audio" | "Аудио" |
| `audio_file_too_large` | "Audio file too large..." | "Аудиофайл слишком большой..." |

## Error Handling

- Same pattern as video: try/catch/finally with cleanup
- yt-dlp failure → status Failed, user notification
- File too large → status Failed, user notification with size info
- Timeout: 300 seconds (same as video)

## File Structure (New/Modified)

**New files:**
- `app/src/Enum/MediaType.php`
- `app/src/UseCase/DownloadAudioUseCase.php`
- `app/src/Service/DownloadService.php`
- `app/src/Endpoint/Job/DownloadAudioJob.php`
- `app/src/Endpoint/Job/DownloadAudioPayload.php`
- `app/src/Endpoint/Telegram/Handler/MediaTypeCallbackHandler.php`
- Migration file for `media_type` column

**Modified files:**
- `app/config/telegram.php` — expanded platform config with mediaType
- `app/src/Application/Config/Platform.php` — add mediaType field
- `app/src/Application/Config/TelegramConfig.php` — if needed
- `app/src/UseCase/ResolveVideoPlatformUseCase.php` → rename + return mediaType
- `app/src/UseCase/DownloadVideoUseCase.php` — refactor to use DownloadService
- `app/src/Endpoint/Telegram/Handler/UrlMessageHandler.php` — branching by mediaType
- `app/src/Endpoint/Telegram/routes.php` — add callback query handler
- `app/src/Entity/Download.php` — add mediaType property
- `app/src/Enum/MessageType.php` — add Audio case
- `app/locale/en/messages.en.php` — new keys
- `app/locale/ru/messages.ru.php` — new keys
