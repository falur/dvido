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

- Command: `/admin` (registered without `.description()` to hide from public command list)
- Route registered in `routes.php` inside a group with `AdminMiddleware`
- Callback queries matching `admin:*` also in the same middleware group

### Route Registration

```php
$bot->group(function (Nutgram $bot): void {
    $bot->onCommand('admin', AdminCommandHandler::class);
    $bot->onCallbackQueryData('admin:users:{page}', AdminCallbackHandler::class);
    $bot->onCallbackQueryData('admin:user:{userId}', AdminCallbackHandler::class);
    $bot->onCallbackQueryData('admin:user_msgs:{userId}:{page}', AdminCallbackHandler::class);
    $bot->onCallbackQueryData('admin:user_dls:{userId}:{page}', AdminCallbackHandler::class);
    $bot->onCallbackQueryData('admin:menu', AdminCallbackHandler::class);
})->middleware(AdminMiddleware::class);
```

## Screens

**Note:** `{userId}` in all callback data refers to the internal database primary key (`TelegramUser.id`), NOT `TelegramUser.telegramId`. This keeps callback data short and consistent with existing patterns (e.g., `media:{id}:{type}` uses `Download.id`). Telegram callback_data has a 64-byte limit; with internal PKs all callbacks stay well within this limit.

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
- Note: "Back to list" resets to page 0 — acceptable trade-off for simplicity

### 4a. User Messages (`admin:user_msgs:{userId}:{page}`)

- Text: list of 10 messages, each line: `[→/←] Type | text (truncated to 50 chars) | date`
  - `→` = Incoming, `←` = Outgoing
  - Type shown from MessageType enum (Text, Video, Command, etc.)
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
| `app/src/Endpoint/Telegram/Handler/AdminCallbackHandler.php` | Handles all `admin:*` callbacks via `__invoke`, routes by parsing callback prefix to private methods. Kept as single class for cohesion — these screens form one navigation flow. |
| `app/src/Endpoint/Telegram/Middleware/AdminMiddleware.php` | Checks sender against `ADMIN_IDS` |

### Modified Files

| File | Change |
|------|--------|
| `app/src/Endpoint/Telegram/routes.php` | Add admin route group with middleware |
| `app/config/telegram.php` | Add `adminIds` config key |
| `app/src/Application/Config/TelegramConfig.php` | Add `getAdminIds()` method |
| `.env.example` | Add `ADMIN_IDS` variable |
| `app/src/Repository/TelegramUserRepository.php` | Add `findPaginated(int $limit, int $offset)` and `count()` methods |
| `app/src/Repository/MessageRepository.php` | Add `findByUserPaginated(int $userId, int $limit, int $offset)` and `countByUser(int $userId)` |
| `app/src/Repository/DownloadRepository.php` | Add `findByUserPaginated(int $userId, int $limit, int $offset)` and `countByUser(int $userId)` |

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
- **Every callback handler path must call `$bot->answerCallbackQuery()`** to dismiss the loading spinner
- Pagination buttons shown conditionally (no "Назад" on first page, no "Вперёд" on last)
- Texts are hardcoded in Russian (no Translator usage for admin panel)

### Error Handling

- If a user/message/download lookup returns null (stale callback data), respond with `$bot->answerCallbackQuery(text: 'Не найдено')` and do not update the message
- If the users/messages/downloads list is empty, show a text like "Нет данных" with only the back button

### Database Queries

Pagination methods added to existing repositories (not raw queries in handlers):

- `TelegramUserRepository::findPaginated(int $limit, int $offset): array` + `count(): int`
- `MessageRepository::findByUserPaginated(int $userId, int $limit, int $offset): array` + `countByUser(int $userId): int`
- `DownloadRepository::findByUserPaginated(int $userId, int $limit, int $offset): array` + `countByUser(int $userId): int`

All queries ordered by `created_at DESC`.

## Testing

- Unit test for `AdminMiddleware` — verify it blocks non-admins and passes admins
- Manual testing of navigation flow through the bot
