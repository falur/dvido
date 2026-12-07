# Ansible Playbook для TG Video Downloader Bot

Ansible playbook для настройки Ubuntu 24.04 сервера под Spiral Framework + RoadRunner приложение.

## Требования

- Ansible 2.14+
- Ubuntu 22.04+ на целевом сервере
- SSH доступ к серверу с правами root или sudo

## Установка Ansible

```bash
# macOS
brew install ansible

# Ubuntu/Debian
sudo apt update && sudo apt install ansible

# pip
pip3 install ansible
```

## Структура проекта

```
ansible/
├── ansible.cfg           # Конфигурация Ansible
├── inventory/
│   ├── production.example # Шаблон inventory
│   └── production         # Inventory с хостами (в .gitignore)
├── group_vars/
│   ├── all.yml          # Общие переменные
│   └── vault.yml        # Секреты (зашифровано)
├── roles/
│   ├── common/          # htop, mc, firewall, директории
│   ├── php/             # PHP 8.5 + расширения
│   ├── postgresql/      # PostgreSQL 18
│   ├── redis/           # Redis
│   ├── ytdlp/           # yt-dlp
│   ├── angie/           # Angie reverse proxy + ACME SSL
│   ├── app-structure/   # Директории приложения
│   └── logrotate/       # Ротация логов
└── playbooks/
    └── server.yml         # Главный playbook
```

## Быстрый старт

### 1. Настройка inventory

Скопируйте шаблон и укажите IP вашего сервера:

```bash
cp inventory/production.example inventory/production
```

```ini
[webservers]
server1 ansible_host=YOUR_SERVER_IP ansible_user=root
```

### 2. Настройка переменных

Отредактируйте `group_vars/all.yml`:

```yaml
domain: "your-domain.com"
certbot_email: "admin@your-domain.com"
```

### 3. Создание секретов

```bash
# Скопировать пример
cp group_vars/vault.yml.example group_vars/vault.yml

# Зашифровать файл с секретами
ansible-vault encrypt group_vars/vault.yml

# Или создать новый зашифрованный файл
ansible-vault create group_vars/vault.yml
```

Содержимое `vault.yml`:

```yaml
vault_db_password: "your_secure_database_password"
vault_telegram_bot_token: "your_telegram_bot_token"
vault_telegram_webhook_secret: "your_random_webhook_secret"
vault_encrypter_key: "your_encrypter_key"
vault_admin_ids: "123456789"
vault_telegram_api_id: "your_api_id"
vault_telegram_api_hash: "your_api_hash"
```

### 4. Запуск playbook

```bash
# Полная настройка сервера
ansible-playbook playbooks/server.yml --ask-vault-pass

# Проверка без применения изменений (dry-run)
ansible-playbook playbooks/server.yml --ask-vault-pass --check

# Только определенные роли
ansible-playbook playbooks/server.yml --ask-vault-pass --tags "php,angie"
```

## Теги

Доступные теги для выборочного запуска:

- `common`, `base` - Базовые утилиты и firewall
- `php` - PHP и Composer
- `postgresql`, `database` - PostgreSQL
- `redis`, `cache` - Redis
- `ytdlp`, `tools` - yt-dlp
- `angie`, `webserver` - Angie (reverse proxy + ACME SSL)
- `app-structure`, `app` - Директории приложения
- `logrotate`, `logs` - Ротация логов

## Переменные

### Основные переменные (group_vars/all.yml)

| Переменная | Описание | По умолчанию |
|------------|----------|--------------|
| `domain` | Домен сервера | `your-domain.com` |
| `certbot_email` | Email для Let's Encrypt | `admin@your-domain.com` |
| `app_root` | Корневая директория приложения | `/home/www-data/app` |
| `php_version` | Версия PHP | `8.5` |
| `postgresql_version` | Версия PostgreSQL | `18` |

### Секреты (group_vars/vault.yml)

| Переменная | Описание |
|------------|----------|
| `vault_db_password` | Пароль для PostgreSQL |
| `vault_telegram_bot_token` | Токен Telegram бота |
| `vault_telegram_webhook_secret` | Секрет для проверки заголовка `X-Telegram-Bot-Api-Secret-Token` |
| `vault_encrypter_key` | Ключ шифрования Spiral |
| `vault_admin_ids` | Telegram ID администраторов (через запятую) |
| `vault_telegram_api_id` | API ID для локального Telegram Bot API сервера |
| `vault_telegram_api_hash` | API Hash для локального Telegram Bot API сервера |

## Верификация после установки

```bash
# Проверка статуса сервисов
systemctl status angie
systemctl status postgresql
systemctl status redis

# Проверка SSL
curl -I https://your-domain.com
```

## Управление секретами

```bash
# Редактирование vault.yml
ansible-vault edit group_vars/vault.yml

# Просмотр содержимого
ansible-vault view group_vars/vault.yml

# Смена пароля
ansible-vault rekey group_vars/vault.yml
```

## Устранение неполадок

### SSH ключи

Убедитесь, что SSH ключ добавлен:

```bash
ssh-copy-id root@YOUR_SERVER_IP
```

### Проверка подключения

```bash
ansible webservers -m ping
```

### Verbose режим

```bash
ansible-playbook playbooks/server.yml --ask-vault-pass -vvv
```


## Запуск:

1. Настроить inventory
cp ansible/inventory/production.example ansible/inventory/production
vim ansible/inventory/production

2. Настроить переменные
vim ansible/group_vars/all.yml

3. Создать секреты
cp ansible/group_vars/vault.yml.example ansible/group_vars/vault.yml
ansible-vault encrypt ansible/group_vars/vault.yml

4. Запустить playbook
cd ansible
ansible-playbook playbooks/server.yml --ask-vault-pass
