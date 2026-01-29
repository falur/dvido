<?php

declare(strict_types=1);

namespace App\Endpoint\Telegram\Handler;

use App\Enum\MessageDirection;
use App\Enum\MessageType;
use App\UseCase\CreateDownloadUseCase;
use App\UseCase\CreateMessageUseCase;
use App\UseCase\Dto\CreateDownloadDto;
use App\UseCase\Dto\CreateMessageDto;
use App\UseCase\RegisterTelegramUserUseCase;
use App\UseCase\ResolveVideoPlatformUseCase;
use App\Endpoint\Job\DownloadVideoJob;
use App\Endpoint\Job\DownloadVideoPayload;
use SergiX44\Nutgram\Nutgram;
use Spiral\Queue\QueueInterface;
use Spiral\Translator\TranslatorInterface;

final readonly class UrlMessageHandler
{
    public function __construct(
        private ResolveVideoPlatformUseCase $resolveVideoPlatform,
        private RegisterTelegramUserUseCase $registerUser,
        private CreateMessageUseCase $createMessage,
        private CreateDownloadUseCase $createDownload,
        private QueueInterface $queue,
        private TranslatorInterface $translator,
    ) {}

    public function __invoke(Nutgram $bot, string $url): void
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
            type: MessageType::Text,
            telegramMessageId: $message->message_id,
            text: $message->text,
        ));

        $platform = $this->resolveVideoPlatform->execute($url);

        if ($platform === null) {
            $bot->sendMessage(text: $this->translator->trans('url_not_supported'));
            return;
        }

        $download = $this->createDownload->execute(new CreateDownloadDto(
            telegramUser: $telegramUser,
            url: $url,
            platform: $platform,
        ));

        $this->queue->push(
            DownloadVideoJob::class,
            new DownloadVideoPayload($download->id)->toArray(),
        );

        $bot->sendMessage(text: $this->translator->trans('video_queued', ['platform' => $platform]));
    }
}
