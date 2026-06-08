---
date: 2026-06-08 20:35
source: text
status: done
---

# Фикс: ложная ошибка после отправки Instagram-видео

## Контекст
Пользователь сообщил, что при загрузке с Instagram бот пишет ошибку, но всё равно отдаёт видео. `docs/rules.md` и `docs/arch.md` в репозитории отсутствуют, поэтому фикс сделан по фактической структуре кода.

## Что изменено
| # | Файл | Что изменено | Зачем |
|---|------|--------------|-------|
| 1 | `app/src/UseCase/DownloadVideoUseCase.php` | Добавлен флаг начала доставки в Telegram; сообщение `download_failed` отправляется только если `sendVideo` ещё не пытались выполнить. | Не показывать пользователю ложную ошибку, когда видео уже могло быть успешно принято Telegram и доставлено. |
| 2 | `tests/Unit/DownloadVideoUseCaseTest.php` | Добавлен unit-тест правила показа fail-уведомления. | Зафиксировать, что после попытки доставки видео ошибка пользователю не отправляется. |

## Тесты и проверки
| Команда | Результат | Заметки |
|---------|-----------|---------|
| `vendor/bin/phpunit tests/Unit/DownloadVideoUseCaseTest.php` | ✓ | 9 тестов, 21 assertion. PHPUnit предупреждает о невалидных для текущей версии настройках `phpunit.xml`. |
| `composer test` | ✓ | 17 тестов, 40 assertions. Есть существующие deprecation warnings из `vendor/spiral-packages/yii-error-handler-bridge`. |
| `vendor/bin/php-cs-fixer fix --dry-run --diff --verbose` | ✓ | 0 файлов к исправлению. |
| `composer psalm` | ✗ | Падает на существующих ошибках вне фикса: `SpiralContainerAdapter`, сущности и `DownloadAudioUseCase`. |

## Открытые вопросы
Нет
