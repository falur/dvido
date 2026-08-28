---
date: 2026-08-28 20:30
source: text
status: done
---

# Фикс: YouTube JavaScript runtime для yt-dlp

## Контекст
Получен баг-репорт: «Перестал скачивать видео из youtube». `docs/rules.md` и `docs/arch.md` в проекте отсутствуют.

На production-сервере найден `yt-dlp 2026.07.04` без Deno/Node. В логах YouTube-загрузок подтверждены `No supported JavaScript runtime`, HTTP 429 и `Sign in to confirm you’re not a bot`. Актуальная документация yt-dlp требует внешний JavaScript runtime для полной поддержки YouTube и рекомендует Deno. После установки Deno ограничение серверного IP потребовало также автоматический PO Token provider и YouTube-клиент `mweb`.

Исправление применено на production 2026-08-28. Повторный Ansible-запуск идемпотентен (`changed=0`).

## Что изменено
| # | Файл | Что изменено | Зачем |
|---|------|---------------|-------|
| 1 | `ansible/group_vars/all.yml` | Зафиксированы Deno 2.9.6 и BgUtils provider 1.3.2 | Воспроизводимая установка поддерживаемых компонентов |
| 2 | `ansible/roles/ytdlp/tasks/main.yml` | Устанавливаются Linux standalone `yt-dlp`, Deno, BgUtils plugin/server; включены Deno runtime и `youtube:player_client=mweb` | Решать JavaScript challenges и автоматически получать PO Token |
| 3 | `ansible/playbooks/deploy.yml` | Деплой использует единую роль `ytdlp` | Runtime устанавливается не только при первичной настройке, но и при обычном деплое |
| 4 | `ansible/roles/ytdlp/handlers/main.yml`, `ansible/roles/ytdlp/templates/bgutil-pot-provider.service.j2` | Добавлен управляемый systemd-сервис provider | Быстрая и устойчивая генерация токенов при параллельных загрузках |
| 5 | `README.md` | Deno и BgUtils provider добавлены в системные требования | Зафиксировать новые зависимости |

## Тесты и проверки
| Команда | Результат | Заметки |
|---------|-----------|---------|
| `git diff --check` | ✓ | Ошибок whitespace нет |
| `ansible-playbook --syntax-check playbooks/server.yml` | ✓ | Синтаксис первичной настройки корректен |
| `ansible-playbook --syntax-check playbooks/deploy.yml` | ✓ | Синтаксис деплоя корректен |
| `composer test` | ✓ | 20 тестов, 50 assertions; есть предупреждения старой PHPUnit-схемы и vendor deprecation |
| `make deploy` | ✓ | Production-релиз выпущен, RoadRunner активен |
| `ansible-playbook playbooks/deploy.yml --tags ytdlp` | ✓ | `yt-dlp 2026.08.19`, Deno 2.9.6, BgUtils 1.3.2; повторный запус `changed=0` |
| Production YouTube smoke (`--test`) | ✓ | Проблемная Shorts-ссылка получила PO Token, скачала video+audio и собрала MP4; временный файл удалён |
| `curl http://127.0.0.1:8080/ping` | ✓ | `pong` |
| `composer psalm` | ✗ | 10 ранее существовавших PHP-ошибок в `SpiralContainerAdapter`, entities и `DownloadAudioUseCase`; изменённых Ansible/Markdown-файлов они не касаются |
| `ansible-lint playbooks/server.yml playbooks/deploy.yml` | ✗ | `ansible-lint` не установлен в локальном окружении |

## Открытые вопросы
Нет
