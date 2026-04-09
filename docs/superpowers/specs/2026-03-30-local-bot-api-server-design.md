# Local Bot API Server — Design Spec

## Context

The bot currently uses the standard Telegram Bot API with a 50 MB file size limit for sending media. Users frequently encounter "file too large" errors when downloading longer videos or high-quality audio. By deploying a self-hosted Telegram Bot API Local Server, the limit increases to 2 GB, and files are sent via localhost HTTP to the local server which relays them to Telegram over MTProto.

## Solution

Deploy [telegram-bot-api](https://github.com/tdlib/telegram-bot-api) on the production server via Ansible + systemd. Update the PHP bot code to use the local API endpoint when configured.

## Architecture

```
User sends URL → Bot (RoadRunner) → Queue Job → yt-dlp downloads file
                                                        ↓
                                              File on disk (up to 2 GB)
                                                        ↓
                              Nutgram (multipart upload) → Local Bot API Server (localhost:8081)
                                                        ↓
                                              Telegram MTProto → User
```

The Local Bot API Server runs as a systemd service on the same VPS. The bot communicates with it over localhost HTTP — no TLS needed. Files are still uploaded as multipart HTTP (Nutgram's `isLocal` flag only affects file *downloads*, not uploads), but since both services are on localhost the transfer is effectively instantaneous.

## Changes

### 1. PHP Code

#### `app/config/telegram.php`
- Add `apiUrl` key: `env('TELEGRAM_API_URL', '') ?: null`
- Make `maxFileSize` dynamic: 2 GB when `apiUrl` is set, 50 MB otherwise

#### `app/src/Application/Config/TelegramConfig.php`
- Add `getApiUrl(): ?string` method — returns `null` when not configured
- Add `isLocal(): bool` method — `true` when `getApiUrl() !== null`
- Update `getMaxFileSize()` to return 2 GB when `isLocal()`

#### `app/src/Application/Bootloader/TelegramBootloader.php`
- Pass `apiUrl` and `isLocal` to Nutgram `Configuration`:
  ```php
  apiUrl: $config->isLocal() ? $config->getApiUrl() : Configuration::DEFAULT_API_URL,
  isLocal: $config->isLocal(),
  ```
- Increase `clientTimeout` to 600 when local (2 GB over localhost + MTProto relay can take time)

#### Use cases — NO changes needed
`InputFile::make()` already accepts both resources and file paths. The current `fopen()` + multipart upload pattern works correctly with the Local API Server. No code changes in `DownloadVideoUseCase` or `DownloadAudioUseCase`.

#### `app/src/UseCase/DownloadVideoUseCase.php` — yt-dlp format
- Keep current 480p format as-is (no quality change)
- Add `--max-filesize` flag: `2000M` when local, `50M` when standard API
- `TelegramConfig` already injected into the use case

#### `app/src/UseCase/DownloadAudioUseCase.php` — yt-dlp
- Add `--max-filesize 2000M` flag when local, no other changes needed (audio doesn't have height restriction)

### 2. Environment

#### `.env.example`
Add:
```
TELEGRAM_API_URL=
```

#### `ansible/templates/env.j2`
Add:
```
TELEGRAM_API_URL={{ telegram_api_url | default('') }}
```
Note: default is empty string (= standard API). Production `group_vars/all.yml` explicitly sets the local URL.

### 3. Ansible — New Role `telegram-bot-api`

#### Build dependencies
Install: `cmake`, `gperf`, `zlib1g-dev`, `libssl-dev`, `g++`, `git`

#### Build from source
Clone `tdlib/telegram-bot-api`, build with cmake. Place binary at `/usr/local/bin/telegram-bot-api`.

#### systemd unit `/etc/systemd/system/telegram-bot-api.service`
```ini
[Unit]
Description=Telegram Bot API Server
After=network.target

[Service]
Type=simple
User=www-data
ExecStart=/usr/local/bin/telegram-bot-api \
  --api-id={{ vault_telegram_api_id }} \
  --api-hash={{ vault_telegram_api_hash }} \
  --local \
  --http-port=8081 \
  --dir=/home/www-data/telegram-bot-api \
  --log=/home/www-data/app/shared/logs/telegram-bot-api.log
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

#### Data directory
Create `/home/www-data/telegram-bot-api` owned by `www-data`.

#### Logrotate
Add rotation config for `telegram-bot-api.log`.

### 4. Ansible — Updates to existing config

#### `group_vars/all.yml`
Add:
```yaml
telegram_api_port: 8081
telegram_api_url: "http://127.0.0.1:{{ telegram_api_port }}"
```

#### `group_vars/vault.yml.example`
Add:
```yaml
vault_telegram_api_id: "your_api_id"
vault_telegram_api_hash: "your_api_hash"
```

#### `playbooks/server.yml`
Add `telegram-bot-api` role before `app-structure`, with tags `[telegram-bot-api, bot-api]`.

#### `playbooks/server.yml` post_tasks
Add `telegram-bot-api` to services that must be running.

#### RoadRunner systemd dependency
Add `telegram-bot-api.service` to `After=` and `Wants=` (not `Requires=`) in roadrunner service — so the bot still starts in dev/staging environments without the local API server.

### 5. Security

Port 8081 must NOT be exposed via UFW. The local API server listens on `127.0.0.1` only, which is correct by default. No firewall changes needed.

## Migration: logOut from standard API

**Before** starting the Local Bot API Server for the first time, call `logOut` on the standard Telegram API to avoid session conflicts:

```bash
curl https://api.telegram.org/bot<TOKEN>/logOut
```

After `logOut`, the bot cannot use the standard API for 10 minutes. Plan the switch accordingly.

## Verification

1. **Local dev (without Local API Server)**: Bot works as before — `TELEGRAM_API_URL` empty, 50 MB limit, standard API
2. **Production setup**:
   - Call `logOut` on standard API
   - Start `telegram-bot-api` service
   - Re-register webhook: `php app.php telegram:set-webhook <url>` (pointed at Local API Server)
   - `systemctl status telegram-bot-api` — service running
   - `curl http://127.0.0.1:8081/bot<TOKEN>/getMe` — health check
3. **Functional tests**:
   - Send a video URL that produces a file >50 MB — should succeed
   - Send a video URL that produces a file >2 GB — should show "file too large" with 2000 MB limit
   - Send a short video — still works (backward compat)
4. **Code quality**: `composer test` and `composer psalm` — no regressions
