<?php

declare(strict_types=1);

namespace App\Endpoint\Telegram\Handler;

use App\Endpoint\Job\DownloadVkAudioJob;
use App\Endpoint\Job\DownloadVkAudioPayload;
use App\Enum\DownloadStatus;
use App\Repository\DownloadRepository;
use App\Service\VkAudioService;
use App\UseCase\RegisterTelegramUserUseCase;
use Cycle\ORM\EntityManagerInterface;
use SergiX44\Nutgram\Nutgram;
use Spiral\Encrypter\EncrypterInterface;
use Spiral\Queue\QueueInterface;
use Spiral\Translator\TranslatorInterface;

final readonly class VkTokenHandler
{
    public function __construct(
        private VkAudioService $vkAudioService,
        private RegisterTelegramUserUseCase $registerUser,
        private EncrypterInterface $encrypter,
        private EntityManagerInterface $entityManager,
        private DownloadRepository $downloadRepository,
        private QueueInterface $queue,
        private TranslatorInterface $translator,
    ) {}

    public function __invoke(Nutgram $bot, string $url): void
    {
        $user = $bot->user();

        if ($user === null) {
            return;
        }

        $telegramUser = $this->registerUser->execute($user);

        try {
            $accessToken = $this->vkAudioService->parseTokenFromUrl($url);
        } catch (\RuntimeException) {
            $bot->sendMessage(text: $this->translator->trans('vk_token_invalid'));
            return;
        }

        // Encrypt and save token
        $telegramUser->vkAccessToken = $this->encrypter->encrypt($accessToken);
        $this->entityManager->persist($telegramUser);
        $this->entityManager->run();

        // Find pending VK audio downloads for this user and queue them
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
