# VK Audio Download via Playwright

**Date:** 2026-03-16
**Status:** Approved

## Overview

Download VK audio tracks using a Node.js CLI script powered by Playwright. The script intercepts network requests when a track is played in a headless browser, captures the audio stream URL, and downloads the file. PHP calls this script via `Symfony\Process`, following the same pattern as yt-dlp integration.

## Scope

- Individual VK audio tracks only (no playlists, no wall posts, no `vk.com/audiosXXX` library pages)
- One hardcoded server VK account for all users
- No metadata extraction — null passed for title/performer to `sendAudio()`
- URL pattern: `vk.com/audio` with numeric ID — matches `vk.com/audio-2001234_456789` (excludes `vk.com/audiosXXX` library pages, `m.vk.com` mobile URLs are out of scope)

## Architecture

### Node.js CLI Script

**Location:** `tools/vk-audio-dl/`

**Files:**
- `index.js` — main script (runs headless by default, `--login` runs headed)
- `package.json` — dependencies (playwright)

**Interface:**
```bash
# Download a track (headless)
node tools/vk-audio-dl/index.js \
  --url "https://vk.com/audio-2001234_456789" \
  --output "/tmp/audio_abc123.mp3" \
  --storage-state "runtime/vk-session.json"

# Initial login (headed mode, manual — requires display or xvfb-run on headless servers)
node tools/vk-audio-dl/index.js --login \
  --storage-state "runtime/vk-session.json"
```

**Exit codes:**
- `0` — success, file written to `--output`
- `1` — error (track not found, timeout, network error)
- `2` — VK session expired, admin must re-login

**Download flow:**
1. Load `storageState` (VK cookies/session)
2. Open track page in headless Chromium
3. Subscribe to `page.on('response')` — filter by `Content-Type: audio/*` or VK audio streaming URL pattern
4. Click Play button
5. Wait for audio stream URL interception
6. Extract audio URL from the intercepted response. If VK uses range requests (partial content), collect the full URL and download it separately with a single full-range fetch. If VK delivers the complete file, use `response.body()` directly
7. Save as `.mp3` to `--output` path. VK streams mp3 natively; no format conversion needed

**Session management:**
- First login: `--login` flag opens browser in headed mode, admin logs in manually (including 2FA if enabled — SMS, authenticator app, etc.), session saved to `storageState.json`
- 2FA is handled naturally during manual login — Playwright waits for the admin to complete the full login flow before saving the session
- If VK re-requests 2FA (e.g., due to IP change), the session expires and admin must re-run `--login`
- On headless-only servers: `xvfb-run` is needed only for `--login` (headed mode). Normal downloads run headless natively — no xvfb needed
- Alternative: run `--login` on a local machine with display, then copy `vk-session.json` to the server
- Subsequent runs: headless mode with saved session
- Session file stored in `runtime/` (gitignored)

### PHP Integration

**No new Job/Payload/UseCase classes.** The existing `DownloadAudioUseCase` already handles all audio platforms via `MediaType::Audio` routing in `UrlMessageHandler`. VK audio integrates by making `DownloadAudioUseCase` platform-aware.

**New files:**

1. **`VkAudioDownloader`** service class (`app/src/Service/VkAudioDownloader.php`):
   - Encapsulates Node.js CLI script invocation
   - Constructor injects `TelegramConfig` (for paths) and `LoggerInterface`
   - Method: `download(string $url, string $outputPath): void`
   - Builds command: `node {config.vkAudioDlPath} --url {url} --output {outputPath} --storage-state {config.vkSessionPath}`
   - Executes via `Symfony\Process` with 60-second timeout (allows for Chromium cold start; script's internal timeout is 30s)
   - Exit code 0: returns (file at outputPath)
   - Exit code 1: throws `RuntimeException` with stderr
   - Exit code 2: throws `VkSessionExpiredException`

2. **`VkSessionExpiredException`** (`app/src/Exception/VkSessionExpiredException.php`):
   - Extends `RuntimeException`
   - Signals that the VK session needs manual admin re-login

**Modified files:**

3. **`DownloadAudioUseCase`**:
   - Inject `VkAudioDownloader` via constructor
   - `execute()`: pass `$download->platform` to `downloadAudio()`
   - `downloadAudio(string $url, string $platform)`: if `$platform === 'vk_audio'`, generate output path and call `$this->vkAudioDownloader->download($url, $outputPath)`, return `[$outputPath, null]`
   - Otherwise: existing yt-dlp logic (unchanged)
   - Add separate `catch (VkSessionExpiredException $e)` **before** the generic `catch (\Throwable $e)`:
     - `$this->logger->warning('VK session expired, admin re-login required', ['url' => $download->url])`
     - Send generic user message: `$this->translator->trans('download_failed')` (user sees "download failed", not internal details)
     - `$this->downloadService->markFailed($download, 'VK session expired')`

4. **`telegram.php`** — two changes:
   - Add `vk_audio` platform **before** the existing `vk` entry:
     ```php
     new Platform(name: 'vk_audio', pattern: '#vk\.com/audio-?\d+_\d+#i', label: 'VK Audio', mediaType: MediaType::Audio),
     ```
   - Add config keys:
     ```php
     'vkAudioDlPath' => env('VK_AUDIO_DL_PATH', directory('root') . 'tools/vk-audio-dl/index.js'),
     'vkSessionPath' => env('VK_SESSION_PATH', directory('runtime') . 'vk-session.json'),
     ```

5. **`TelegramConfig`** — add getters:
   - `getVkAudioDlPath(): string`
   - `getVkSessionPath(): string`

6. **`.env.example`** — add:
   ```
   VK_AUDIO_DL_PATH=tools/vk-audio-dl/index.js
   VK_SESSION_PATH=runtime/vk-session.json
   ```

**No changes needed to:**
- `UrlMessageHandler` — already routes `MediaType::Audio` to `DownloadAudioJob`
- `DownloadAudioJob` / `DownloadAudioPayload` — reused as-is
- `queue.php` — no new job to register
- `extractMetadata()` — already handles `null` infoJsonPath, returns `['title' => null, 'performer' => null]`

## Error Handling

| Scenario | Exit Code | PHP Action |
|---|---|---|
| Track downloaded | 0 | sendAudio → status `sent` |
| Track not found / private | 1 | RuntimeException → generic "download failed" to user, status `failed` |
| VK session expired | 2 | VkSessionExpiredException → generic "download failed" to user, `logger->warning()` for admin, status `failed` |
| Timeout (play didn't start) | 1 | Same as track not found |
| Chromium launch failure | 1 | RuntimeException with stderr (missing binary, crashed) — same flow as generic error |
| File > 50 MB | — | Existing size check in `DownloadAudioUseCase` handles this. Note: unlike yt-dlp's `--max-filesize`, there's no early abort — the full file is downloaded before PHP checks. Accepted trade-off for MVP (audio files rarely exceed 50 MB) |

**Session expiry notification:** `LoggerInterface::warning()` — admin monitors logs via existing infrastructure (RoadRunner stderr / log aggregation). No separate notification channel for MVP.

## Deployment

- Node.js (18+) and npm must be available on the server
- `npm install` in `tools/vk-audio-dl/` installs Playwright dependency
- `npx playwright install chromium` to install browser binary (separate step, not automatic — no postinstall script)
- Add `VK_AUDIO_DL_PATH` and `VK_SESSION_PATH` to `.env`
- Initial session setup: `node tools/vk-audio-dl/index.js --login --storage-state runtime/vk-session.json`
  - On headless servers: `xvfb-run node tools/vk-audio-dl/index.js --login ...` or copy `vk-session.json` from a local machine
- Session file (`runtime/vk-session.json`) is gitignored
- Ansible playbook additions (deferred to implementation): Node.js installation, npm install in `tools/vk-audio-dl/`, Playwright browser install, session file permissions (`chmod 600 runtime/vk-session.json`)
