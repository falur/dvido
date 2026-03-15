<?php

declare(strict_types=1);

namespace App\Endpoint\Web;

use App\Endpoint\Job\DownloadVkAudioJob;
use App\Endpoint\Job\DownloadVkAudioPayload;
use App\Repository\DownloadRepository;
use App\Repository\TelegramUserRepository;
use Cycle\ORM\EntityManagerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Spiral\Encrypter\EncrypterInterface;
use Spiral\Http\ResponseWrapper;
use Spiral\Queue\QueueInterface;
use Spiral\Router\Annotation\Route;
use Spiral\Views\ViewsInterface;

final class VkAuthController
{
    public function __construct(
        private readonly ResponseWrapper $response,
        private readonly EncrypterInterface $encrypter,
        private readonly TelegramUserRepository $userRepository,
        private readonly DownloadRepository $downloadRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly QueueInterface $queue,
        private readonly ViewsInterface $views,
    ) {}

    #[Route(route: '/vk/callback', name: 'vk.callback', methods: ['GET'])]
    public function callback(): ResponseInterface
    {
        return $this->response->html(
            $this->views->render('vk-callback'),
        );
    }

    #[Route(route: '/api/vk/token', name: 'vk.token', methods: ['POST'])]
    public function token(ServerRequestInterface $request): ResponseInterface
    {
        $body = (string) $request->getBody();
        $data = \json_decode($body, true);

        if (!\is_array($data)) {
            return $this->response->json(['error' => 'Invalid JSON'], 400);
        }

        $accessToken = (string) ($data['access_token'] ?? '');
        $encryptedState = (string) ($data['state'] ?? '');

        if ($accessToken === '' || $encryptedState === '') {
            return $this->response->json(['error' => 'Missing required fields'], 400);
        }

        // Decrypt and validate state
        try {
            $stateJson = $this->encrypter->decrypt($encryptedState);
            $state = \json_decode($stateJson, true);
        } catch (\Throwable) {
            return $this->response->json(['error' => 'Invalid state'], 400);
        }

        if (!\is_array($state)) {
            return $this->response->json(['error' => 'Invalid state format'], 400);
        }

        $telegramUserId = (int) ($state['telegram_user_id'] ?? 0);
        $downloadId = (int) ($state['download_id'] ?? 0);
        $timestamp = (int) ($state['timestamp'] ?? 0);

        // Validate timestamp (10 minute window)
        if (\abs(\time() - $timestamp) > 600) {
            return $this->response->json(['error' => 'State expired'], 400);
        }

        // Find user
        $user = $this->userRepository->findByTelegramId($telegramUserId);

        if ($user === null) {
            return $this->response->json(['error' => 'User not found'], 400);
        }

        // Find download and verify ownership
        $download = $this->downloadRepository->findByPK($downloadId);

        if ($download === null || $download->telegramUser->telegramId !== $telegramUserId) {
            return $this->response->json(['error' => 'Download not found'], 400);
        }

        // Encrypt and save token
        $user->vkAccessToken = $this->encrypter->encrypt($accessToken);
        $this->entityManager->persist($user);
        $this->entityManager->run();

        // Push download job
        $this->queue->push(
            DownloadVkAudioJob::class,
            new DownloadVkAudioPayload($downloadId)->toArray(),
        );

        return $this->response->json(['success' => true]);
    }
}
