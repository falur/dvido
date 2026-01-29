<?php

declare(strict_types=1);

namespace App\Endpoint\Telegram\Handler;

use App\Application\Config\Platform;
use App\Application\Config\TelegramConfig;
use App\Enum\MessageDirection;
use App\Enum\MessageType;
use App\UseCase\CreateMessageUseCase;
use App\UseCase\Dto\CreateMessageDto;
use App\UseCase\RegisterTelegramUserUseCase;
use SergiX44\Nutgram\Nutgram;
use Spiral\Translator\TranslatorInterface;

final readonly class StartCommandHandler
{
    public function __construct(
        private RegisterTelegramUserUseCase $registerUser,
        private CreateMessageUseCase $createMessage,
        private TranslatorInterface $translator,
        private TelegramConfig $telegramConfig,
    ) {}

    public function __invoke(Nutgram $bot): void
    {
        $user = $bot->user();
        $message = $bot->message();

        if ($user === null || $message === null) {
            throw new \RuntimeException('user or message not allowed');
        }

        $telegramUser = $this->registerUser->execute($user);

        $this->createMessage->execute(new CreateMessageDto(
            telegramUser: $telegramUser,
            direction: MessageDirection::Incoming,
            type: MessageType::Command,
            telegramMessageId: $message->message_id,
            text: $message->text,
        ));

        $platformsList = \implode("\n", \array_map(
            static fn(Platform $platform): string => "- {$platform->label}",
            $this->telegramConfig->getPlatforms(),
        ));

        $text = $this->translator->trans('greeting', ['platforms' => $platformsList]);

        $sentMessage = $bot->sendMessage(text: $text);

        $this->createMessage->execute(new CreateMessageDto(
            telegramUser: $telegramUser,
            direction: MessageDirection::Outgoing,
            type: MessageType::Text,
            telegramMessageId: $sentMessage?->message_id,
            text: $text,
        ));
    }
}
