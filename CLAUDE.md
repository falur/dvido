# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Telegram bot that downloads videos from YouTube, TikTok, Instagram Reels/Posts/Stories, VK, and Rutube via yt-dlp and sends them back to users.

**Tech Stack:** PHP 8.5+, Spiral Framework 3.15, RoadRunner, PostgreSQL, Cycle ORM, Nutgram (Telegram bot framework), yt-dlp

## Commands

```bash
# Development
./rr serve                                    # Start RoadRunner server (HTTP + queue workers)
php app.php telegram:set-webhook <url>        # Register webhook with Telegram API

# Database
php app.php migrate                           # Run migrations
php app.php migrate:rollback                  # Rollback last migration

# Code Quality
composer cs:fix                               # PHP-CS-Fixer
composer psalm                                # Static analysis (level 2)
composer test                                 # PHPUnit tests

# Queue debugging
php app.php queue:listen memory               # Watch queue processing
```

## Architecture

### Request Flow
```
Telegram webhook POST → TelegramController → Nutgram router → Handler
                                                                ↓
                                                    Queue job (DownloadVideoJob)
                                                                ↓
                                                    DownloadVideoUseCase
                                                    (yt-dlp → sendVideo)
```

### Key Directories
- `app/src/Endpoint/Telegram/` - Bot handlers and routes (`routes.php` defines onCommand/onText/onMessage)
- `app/src/Endpoint/Web/` - HTTP controllers (webhook endpoint: `POST /api/telegram/webhook`)
- `app/src/Endpoint/Job/` - RoadRunner queue job handlers
- `app/src/UseCase/` - Business logic (Clean Architecture pattern)
- `app/src/Entity/` - Cycle ORM entities (TelegramUser, Download, Message)
- `app/config/` - Framework configuration files

### Important Integration Details

1. **Nutgram + RoadRunner**: Use `$bot->processUpdate(Update::fromJson($body))` not `$bot->run()` since RoadRunner doesn't populate `php://input`

2. **Spiral DI**: PSR-11 container passed to Nutgram via `Configuration::container` - all handlers are auto-resolved with full dependency injection

3. **File Size Limit**: Telegram's sendVideo limit is 50 MB. yt-dlp uses `--max-filesize 50M` flag

4. **Platform Detection**: `ResolveVideoPlatformUseCase` matches URLs via regex patterns defined in `app/config/telegram.php`

### Database Schema
- `telegram_users` - Bot users (telegram_id unique)
- `downloads` - Download records with status enum (pending → downloading → downloaded → sending → sent/failed)
- `messages` - Message history (incoming/outgoing)

## Environment Variables

Key variables in `.env`:
- `TELEGRAM_BOT_TOKEN` - Bot token from @BotFather
- `YT_DLP_PATH` - Path to yt-dlp binary
- `DOWNLOAD_DIR` - Temporary download directory (default: `runtime/downloads`)
- `DB_*` - PostgreSQL connection settings

## Communication Rules

- **Always use the AskUserQuestion tool** when asking the user questions. Never ask questions as plain text output.

## Deployment

Ansible playbooks in `ansible/` handle production setup. Secrets managed via `ansible-vault` in `group_vars/vault.yml`.
