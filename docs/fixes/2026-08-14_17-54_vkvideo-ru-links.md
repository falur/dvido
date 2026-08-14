---
date: 2026-08-14 17:54
source: text
status: done
---

# Фикс: поддержка ссылок vkvideo.ru

## Контекст

Бот отвечал «Эта ссылка не поддерживается» на URL `https://vkvideo.ru/video-12108639_456239474`, потому что конфигурация распознавала видео VK только на домене `vk.com`. Файлы `docs/rules.md` и `docs/arch.md` в проекте отсутствуют.

## Что изменено

| # | Файл | Что изменено | Зачем |
|---|------|--------------|-------|
| 1 | `app/config/telegram.php` | В шаблон платформы VK Video добавлен домен `vkvideo.ru` | Передавать ссылки нового домена VK в стандартный процесс скачивания через `yt-dlp` |
| 2 | `tests/Unit/ResolveMediaPlatformUseCaseTest.php` | Добавлен регрессионный тест с URL из баг-репорта | Зафиксировать распознавание ссылки как платформы `vk` |
| 3 | `README.md` | В список примеров VK Video добавлен `vkvideo.ru/video...` | Синхронизировать документацию с поддерживаемыми URL |

## Тесты и проверки

| Команда | Результат | Заметки |
|---------|-----------|---------|
| `vendor/bin/phpunit tests/Unit/ResolveMediaPlatformUseCaseTest.php --filter VkVideoRu` | ✓ | 1 тест, 4 утверждения |
| `composer test` | ✓ | 20 тестов, 50 утверждений; PHPUnit выводит существующие предупреждения о схеме конфигурации и deprecated-сигнатуре зависимости |
| `vendor/bin/php-cs-fixer fix --dry-run --diff --verbose --allow-unsupported-php-version=yes` | ✓ | 0 файлов требуют форматирования |
| `composer psalm` | ✗ | 10 ранее существовавших ошибок в `SpiralContainerAdapter`, сущностях и `DownloadAudioUseCase`; изменённые файлы в ошибках не фигурируют |
| `yt-dlp --simulate --no-warnings --print extractor 'https://vkvideo.ru/video-12108639_456239474'` | ✓ | `yt-dlp 2026.06.09` выбрал экстрактор `vk` |
| `git diff --check` | ✓ | Ошибок пробельного оформления нет |

## Открытые вопросы

Нет.
