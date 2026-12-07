# TG Video Downloader Bot

Telegram-бот для скачивания видео и аудио с YouTube, TikTok, Instagram Reels/Posts/Stories, VK, Rutube и других платформ через yt-dlp.

## Возможности

- Скачивание видео (до 480p, лимит 50 МБ)
- Скачивание аудио в MP3 с метаданными (название, исполнитель)
- Автоопределение типа контента по URL (видео/аудио)
- Инлайн-кнопки для выбора формата при неоднозначных ссылках
- Поддержка русского и английского языков

### Поддерживаемые платформы

| Платформа | Тип | Пример |
|-----------|-----|--------|
| YouTube Music | Аудио | `music.youtube.com/watch?v=...` |
| VK Музыка | Аудио | `vk.com/audio...`, `vk.com/music...` |
| YouTube | Видео/Аудио | `youtube.com/watch?v=...`, `youtu.be/...` |
| VK Video | Видео/Аудио | `vk.com/video...`, `vkvideo.ru/video...` |
| TikTok | Видео | `tiktok.com/@user/video/...` |
| Instagram Stories | Видео | `instagram.com/stories/...` |
| Instagram Reels / Posts | Видео | `instagram.com/reel/...`, `instagram.com/p/...` |
| Rutube | Видео | `rutube.ru/video/...` |

## Стек

- **PHP 8.5+**, Spiral Framework 3.15
- **RoadRunner** — HTTP-сервер + очереди
- **PostgreSQL** — база данных
- **Cycle ORM** — ORM
- **Nutgram** — Telegram Bot API
- **yt-dlp** — загрузка медиа

## Быстрый старт

### Требования

- PHP 8.5+ с расширениями: pgsql, redis, curl, mbstring, sockets
- PostgreSQL
- [yt-dlp](https://github.com/yt-dlp/yt-dlp) + ffmpeg + Deno 2.3+ и BgUtils PO Token provider (YouTube challenges)
- Composer

### Установка

```bash
git clone <repo-url> && cd tg-video-downloader-bot

cp .env.sample .env
# Заполните .env: TELEGRAM_BOT_TOKEN, DB_*, YT_DLP_PATH

composer install

php app.php migrate

# Скачать RoadRunner
vendor/bin/rr get-binary
```

### Запуск

```bash
make serve          # Запуск сервера
make webhook URL=https://your-domain.com/api/telegram/webhook  # Регистрация вебхука
```

## Команды

```bash
make help           # Список всех команд

# Разработка
make serve          # Запуск RoadRunner
make queue          # Мониторинг очереди

# Качество кода
make test           # PHPUnit тесты
make psalm          # Статический анализ
make cs             # PHP-CS-Fixer
make check          # Всё вместе (cs + psalm + tests)

# База данных
make migrate        # Миграции
make migrate-rollback

# Деплой
make deploy         # Деплой на продакшен
make deploy-server  # Первоначальная настройка сервера
make deploy-check   # Dry-run
```

## Деплой

Деплой выполняется через Ansible (Capistrano-style с симлинками):

```bash
make deploy         # или: cd ansible && ansible-playbook playbooks/deploy.yml --ask-vault-pass
```

Подробнее: [ansible/README.md](ansible/README.md)

## Архитектура

```
Telegram webhook POST --> TelegramController --> Nutgram router --> UrlMessageHandler
                                                                        |
                                              +-------------------------+-------------------------+
                                              |                         |                         |
                                         video (queue)            audio (queue)          ambiguous (кнопки)
                                              |                         |                         |
                                    DownloadVideoUseCase     DownloadAudioUseCase    MediaTypeCallbackHandler
                                    (yt-dlp -> sendVideo)    (yt-dlp -x -> sendAudio)    -> выбор -> queue
```

### Структура каталогов

```
app/
├── config/                  # Конфигурация (telegram.php, database.php, ...)
├── database/migrations/     # Миграции Cycle ORM
├── locale/{en,ru}/          # Локализация
└── src/
    ├── Application/Config/  # Конфиги (TelegramConfig, Platform)
    ├── Endpoint/
    │   ├── Job/             # Очередь (DownloadVideoJob, DownloadAudioJob)
    │   ├── Telegram/        # Хэндлеры и роуты бота
    │   └── Web/             # HTTP-контроллеры (вебхук)
    ├── Entity/              # Cycle ORM сущности
    ├── Enum/                # Перечисления (MediaType, DownloadStatus, ...)
    ├── Service/             # Сервисы (DownloadService)
    └── UseCase/             # Бизнес-логика (Clean Architecture)
```

## Переменные окружения

| Переменная | Описание | По умолчанию |
|------------|----------|--------------|
| `TELEGRAM_BOT_TOKEN` | Токен бота от @BotFather | — |
| `TELEGRAM_API_URL` | URL локального Telegram Bot API сервера (опционально) | — |
| `TELEGRAM_WEBHOOK_SECRET` | Секрет для валидации вебхука (`X-Telegram-Bot-Api-Secret-Token`) | — |
| `ADMIN_IDS` | Telegram ID администраторов через запятую | — |
| `YT_DLP_PATH` | Путь к yt-dlp | `/usr/local/bin/yt-dlp` |
| `YT_DLP_COOKIES_PATH` | Путь к cookies-файлу для yt-dlp | — |
| `DOWNLOAD_DIR` | Директория для временных файлов | `runtime/downloads` |
| `DB_DATABASE` | Имя базы данных | `tg_video_bot` |
| `DB_HOST` | Хост PostgreSQL | `127.0.0.1` |
| `DB_PORT` | Порт PostgreSQL | `5432` |
| `DB_USERNAME` | Пользователь БД | `postgres` |
| `DB_PASSWORD` | Пароль БД | — |
| `LOCALE` | Язык по умолчанию | `en` |
