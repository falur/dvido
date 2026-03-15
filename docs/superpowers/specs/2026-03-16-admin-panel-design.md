# Telegram Bot Admin Panel — Design Spec

## Overview

Simple in-bot admin panel for viewing users, their messages, and downloads with pagination. Accessible via `/admin` command, restricted to configured admin Telegram IDs.

## Authorization

- `ADMIN_IDS` environment variable: comma-separated Telegram user IDs (e.g., `ADMIN_IDS=123456,789012`)
- Added to `app/config/telegram.php` as `adminIds` key, parsed from env via `explode(',', ...)`
- `TelegramConfig::getAdminIds(): array<int>` method added
- `AdminMiddleware` checks `$bot->user()->id` against the list; silently ignores non-admins (no error response)
- Applied via Nutgram route group to admin-only routes

## Entry Point

- Command: `/admin`
- Route registered in `routes.php` inside a group with `AdminMiddleware`
- Callback queries matching `admin:{action}` also in the same middleware group

## Screens

### 1. Main Menu (`/admin` command)

- Text: `"Админ-панель"`
- Inline buttons: `[Пользователи]` (callback: `admin:users:0`)

### 2. Users List (`admin:users:{page}`)

- Text: `"Пользователи (всего: {count})"`
- 10 users per page, ordered by `created_at DESC`
- Each user is an inline button: `"{firstName} {lastName} (@{username})"` → callback `admin:user:{userId}`
- Navigation row: `[← Назад]` / `[Вперёд →]` (shown conditionally) + `[↩ Меню]`

### 3. User Detail (`admin:user:{userId}`)

- Text:
  ```
  Имя Фамилия
  @username
  Telegram ID: 123456
  Зарегистрирован: 2024-01-15
  Скачиваний: 42 | Сообщений: 128
  ```
- Inline buttons: `[Сообщения]` (`admin:user_msgs:{userId}:0`) + `[Скачивания]` (`admin:user_dls:{userId}:0`)
- Navigation: `[↩ К списку]` (`admin:users:0`)

### 4a. User Messages (`admin:user_msgs:{userId}:{page}`)

- Text: list of 10 messages, each line: `[→/←] Type | text (truncated to 50 chars) | date`
  - `→` = Incoming, `←` = Outgoing
- Ordered by `created_at DESC`
- Navigation: `[← Назад]` / `[Вперёд →]` + `[↩ К пользователю]` (`admin:user:{userId}`)

### 4b. User Downloads (`admin:user_dls:{userId}:{page}`)

- Text: list of 10 downloads, each line: `Platform | URL (truncated) | Status | date`
- Ordered by `created_at DESC`
- Navigation: `[← Назад]` / `[Вперёд →]` + `[↩ К пользователю]` (`admin:user:{userId}`)

## Architecture

### New Files

| File | Purpose |
|------|---------|
| `app/src/Endpoint/Telegram/Handler/AdminCommandHandler.php` | Handles `/admin` command, sends main menu |
| `app/src/Endpoint/Telegram/Handler/AdminCallbackHandler.php` | Handles all `admin:*` callbacks, routes to private methods |
| `app/src/Endpoint/Telegram/Middleware/AdminMiddleware.php` | Checks sender against `ADMIN_IDS` |

### Modified Files

| File | Change |
|------|--------|
| `app/src/Endpoint/Telegram/routes.php` | Add admin route group with middleware |
| `app/config/telegram.php` | Add `adminIds` config key |
| `app/src/Application/Config/TelegramConfig.php` | Add `getAdminIds()` method |
| `.env.example` | Add `ADMIN_IDS` variable |

### Callback Data Format

All admin callbacks use the prefix `admin:` followed by action and parameters separated by `:`:

- `admin:users:{page}` — users list
- `admin:user:{userId}` — user detail
- `admin:user_msgs:{userId}:{page}` — user messages
- `admin:user_dls:{userId}:{page}` — user downloads
- `admin:menu` — back to main menu

### UX Details

- All navigation via `editMessageText` — no new messages created, the original message is updated in place
- The `/admin` command sends a new message (since it's a command, not a callback)
- Pagination buttons shown conditionally (no "Назад" on first page, no "Вперёд" on last)
- Texts are hardcoded in Russian (no Translator usage for admin panel)

### Database Queries

No new Use Cases — queries are simple enough to live in the handler:

- Users list: `SELECT * FROM telegram_users ORDER BY created_at DESC LIMIT 10 OFFSET ?` + `COUNT(*)`
- User messages: Cycle Select on `messages` WHERE `telegram_user_id = ?` ORDER BY `created_at DESC` with limit/offset
- User downloads: Cycle Select on `downloads` WHERE `telegram_user_id = ?` ORDER BY `created_at DESC` with limit/offset
- Counts for user detail card: `COUNT(*)` on messages and downloads for the user

## Testing

- Unit test for `AdminMiddleware` — verify it blocks non-admins and passes admins
- Manual testing of navigation flow through the bot
