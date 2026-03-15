# Admin Panel Implementation Plan

> **For agentic workers:** REQUIRED: Use superpowers:subagent-driven-development (if subagents available) or superpowers:executing-plans to implement this plan. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add an in-bot admin panel to the Telegram bot for viewing users, their messages, and downloads with inline keyboard pagination.

**Architecture:** `/admin` command + inline keyboard callbacks, all behind `AdminMiddleware` that checks `ADMIN_IDS` from env. Single `AdminCallbackHandler` routes all `admin:*` callbacks to private methods. Pagination queries live in repositories.

**Tech Stack:** PHP 8.5, Spiral Framework, Nutgram, Cycle ORM

**Spec:** `docs/superpowers/specs/2026-03-16-admin-panel-design.md`

---

## File Map

| File | Action | Responsibility |
|------|--------|---------------|
| `app/config/telegram.php` | Modify | Add `adminIds` config key |
| `app/src/Application/Config/TelegramConfig.php` | Modify | Add `getAdminIds()` method |
| `.env.sample` | Modify | Add `ADMIN_IDS` variable |
| `app/src/Endpoint/Telegram/Middleware/AdminMiddleware.php` | Create | Check sender against admin IDs |
| `app/src/Repository/TelegramUserRepository.php` | Modify | Add `findPaginated()` and `count()` |
| `app/src/Repository/MessageRepository.php` | Modify | Add `findByUserPaginated()` and `countByUser()` |
| `app/src/Repository/DownloadRepository.php` | Modify | Add `findByUserPaginated()` and `countByUser()` |
| `app/src/Endpoint/Telegram/Handler/AdminCommandHandler.php` | Create | Handle `/admin` command |
| `app/src/Endpoint/Telegram/Handler/AdminCallbackHandler.php` | Create | Handle all `admin:*` callbacks |
| `app/src/Endpoint/Telegram/routes.php` | Modify | Add admin route group |
| `tests/Unit/AdminMiddlewareTest.php` | Create | Test middleware authorization |

---

## Chunk 1: Config + Middleware

### Task 1: Add admin IDs to config

**Files:**
- Modify: `.env.sample`
- Modify: `app/config/telegram.php`
- Modify: `app/src/Application/Config/TelegramConfig.php`

- [ ] **Step 1: Add `ADMIN_IDS` to `.env.sample`**

Add after the `TELEGRAM_WEBHOOK_SECRET=` line:

```
ADMIN_IDS=
```

- [ ] **Step 2: Add `adminIds` to config array**

In `app/config/telegram.php`, add after `'botToken'` line:

```php
'adminIds' => array_filter(
    array_map('intval', explode(',', env('ADMIN_IDS', ''))),
    static fn(int $id): bool => $id > 0,
),
```

- [ ] **Step 3: Add `getAdminIds()` to `TelegramConfig`**

In `app/src/Application/Config/TelegramConfig.php`, add `'adminIds' => []` to the `$config` defaults array, and add this method:

```php
/**
 * @return list<int>
 */
public function getAdminIds(): array
{
    /** @var list<int> */
    return $this->config['adminIds'] ?? [];
}
```

- [ ] **Step 4: Commit**

```bash
git add .env.sample app/config/telegram.php app/src/Application/Config/TelegramConfig.php
git commit -m "feat(admin): add ADMIN_IDS config"
```

---

### Task 2: Create AdminMiddleware

**Files:**
- Create: `app/src/Endpoint/Telegram/Middleware/AdminMiddleware.php`
- Create: `tests/Unit/AdminMiddlewareTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/AdminMiddlewareTest.php`:

```php
<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Config\TelegramConfig;
use App\Endpoint\Telegram\Middleware\AdminMiddleware;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\User\User;

final class AdminMiddlewareTest extends TestCase
{
    #[Test]
    public function it_calls_next_for_admin_user(): void
    {
        $config = $this->createMock(TelegramConfig::class);
        $config->method('getAdminIds')->willReturn([111111]);

        $bot = $this->createMock(Nutgram::class);
        $user = new User();
        $user->id = 111111;
        $bot->method('user')->willReturn($user);

        $middleware = new AdminMiddleware($config);

        $called = false;
        $middleware($bot, static function () use (&$called): void {
            $called = true;
        });

        $this->assertTrue($called);
    }

    #[Test]
    public function it_blocks_non_admin_user(): void
    {
        $config = $this->createMock(TelegramConfig::class);
        $config->method('getAdminIds')->willReturn([111111]);

        $bot = $this->createMock(Nutgram::class);
        $user = new User();
        $user->id = 999999;
        $bot->method('user')->willReturn($user);

        $middleware = new AdminMiddleware($config);

        $called = false;
        $middleware($bot, static function () use (&$called): void {
            $called = true;
        });

        $this->assertFalse($called);
    }

    #[Test]
    public function it_blocks_when_no_user(): void
    {
        $config = $this->createMock(TelegramConfig::class);
        $config->method('getAdminIds')->willReturn([111111]);

        $bot = $this->createMock(Nutgram::class);
        $bot->method('user')->willReturn(null);

        $middleware = new AdminMiddleware($config);

        $called = false;
        $middleware($bot, static function () use (&$called): void {
            $called = true;
        });

        $this->assertFalse($called);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `composer test -- --filter AdminMiddlewareTest`
Expected: FAIL — `AdminMiddleware` class not found.

- [ ] **Step 3: Write AdminMiddleware**

Create `app/src/Endpoint/Telegram/Middleware/AdminMiddleware.php`:

```php
<?php

declare(strict_types=1);

namespace App\Endpoint\Telegram\Middleware;

use App\Application\Config\TelegramConfig;
use SergiX44\Nutgram\Nutgram;

final readonly class AdminMiddleware
{
    public function __construct(
        private TelegramConfig $config,
    ) {}

    public function __invoke(Nutgram $bot, callable $next): void
    {
        $userId = $bot->user()?->id;

        if ($userId === null || !\in_array($userId, $this->config->getAdminIds(), true)) {
            return;
        }

        $next($bot);
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `composer test -- --filter AdminMiddlewareTest`
Expected: 3 tests, 3 assertions, all PASS.

- [ ] **Step 5: Commit**

```bash
git add app/src/Endpoint/Telegram/Middleware/AdminMiddleware.php tests/Unit/AdminMiddlewareTest.php
git commit -m "feat(admin): add AdminMiddleware with tests"
```

---

## Chunk 2: Repository pagination methods

### Task 3: Add pagination to TelegramUserRepository

**Files:**
- Modify: `app/src/Repository/TelegramUserRepository.php`

- [ ] **Step 1: Add `findPaginated()` and `count()` methods**

Add to `TelegramUserRepository`:

```php
/**
 * @return list<TelegramUser>
 */
public function findPaginated(int $limit, int $offset): array
{
    return $this->select()
        ->orderBy('createdAt', 'DESC')
        ->limit($limit)
        ->offset($offset)
        ->fetchAll();
}

public function count(): int
{
    return $this->select()->count();
}
```

- [ ] **Step 2: Commit**

```bash
git add app/src/Repository/TelegramUserRepository.php
git commit -m "feat(admin): add pagination to TelegramUserRepository"
```

---

### Task 4: Add pagination to MessageRepository

**Files:**
- Modify: `app/src/Repository/MessageRepository.php`

- [ ] **Step 1: Add `findByUserPaginated()` and `countByUser()` methods**

Replace the empty class body with:

```php
final class MessageRepository extends Repository
{
    /**
     * @return list<Message>
     */
    public function findByUserPaginated(int $userId, int $limit, int $offset): array
    {
        return $this->select()
            ->where('telegramUser.id', $userId)
            ->orderBy('createdAt', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->fetchAll();
    }

    public function countByUser(int $userId): int
    {
        return $this->select()
            ->where('telegramUser.id', $userId)
            ->count();
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add app/src/Repository/MessageRepository.php
git commit -m "feat(admin): add pagination to MessageRepository"
```

---

### Task 5: Add pagination to DownloadRepository

**Files:**
- Modify: `app/src/Repository/DownloadRepository.php`

- [ ] **Step 1: Add `findByUserPaginated()` and `countByUser()` methods**

Replace the empty class body with:

```php
final class DownloadRepository extends Repository
{
    /**
     * @return list<Download>
     */
    public function findByUserPaginated(int $userId, int $limit, int $offset): array
    {
        return $this->select()
            ->where('telegramUser.id', $userId)
            ->orderBy('createdAt', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->fetchAll();
    }

    public function countByUser(int $userId): int
    {
        return $this->select()
            ->where('telegramUser.id', $userId)
            ->count();
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add app/src/Repository/DownloadRepository.php
git commit -m "feat(admin): add pagination to DownloadRepository"
```

---

## Chunk 3: Admin handlers

### Task 6: Create AdminCommandHandler

**Files:**
- Create: `app/src/Endpoint/Telegram/Handler/AdminCommandHandler.php`

- [ ] **Step 1: Create the handler**

Create `app/src/Endpoint/Telegram/Handler/AdminCommandHandler.php`:

```php
<?php

declare(strict_types=1);

namespace App\Endpoint\Telegram\Handler;

use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

final readonly class AdminCommandHandler
{
    public function __invoke(Nutgram $bot): void
    {
        $bot->sendMessage(
            text: 'Админ-панель',
            reply_markup: InlineKeyboardMarkup::make()
                ->addRow(
                    InlineKeyboardButton::make(
                        text: 'Пользователи',
                        callback_data: 'admin:users:0',
                    ),
                ),
        );
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add app/src/Endpoint/Telegram/Handler/AdminCommandHandler.php
git commit -m "feat(admin): add AdminCommandHandler"
```

---

### Task 7: Create AdminCallbackHandler

**Files:**
- Create: `app/src/Endpoint/Telegram/Handler/AdminCallbackHandler.php`

- [ ] **Step 1: Create the handler with all screen methods**

Create `app/src/Endpoint/Telegram/Handler/AdminCallbackHandler.php`:

```php
<?php

declare(strict_types=1);

namespace App\Endpoint\Telegram\Handler;

use App\Entity\Download;
use App\Entity\Message;
use App\Entity\TelegramUser;
use App\Repository\DownloadRepository;
use App\Repository\MessageRepository;
use App\Repository\TelegramUserRepository;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

final readonly class AdminCallbackHandler
{
    private const int PER_PAGE = 10;

    public function __construct(
        private TelegramUserRepository $userRepository,
        private MessageRepository $messageRepository,
        private DownloadRepository $downloadRepository,
    ) {}

    public function __invoke(Nutgram $bot): void
    {
        $data = $bot->callbackQuery()?->data;

        if ($data === null) {
            return;
        }

        $parts = explode(':', $data);

        // Remove 'admin' prefix
        array_shift($parts);

        match ($parts[0] ?? null) {
            'menu' => $this->showMenu($bot),
            'users' => $this->showUsers($bot, (int) ($parts[1] ?? 0)),
            'user' => $this->showUser($bot, (int) ($parts[1] ?? 0)),
            'user_msgs' => $this->showUserMessages($bot, (int) ($parts[1] ?? 0), (int) ($parts[2] ?? 0)),
            'user_dls' => $this->showUserDownloads($bot, (int) ($parts[1] ?? 0), (int) ($parts[2] ?? 0)),
            default => $bot->answerCallbackQuery(text: 'Неизвестная команда'),
        };

        $bot->answerCallbackQuery();
    }

    private function showMenu(Nutgram $bot): void
    {
        $bot->editMessageText(
            text: 'Админ-панель',
            reply_markup: InlineKeyboardMarkup::make()
                ->addRow(
                    InlineKeyboardButton::make(
                        text: 'Пользователи',
                        callback_data: 'admin:users:0',
                    ),
                ),
        );
    }

    private function showUsers(Nutgram $bot, int $page): void
    {
        $total = $this->userRepository->count();
        $users = $this->userRepository->findPaginated(self::PER_PAGE, $page * self::PER_PAGE);

        $keyboard = InlineKeyboardMarkup::make();

        if ($total === 0) {
            $bot->editMessageText(
                text: 'Пользователи (всего: 0)' . "\n\nНет данных",
                reply_markup: $keyboard->addRow(
                    InlineKeyboardButton::make(text: '↩ Меню', callback_data: 'admin:menu'),
                ),
            );
            return;
        }

        /** @var TelegramUser $user */
        foreach ($users as $user) {
            $name = trim($user->firstName . ' ' . ($user->lastName ?? ''));
            $username = $user->username !== null ? " (@{$user->username})" : '';
            $keyboard->addRow(
                InlineKeyboardButton::make(
                    text: $name . $username,
                    callback_data: "admin:user:{$user->id}",
                ),
            );
        }

        // Pagination row
        $navRow = [];
        if ($page > 0) {
            $navRow[] = InlineKeyboardButton::make(text: '← Назад', callback_data: 'admin:users:' . ($page - 1));
        }
        $totalPages = (int) ceil($total / self::PER_PAGE);
        if ($page < $totalPages - 1) {
            $navRow[] = InlineKeyboardButton::make(text: 'Вперёд →', callback_data: 'admin:users:' . ($page + 1));
        }
        if ($navRow !== []) {
            $keyboard->addRow(...$navRow);
        }
        $keyboard->addRow(
            InlineKeyboardButton::make(text: '↩ Меню', callback_data: 'admin:menu'),
        );

        $bot->editMessageText(
            text: "Пользователи (всего: {$total})",
            reply_markup: $keyboard,
        );
    }

    private function showUser(Nutgram $bot, int $userId): void
    {
        /** @var TelegramUser|null $user */
        $user = $this->userRepository->findByPK($userId);

        if ($user === null) {
            $bot->answerCallbackQuery(text: 'Не найдено');
            return;
        }

        $messageCount = $this->messageRepository->countByUser($userId);
        $downloadCount = $this->downloadRepository->countByUser($userId);

        $name = trim($user->firstName . ' ' . ($user->lastName ?? ''));
        $username = $user->username !== null ? "@{$user->username}" : '—';
        $date = $user->createdAt->format('Y-m-d');

        $text = "{$name}\n{$username}\nTelegram ID: {$user->telegramId}\nЗарегистрирован: {$date}\nСкачиваний: {$downloadCount} | Сообщений: {$messageCount}";

        $bot->editMessageText(
            text: $text,
            reply_markup: InlineKeyboardMarkup::make()
                ->addRow(
                    InlineKeyboardButton::make(text: 'Сообщения', callback_data: "admin:user_msgs:{$userId}:0"),
                    InlineKeyboardButton::make(text: 'Скачивания', callback_data: "admin:user_dls:{$userId}:0"),
                )
                ->addRow(
                    InlineKeyboardButton::make(text: '↩ К списку', callback_data: 'admin:users:0'),
                ),
        );
    }

    private function showUserMessages(Nutgram $bot, int $userId, int $page): void
    {
        $total = $this->messageRepository->countByUser($userId);
        $messages = $this->messageRepository->findByUserPaginated($userId, self::PER_PAGE, $page * self::PER_PAGE);

        $keyboard = InlineKeyboardMarkup::make();

        if ($total === 0) {
            $bot->editMessageText(
                text: "Сообщения пользователя\n\nНет данных",
                reply_markup: $keyboard->addRow(
                    InlineKeyboardButton::make(text: '↩ К пользователю', callback_data: "admin:user:{$userId}"),
                ),
            );
            return;
        }

        $lines = ["Сообщения (всего: {$total})\n"];

        /** @var Message $message */
        foreach ($messages as $message) {
            $arrow = $message->direction->value === 'incoming' ? '→' : '←';
            $type = $message->type->value;
            $textPreview = $message->text !== null ? mb_substr($message->text, 0, 50) : '—';
            $date = $message->createdAt->format('m-d H:i');
            $lines[] = "{$arrow} {$type} | {$textPreview} | {$date}";
        }

        // Pagination row
        $navRow = [];
        if ($page > 0) {
            $navRow[] = InlineKeyboardButton::make(text: '← Назад', callback_data: "admin:user_msgs:{$userId}:" . ($page - 1));
        }
        $totalPages = (int) ceil($total / self::PER_PAGE);
        if ($page < $totalPages - 1) {
            $navRow[] = InlineKeyboardButton::make(text: 'Вперёд →', callback_data: "admin:user_msgs:{$userId}:" . ($page + 1));
        }
        if ($navRow !== []) {
            $keyboard->addRow(...$navRow);
        }
        $keyboard->addRow(
            InlineKeyboardButton::make(text: '↩ К пользователю', callback_data: "admin:user:{$userId}"),
        );

        $bot->editMessageText(
            text: implode("\n", $lines),
            reply_markup: $keyboard,
        );
    }

    private function showUserDownloads(Nutgram $bot, int $userId, int $page): void
    {
        $total = $this->downloadRepository->countByUser($userId);
        $downloads = $this->downloadRepository->findByUserPaginated($userId, self::PER_PAGE, $page * self::PER_PAGE);

        $keyboard = InlineKeyboardMarkup::make();

        if ($total === 0) {
            $bot->editMessageText(
                text: "Скачивания пользователя\n\nНет данных",
                reply_markup: $keyboard->addRow(
                    InlineKeyboardButton::make(text: '↩ К пользователю', callback_data: "admin:user:{$userId}"),
                ),
            );
            return;
        }

        $lines = ["Скачивания (всего: {$total})\n"];

        /** @var Download $download */
        foreach ($downloads as $download) {
            $url = mb_substr($download->url, 0, 30);
            $status = $download->status->value;
            $date = $download->createdAt->format('m-d H:i');
            $lines[] = "{$download->platform} | {$url} | {$status} | {$date}";
        }

        // Pagination row
        $navRow = [];
        if ($page > 0) {
            $navRow[] = InlineKeyboardButton::make(text: '← Назад', callback_data: "admin:user_dls:{$userId}:" . ($page - 1));
        }
        $totalPages = (int) ceil($total / self::PER_PAGE);
        if ($page < $totalPages - 1) {
            $navRow[] = InlineKeyboardButton::make(text: 'Вперёд →', callback_data: "admin:user_dls:{$userId}:" . ($page + 1));
        }
        if ($navRow !== []) {
            $keyboard->addRow(...$navRow);
        }
        $keyboard->addRow(
            InlineKeyboardButton::make(text: '↩ К пользователю', callback_data: "admin:user:{$userId}"),
        );

        $bot->editMessageText(
            text: implode("\n", $lines),
            reply_markup: $keyboard,
        );
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add app/src/Endpoint/Telegram/Handler/AdminCallbackHandler.php
git commit -m "feat(admin): add AdminCallbackHandler with all screens"
```

---

### Task 8: Register admin routes

**Files:**
- Modify: `app/src/Endpoint/Telegram/routes.php`

- [ ] **Step 1: Add admin route group**

Add these imports at the top of `routes.php`:

```php
use App\Endpoint\Telegram\Handler\AdminCallbackHandler;
use App\Endpoint\Telegram\Handler\AdminCommandHandler;
use App\Endpoint\Telegram\Middleware\AdminMiddleware;
```

Add before the `$bot->onMessage(FallbackHandler::class);` line:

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

- [ ] **Step 2: Run code quality checks**

Run: `composer psalm` and `composer cs:fix`
Fix any issues found.

- [ ] **Step 3: Commit**

```bash
git add app/src/Endpoint/Telegram/routes.php
git commit -m "feat(admin): register admin routes with middleware group"
```

---

## Chunk 4: Final verification

### Task 9: Run all checks and manual test

- [ ] **Step 1: Run the full test suite**

Run: `composer test`
Expected: All tests pass.

- [ ] **Step 2: Run static analysis**

Run: `composer psalm`
Expected: No errors.

- [ ] **Step 3: Run code style fixer**

Run: `composer cs:fix`
Expected: No or only formatting changes.

- [ ] **Step 4: Add `ADMIN_IDS` to local `.env`**

Add your own Telegram user ID to `.env`:

```
ADMIN_IDS=<your_telegram_id>
```

- [ ] **Step 5: Manual test**

Start the bot with `./rr serve` and test:
1. Send `/admin` — should show admin menu
2. Click "Пользователи" — should show paginated user list
3. Click a user — should show user detail card with counts
4. Click "Сообщения" — should show paginated messages
5. Click "Скачивания" — should show paginated downloads
6. Test pagination arrows
7. Test back navigation
8. Test from a non-admin account — `/admin` should be silently ignored
