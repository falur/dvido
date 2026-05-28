# Telegram Video Downloader Bot — План реализации

## Стек
- **PHP + Spiral Framework 3.15** (уже развёрнут)
- **RoadRunner** — HTTP-сервер + очередь задач (jobs)
- **PostgreSQL** — хранение пользователей, загрузок, истории сообщений
- **yt-dlp** — CLI-утилита для скачивания видео
- **Nutgram** (`sergix44/nutgram`) — PHP-фреймворк для Telegram-ботов

---

## Архитектура

```
[Telegram Webhook POST]
        │
        ▼
  [TelegramController] — извлекает body из PSR-7, вызывает $bot->processUpdate()
        │
        ▼
  [Nutgram Router] — routes.php определяет обработчики
        │
        ├── /start → StartCommandHandler
        ├── URL в тексте → UrlMessageHandler → ResolveVideoPlatformUseCase → очередь
        └── остальное → FallbackHandler
                          │
                          ▼
                  [DownloadVideoJob] (RoadRunner Queue)
                          │
                          ▼
                  [DownloadVideoUseCase] — yt-dlp + $bot->sendVideo()
                          │
                          ▼
                  [Cleanup] — удаляет файл с диска
```

Бот работает через **webhook** — Telegram отправляет POST-запрос на наш endpoint.
Никакого long polling — RoadRunner уже слушает HTTP.

---

## Этапы реализации

### 1. Установка зависимостей

- `composer require sergix44/nutgram`
- `yt-dlp` — системная зависимость на сервере
- PostgreSQL — настройка подключения

### 2. Конфигурация

**Файлы:**
- `.env` — добавить:
  - `TELEGRAM_BOT_TOKEN`
  - `TELEGRAM_WEBHOOK_SECRET` (для верификации webhook)
  - `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
  - `YT_DLP_PATH=/usr/local/bin/yt-dlp`
  - `DOWNLOAD_DIR=runtime/downloads`
- `app/config/database.php` — переключить default на `pgsql`
- `app/config/queue.php` — оставить `in-memory` (RoadRunner), позже Redis
- `.rr.yaml` — настроить `jobs.consume` с `memory` pipeline

### 3. База данных (Cycle ORM)

**Сущности:**

#### TelegramUser
- `id` (int, PK, auto)
- `telegram_id` (bigint, unique)
- `username` (string, nullable)
- `first_name` (string)
- `last_name` (string, nullable)
- `language_code` (string, nullable)
- `created_at` (datetime)
- `updated_at` (datetime)

#### Download
- `id` (int, PK, auto)
- `telegram_user_id` (FK → TelegramUser)
- `url` (string)
- `platform` (string — youtube, tiktok, instagram, etc.)
- `status` (enum):
  - `pending` — в очереди
  - `downloading` — скачивается
  - `downloaded` — скачано, готово к отправке
  - `sending` — отправляется в Telegram
  - `sent` — успешно отправлено пользователю
  - `failed` — ошибка
- `error_message` (text, nullable)
- `file_size` (bigint, nullable)
- `created_at` (datetime)
- `completed_at` (datetime, nullable)

#### Message (история переписок)
- `id` (int, PK, auto)
- `telegram_user_id` (FK → TelegramUser)
- `direction` (enum: `incoming`, `outgoing`)
- `telegram_message_id` (bigint, nullable)
- `text` (text, nullable)
- `type` (string — text, video, document, command)
- `download_id` (FK → Download, nullable) — связь с загрузкой если это ответ с видео
- `created_at` (datetime)

### 4. TelegramBootloader

**Файл:** `app/src/Application/Bootloader/TelegramBootloader.php`

- Регистрирует `Nutgram` как singleton в контейнере Spiral
- Передаёт `TELEGRAM_BOT_TOKEN` и PSR-11 контейнер Spiral в `Configuration`
- В `boot()` загружает файл роутов `app/src/Endpoint/Telegram/routes.php`
- Регистрируется в `Kernel.php` → `defineAppBootloaders()`

```php
private function createBot(EnvironmentInterface $env, ContainerInterface $container): Nutgram
{
    return new Nutgram(
        $env->get('TELEGRAM_BOT_TOKEN'),
        new Configuration(container: $container),
    );
}

public function boot(Nutgram $bot, DirectoriesInterface $dirs): void
{
    $registerRoutes = require $dirs->get('app') . 'src/Endpoint/Telegram/routes.php';
    $registerRoutes($bot);
}
```

### 5. Telegram Router (роутинг бота)

**Файл:** `app/src/Endpoint/Telegram/routes.php`

```php
return function (Nutgram $bot): void {
    // Команда /start
    $bot->onCommand('start', StartCommandHandler::class);

    // Сообщение с URL — скачивание видео
    $bot->onText('(https?://\S+)', UrlMessageHandler::class);

    // Остальные сообщения — подсказка
    $bot->onMessage(FallbackHandler::class);
};
```

Хендлеры — invokable классы, резолвятся через DI-контейнер Spiral.

### 6. Telegram Handlers

**Файлы:**

#### `app/src/Endpoint/Telegram/Handler/StartCommandHandler.php`
- Регистрирует пользователя через `RegisterTelegramUserUseCase`
- Отправляет приветственное сообщение через `$bot->sendMessage()`

#### `app/src/Endpoint/Telegram/Handler/UrlMessageHandler.php`
- Регистрирует пользователя
- Определяет платформу через `ResolveVideoPlatformUseCase`
- Если URL не поддерживается — отправляет сообщение об ошибке
- Создаёт запись `Download` (status=pending)
- Ставит задачу `download-video` в очередь
- Отвечает "Видео добавлено в очередь"

#### `app/src/Endpoint/Telegram/Handler/FallbackHandler.php`
- Отвечает подсказкой: "Отправьте ссылку на видео"

### 7. Telegram Webhook (HTTP Controller)

**Endpoint:** `POST /api/telegram/webhook`

**Файл:** `app/src/Endpoint/Web/TelegramController.php`

```php
#[Route(route: '/api/telegram/webhook', methods: ['POST'])]
public function webhook(ServerRequestInterface $request, Nutgram $bot): ResponseInterface
{
    $update = Update::fromJson((string) $request->getBody());
    $bot->processUpdate($update);
    return $this->response->create(200);
}
```

**Важно:** RoadRunner не заполняет `php://input`, поэтому нельзя использовать `$bot->run()`. Нужно извлечь body из PSR-7 `ServerRequestInterface` и использовать `$bot->processUpdate()`.

### 8. UseCase'ы

**Файлы:**
- `app/src/UseCase/ResolveVideoPlatformUseCase.php` — определение платформы по URL
- `app/src/UseCase/DownloadVideoUseCase.php` — основной: скачать видео через yt-dlp, обновить статусы, отправить через Nutgram
- `app/src/UseCase/RegisterTelegramUserUseCase.php` — создать/обновить TelegramUser из `$bot->user()`

Логика `ResolveVideoPlatformUseCase`:
- По URL определяет платформу через regex:
  - `youtube.com`, `youtu.be` → `youtube`
  - `tiktok.com` → `tiktok`
  - `instagram.com/stories/` → `instagram`
  - `instagram.com/reel/`, `instagram.com/p/` → `instagram`
  - `vk.com/video` → `vk`
- Возвращает название платформы (string) или `null` если URL не поддерживается

Логика `DownloadVideoUseCase`:
1. Обновить статус Download → `downloading`
2. Запустить `yt-dlp` через `symfony/process` (`--max-filesize 50M`)
3. Обновить статус → `downloaded`
4. Обновить статус → `sending`
5. Отправить видео через `$bot->sendVideo(chat_id: ..., video: InputFile::make(...))`
6. Сохранить исходящее сообщение в `Message`
7. Обновить статус → `sent`
8. Удалить файл с диска
9. При ошибке → статус `failed`, отправить сообщение об ошибке через `$bot->sendMessage()`

### 10. Job (очередь)

**Файл:** `app/src/Endpoint/Job/DownloadVideoJob.php`

RoadRunner job handler:
- Получает `download_id` из payload
- Загружает `Download` из БД
- Вызывает `DownloadVideoUseCase`

Регистрация в `app/config/queue.php`:
```php
'handlers' => [
    'download-video' => \App\Endpoint\Job\DownloadVideoJob::class,
],
```

### 11. Консольная команда для webhook

**Файл:** `app/src/Endpoint/Console/SetWebhookCommand.php`

Команда `php app.php telegram:set-webhook`:
```php
$bot->setWebhook(url: $webhookUrl, secret_token: $secret);
```

### 12. GitHub Actions деплой

**Файл:** `.github/workflows/deploy.yml`
- Триггер: merge PR в `main`
- Steps: SSH → git pull → composer install --no-dev → php app.php migrate → restart RoadRunner
- Настроить webhook после первого деплоя

---

## Структура директорий

```
app/src/
├── Application/
│   └── Bootloader/
│       ├── TelegramBootloader.php        # Nutgram singleton + загрузка роутов
│       └── ... (существующие)
├── Endpoint/
│   ├── Telegram/
│   │   ├── routes.php                    # Роутинг бота (onCommand, onText, onMessage)
│   │   └── Handler/
│   │       ├── StartCommandHandler.php
│   │       ├── UrlMessageHandler.php
│   │       └── FallbackHandler.php
│   ├── Web/
│   │   └── TelegramController.php        # POST /api/telegram/webhook
│   ├── Job/
│   │   └── DownloadVideoJob.php          # RoadRunner queue job
│   └── Console/
│       └── SetWebhookCommand.php         # php app.php telegram:set-webhook
├── Entity/
│   ├── TelegramUser.php
│   ├── Download.php
│   └── Message.php
├── Enum/
│   ├── DownloadStatus.php
│   ├── MessageDirection.php
│   └── MessageType.php
├── Repository/
│   ├── TelegramUserRepository.php
│   ├── DownloadRepository.php
│   └── MessageRepository.php
└── UseCase/
    ├── ResolveVideoPlatformUseCase.php     # Определение платформы по URL
    ├── DownloadVideoUseCase.php           # Скачивание + отправка видео через Nutgram
    └── RegisterTelegramUserUseCase.php
```

---

## Порядок реализации

1. `composer require sergix44/nutgram`
2. Настроить PostgreSQL (`.env`, `database.php`)
3. Создать Enum'ы (DownloadStatus, MessageDirection, MessageType)
4. Создать Entity + Repository (Cycle ORM)
5. Запустить миграции
6. Реализовать `TelegramBootloader` (Nutgram singleton + роуты)
7. Реализовать `routes.php` (роутинг бота)
8. Реализовать `StartCommandHandler`, `UrlMessageHandler`, `FallbackHandler`
9. Реализовать `TelegramController` (webhook endpoint с processUpdate)
10. Реализовать `RegisterTelegramUserUseCase`
11. Реализовать `ResolveVideoPlatformUseCase`
12. Реализовать `DownloadVideoUseCase` + `DownloadVideoJob`
13. Реализовать `SetWebhookCommand`
14. Зарегистрировать `TelegramBootloader` в `Kernel.php`
15. Настроить webhook через консольную команду
16. GitHub Actions деплой

---

## Важные детали интеграции

1. **Nutgram + Spiral DI**: PSR-11 контейнер Spiral передаётся в `Configuration::container` — хендлеры резолвятся с полным DI
2. **RoadRunner + webhook**: Использовать `$bot->processUpdate(Update::fromJson($body))` — НЕ `$bot->run()` (который читает `php://input`)
3. **Singleton lifecycle**: Nutgram сохраняется между запросами RoadRunner — роуты остаются загруженными, per-request state сбрасывается через `processUpdate()`
4. **Размер файлов**: Лимит Telegram sendVideo — 50 MB, использовать `--max-filesize 50M` в yt-dlp

---

## Ограничения Telegram API

- Максимальный размер файла для `sendVideo`: **50 MB**
- Для файлов > 50 MB: отправлять как `sendDocument` или сообщение с ошибкой
- `yt-dlp`: использовать `--max-filesize 50M` для ограничения

---

## Верификация

1. `php app.php migrate` — таблицы созданы
2. `php app.php telegram:set-webhook` — webhook зарегистрирован
3. Отправить `/start` боту — ответ с приветствием, TelegramUser создан в БД
4. Отправить YouTube-ссылку — ответ "Видео добавлено в очередь", видео приходит в чат
5. Проверить записи в `downloads` (статус `sent`) и `messages` (входящие + исходящие)
