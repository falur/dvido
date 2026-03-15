<?php

declare(strict_types=1);

namespace App\Endpoint\Telegram\Handler;

use App\Application\Config\TelegramConfig;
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
        private TelegramConfig $config,
        private TelegramUserRepository $userRepository,
        private MessageRepository $messageRepository,
        private DownloadRepository $downloadRepository,
    ) {}

    public function __invoke(Nutgram $bot): void
    {
        if (!\in_array($bot->user()?->id, $this->config->getAdminIds(), true)) {
            $bot->answerCallbackQuery();
            return;
        }

        $data = $bot->callbackQuery()?->data;

        if ($data === null) {
            return;
        }

        $parts = \explode(':', $data);

        // Remove 'admin' prefix
        \array_shift($parts);

        match ($parts[0] ?? null) {
            'menu' => $this->showMenu($bot),
            'users' => $this->showUsers($bot, \max(0, (int) ($parts[1] ?? 0))),
            'user' => $this->showUser($bot, (int) ($parts[1] ?? 0)),
            'user_msgs' => $this->showUserMessages($bot, (int) ($parts[1] ?? 0), \max(0, (int) ($parts[2] ?? 0))),
            'user_dls' => $this->showUserDownloads($bot, (int) ($parts[1] ?? 0), \max(0, (int) ($parts[2] ?? 0))),
            default => null,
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

        foreach ($users as $user) {
            $name = \trim($user->firstName . ' ' . ($user->lastName ?? ''));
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
        $totalPages = (int) \ceil($total / self::PER_PAGE);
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
        $user = $this->userRepository->findByPK($userId);

        if ($user === null) {
            return;
        }

        $messageCount = $this->messageRepository->countByUser($userId);
        $downloadCount = $this->downloadRepository->countByUser($userId);

        $name = \trim($user->firstName . ' ' . ($user->lastName ?? ''));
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

        foreach ($messages as $message) {
            $arrow = $message->direction->value === 'incoming' ? '→' : '←';
            $type = $message->type->value;
            $textPreview = $message->text !== null ? \mb_substr($message->text, 0, 50) : '—';
            $date = $message->createdAt->format('m-d H:i');
            $lines[] = "{$arrow} {$type} | {$textPreview} | {$date}";
        }

        // Pagination row
        $navRow = [];
        if ($page > 0) {
            $navRow[] = InlineKeyboardButton::make(text: '← Назад', callback_data: "admin:user_msgs:{$userId}:" . ($page - 1));
        }
        $totalPages = (int) \ceil($total / self::PER_PAGE);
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
            text: \implode("\n", $lines),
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

        foreach ($downloads as $download) {
            $url = \mb_substr($download->url, 0, 30);
            $status = $download->status->value;
            $date = $download->createdAt->format('m-d H:i');
            $lines[] = "{$download->platform} | {$url} | {$status} | {$date}";
        }

        // Pagination row
        $navRow = [];
        if ($page > 0) {
            $navRow[] = InlineKeyboardButton::make(text: '← Назад', callback_data: "admin:user_dls:{$userId}:" . ($page - 1));
        }
        $totalPages = (int) \ceil($total / self::PER_PAGE);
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
            text: \implode("\n", $lines),
            reply_markup: $keyboard,
        );
    }
}
