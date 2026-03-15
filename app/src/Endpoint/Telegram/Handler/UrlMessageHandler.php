<?php

declare(strict_types=1);

namespace App\Endpoint\Telegram\Handler;

use App\Application\Config\Platform;
use App\Application\Config\TelegramConfig;
use App\Endpoint\Job\DownloadAudioJob;
use App\Endpoint\Job\DownloadAudioPayload;
use App\Endpoint\Job\DownloadVideoJob;
use App\Endpoint\Job\DownloadVideoPayload;
use App\Endpoint\Job\DownloadVkAudioJob;
use App\Endpoint\Job\DownloadVkAudioPayload;
use App\Enum\MediaType;
use App\Enum\MessageDirection;
use App\Enum\MessageType;
use App\Enum\DownloadStatus;
use App\Repository\DownloadRepository;
use App\Repository\TelegramUserRepository;
use App\Service\VkAudioService;
use App\UseCase\CreateDownloadUseCase;
use App\UseCase\CreateMessageUseCase;
use App\UseCase\Dto\CreateDownloadDto;
use App\UseCase\Dto\CreateMessageDto;
use App\UseCase\RegisterTelegramUserUseCase;
use App\UseCase\ResolveMediaPlatformUseCase;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;
use Spiral\Encrypter\EncrypterInterface;
use Spiral\Queue\QueueInterface;
use Spiral\Translator\TranslatorInterface;

final readonly class UrlMessageHandler
{
    public function __construct(
        private ResolveMediaPlatformUseCase $resolveMediaPlatform,
        private RegisterTelegramUserUseCase $registerUser,
        private CreateMessageUseCase $createMessage,
        private CreateDownloadUseCase $createDownload,
        private QueueInterface $queue,
        private TranslatorInterface $translator,
        private TelegramConfig $telegramConfig,
        private VkAudioService $vkAudioService,
        private EncrypterInterface $encrypter,
        private EntityManagerInterface $entityManager,
        private DownloadRepository $downloadRepository,
        private TelegramUserRepository $telegramUserRepository,
        private DatabaseInterface $database,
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

        // Handle VK OAuth token URL (user sends blank.html URL with access_token)
        if (\str_contains($url, 'oauth.vk.com/blank.html')) {
            $this->handleVkToken($bot, $url, $telegramUser);
            return;
        }

        $resolved = $this->resolveMediaPlatform->execute($url);

        if ($resolved === null) {
            $platformsList = \implode("\n", \array_map(
                static fn(Platform $platform): string => "- {$platform->label}",
                $this->telegramConfig->getPlatforms(),
            ));

            $bot->sendMessage(text: $this->translator->trans('url_not_supported', ['platforms' => $platformsList]));
            return;
        }

        $download = $this->createDownload->execute(new CreateDownloadDto(
            telegramUser: $telegramUser,
            url: $url,
            platform: $resolved->name,
            mediaType: $resolved->mediaType,
        ));

        // VK Audio — special handling (VK API instead of yt-dlp)
        if ($resolved->name === 'vk_audio') {
            // Check token via direct DB query (bypasses ORM identity map cache)
            if ($this->telegramUserRepository->hasVkToken($telegramUser->id)) {
                $this->queue->push(
                    DownloadVkAudioJob::class,
                    new DownloadVkAudioPayload($download->id)->toArray(),
                );

                $bot->sendMessage(text: $this->translator->trans('audio_queued', ['platform' => $resolved->label]));
            } else {
                // Need VK auth — show login button + instruction
                $oauthUrl = $this->vkAudioService->buildOAuthUrl();

                $bot->sendMessage(
                    text: $this->translator->trans('vk_auth_required'),
                    reply_markup: InlineKeyboardMarkup::make()
                        ->addRow(
                            InlineKeyboardButton::make(
                                text: $this->translator->trans('vk_auth_button'),
                                url: $oauthUrl,
                            ),
                        ),
                );
            }
            return;
        }

        // Standard flow for other platforms
        if ($resolved->mediaType === MediaType::Video) {
            $this->queue->push(
                DownloadVideoJob::class,
                new DownloadVideoPayload($download->id)->toArray(),
            );

            $bot->sendMessage(text: $this->translator->trans('video_queued', ['platform' => $resolved->label]));
        } elseif ($resolved->mediaType === MediaType::Audio) {
            $this->queue->push(
                DownloadAudioJob::class,
                new DownloadAudioPayload($download->id)->toArray(),
            );

            $bot->sendMessage(text: $this->translator->trans('audio_queued', ['platform' => $resolved->label]));
        } else {
            // Ambiguous — show inline buttons
            $bot->sendMessage(
                text: $this->translator->trans('choose_media_type'),
                reply_markup: InlineKeyboardMarkup::make()
                    ->addRow(
                        InlineKeyboardButton::make(
                            text: $this->translator->trans('button_video'),
                            callback_data: "media:{$download->id}:video",
                        ),
                        InlineKeyboardButton::make(
                            text: $this->translator->trans('button_audio'),
                            callback_data: "media:{$download->id}:audio",
                        ),
                    ),
            );
        }
    }

    private function handleVkToken(Nutgram $bot, string $url, \App\Entity\TelegramUser $telegramUser): void
    {
        // Also check the full message text — Telegram may split URL at #
        $fullText = $bot->message()?->text ?? $url;

        try {
            $accessToken = $this->vkAudioService->parseTokenFromUrl($fullText);
        } catch (\RuntimeException) {
            $bot->sendMessage(text: $this->translator->trans('vk_token_invalid'));
            return;
        }

        // Save token via direct SQL (bypasses ORM identity map issues in RoadRunner)
        $encryptedToken = $this->encrypter->encrypt($accessToken);
        $this->database->update('telegram_users')
            ->where('id', $telegramUser->id)
            ->set('vk_access_token', $encryptedToken)
            ->run();

        // Find and queue pending VK audio downloads for this user
        $pendingDownloads = $this->downloadRepository->select()
            ->where('telegramUser.id', $telegramUser->id)
            ->where('platform', 'vk_audio')
            ->where('status', DownloadStatus::Pending->value)
            ->fetchAll();

        $queuedCount = 0;
        foreach ($pendingDownloads as $download) {
            $this->queue->push(
                DownloadVkAudioJob::class,
                new DownloadVkAudioPayload($download->id)->toArray(),
            );
            $queuedCount++;
        }

        if ($queuedCount > 0) {
            $bot->sendMessage(text: $this->translator->trans('vk_auth_success_with_downloads', ['count' => $queuedCount]));
        } else {
            $bot->sendMessage(text: $this->translator->trans('vk_auth_success'));
        }
    }
}
