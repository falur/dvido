---
date: 2026-06-13 14:47
source: text
status: done
---

# Фикс: Instagram cookies и share-ссылки

## Контекст
Пользователь сообщил, что Instagram снова сломался. `docs/rules.md` и `docs/arch.md` в репозитории отсутствуют, поэтому фикс сделан по фактической структуре кода. Свежий официальный релиз `yt-dlp` на GitHub — `2026.06.09`, локально установлен `2026.01.29`; локальный smoke также показывает предупреждение, что версия старше 90 дней. В свежих Instagram-ошибках `yt-dlp` основной сбой часто выглядит как login/rate-limit и требует cookies.

## Что изменено
| # | Файл | Что изменено | Зачем |
|---|------|--------------|-------|
| 1 | `app/config/telegram.php` | Добавлена настройка `YT_DLP_COOKIES_PATH`; Instagram-паттерны расширены на `instagram.com/share/...`. | Дать серверу штатный способ передавать cookies в `yt-dlp` и принимать новые share-ссылки из Instagram. |
| 2 | `app/src/Application/Config/TelegramConfig.php` | Добавлен `getYtDlpCookiesPath()`. | Централизованно читать опциональный путь к cookies-файлу. |
| 3 | `app/src/UseCase/DownloadVideoUseCase.php` | Команда `yt-dlp` добавляет `--cookies <path>`, если путь задан. | Позволить скачивать Instagram, когда публичный доступ упирается в login/rate-limit. |
| 4 | `app/src/UseCase/DownloadAudioUseCase.php` | Та же поддержка `--cookies <path>` для аудио-загрузок через `yt-dlp`. | Сохранить одинаковое поведение всех yt-dlp-загрузок. |
| 5 | `.env.sample`, `.env.prod`, `ansible/templates/env.j2`, `README.md` | Задокументирован `YT_DLP_COOKIES_PATH`. | Чтобы настройку можно было задать при деплое без правок кода. |
| 6 | `tests/Unit/DownloadVideoUseCaseTest.php`, `tests/Unit/ResolveMediaPlatformUseCaseTest.php` | Добавлены тесты для cookies-флага и Instagram share-reel ссылок. | Зафиксировать новое поведение. |

## Тесты и проверки
| Команда | Результат | Заметки |
|---------|-----------|---------|
| `composer dump-autoload --ignore-platform-req=php` | ✓ | Нужно только локально: `vendor/autoload.php` был сгенерирован с PHP `>=8.5`, а локальный PHP — `8.4.17`. |
| `vendor/bin/phpunit tests/Unit/DownloadVideoUseCaseTest.php tests/Unit/ResolveMediaPlatformUseCaseTest.php` | ✓ | 10 тестов, 23 assertions. Есть существующее предупреждение о невалидных для текущего PHPUnit настройках `phpunit.xml`. |
| `vendor/bin/php-cs-fixer fix --dry-run --diff --verbose --allow-unsupported-php-version=yes` | ✓ | 0 файлов к исправлению. |
| `php -l ...` для изменённых PHP-файлов | ✓ | Синтаксис всех изменённых PHP-файлов корректен. |
| `composer test` | ✓ | 19 тестов, 46 assertions. Есть существующие deprecation warnings из `vendor/spiral-packages/yii-error-handler-bridge`. |
| `composer psalm` | ✗ | Падает на существующих ошибках вне фикса: `SpiralContainerAdapter`, сущности и старые замечания в `DownloadAudioUseCase`. |
| `yt-dlp --simulate --no-playlist --socket-timeout 15 --retries 1 'https://www.instagram.com/reel/DN5uoz-CS3g/'` | ✓ | Локальный публичный reel извлекается, но `yt-dlp` предупреждает, что версия `2026.01.29` старше 90 дней. |

## Открытые вопросы
Для продакшена нужно положить актуальный cookies-файл на сервер и задать `YT_DLP_COOKIES_PATH`. Также стоит обновить `yt-dlp` на сервере до актуального релиза.
