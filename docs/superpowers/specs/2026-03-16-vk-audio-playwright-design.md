# VK Audio Download via Playwright

**Date:** 2026-03-16
**Status:** Approved

## Overview

Download VK audio tracks using a Node.js CLI script powered by Playwright. The script intercepts network requests when a track is played in a headless browser, captures the audio stream URL, and downloads the file. PHP calls this script via `Symfony\Process`, following the same pattern as yt-dlp integration.

## Scope

- Individual VK audio tracks only (no playlists, no wall posts)
- One hardcoded server VK account for all users
- No metadata extraction (artist/title) — just the audio file
- Links matching `vk.com/audio`

## Architecture

### Node.js CLI Script

**Location:** `tools/vk-audio-dl/`

**Files:**
- `index.js` — main script
- `package.json` — dependencies (playwright)

**Interface:**
```bash
# Download a track
node tools/vk-audio-dl/index.js \
  --url "https://vk.com/audio-2001234_456789" \
  --output "/tmp/audio_abc123.mp3" \
  --storage-state "runtime/vk-session.json"

# Initial login (headed mode, manual)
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
6. Download audio file via intercepted URL
7. Save to `--output` path

**Session management:**
- First login: `--login` flag opens headed browser, admin logs in manually, session saved to `storageState.json`
- Subsequent runs: headless mode with saved session
- Session file stored in `runtime/` (gitignored)

### PHP Integration

**New files:**

1. **`DownloadVkAudioUseCase`** — calls Node.js script via `Symfony\Process`:
   - Builds command: `node {VK_AUDIO_DL_PATH} --url ... --output ... --storage-state ...`
   - Handles exit codes (0/1/2)
   - Sends file via `Nutgram::sendAudio()` (no metadata)
   - Updates Download entity status

2. **`DownloadVkAudioJob`** — queue job handler, invokes `DownloadVkAudioUseCase`

3. **`DownloadVkAudioPayload`** — readonly DTO (url, downloadId, chatId)

**Modified files:**

4. **`telegram.php`** — add `vk_audio` platform:
   ```php
   'vk_audio' => [
       'regex' => '#vk\.com/audio#i',
       'mediaType' => MediaType::Audio,
   ],
   ```
   Must appear **before** `vk` (video) entry — order matters for matching.

5. **`UrlMessageHandler`** — route `vk_audio` platform to `DownloadVkAudioJob`

6. **`queue.php`** — register `DownloadVkAudioJob` handler

**New environment variables:**
- `VK_AUDIO_DL_PATH` — path to script (default: `tools/vk-audio-dl/index.js`)
- `VK_SESSION_PATH` — path to storageState (default: `runtime/vk-session.json`)

## Error Handling

| Scenario | Exit Code | PHP Action |
|---|---|---|
| Track downloaded | 0 | sendAudio → status `sent` |
| Track not found / private | 1 | Message user "Track unavailable", status `failed` |
| VK session expired | 2 | Message user "VK session expired", status `failed`, admin log |
| Timeout (play didn't start) | 1 | "Download failed", status `failed` |
| File > 50 MB | — | PHP checks size, rejects or sends as Document |

**Timeouts:**
- Playwright: 30 seconds for entire process (open + play + intercept + download)
- Symfony Process: 60 seconds (buffer for Chromium startup)

## Deployment

- Node.js + npm must be available on the server
- `npm install` in `tools/vk-audio-dl/` installs Playwright + Chromium
- `npx playwright install chromium` to install browser
- Session file (`runtime/vk-session.json`) created via `--login` on first setup
- Ansible playbook needs tasks for Node.js setup and Playwright browser installation
