<?php

declare(strict_types=1);

namespace App\UseCase;

use App\Application\Config\TelegramConfig;
use App\Enum\DownloadStatus;
use App\Enum\MessageType;
use App\Repository\TelegramUserRepository;
use App\Service\DownloadService;
use App\Service\VkAudioService;
use App\Service\VkTokenExpiredException;
use Cycle\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Internal\InputFile;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;
use Spiral\Encrypter\EncrypterInterface;
use Spiral\Translator\TranslatorInterface;

final readonly class DownloadVkAudioUseCase
{
    public function __construct(
        private DownloadService $downloadService,
        private VkAudioService $vkAudioService,
        private TelegramUserRepository $userRepository,
        private Nutgram $bot,
        private TranslatorInterface $translator,
        private TelegramConfig $config,
        private EncrypterInterface $encrypter,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
    ) {}

    public function execute(int $downloadId): void
    {
        $download = $this->downloadService->getDownload($downloadId);
        $filePath = null;

        try {
            // Fetch fresh TelegramUser to avoid stale ORM identity map in long-running workers
            $freshUser = $this->userRepository->findByPK($download->telegramUser->id);
            $encryptedToken = $freshUser?->vkAccessToken;

            if ($encryptedToken === null) {
                $this->downloadService->markFailed($download, 'VK token not found');
                $this->bot->sendMessage(
                    text: $this->translator->trans('vk_auth_required'),
                    chat_id: $download->telegramUser->telegramId,
                );
                return;
            }

            $accessToken = $this->encrypter->decrypt($encryptedToken);

            // Parse audio ID from URL
            $audioId = $this->vkAudioService->parseAudioId($download->url);

            // Get audio data from VK API
            $audioData = $this->vkAudioService->getAudio($audioId, $accessToken);

            // Download the file
            $this->downloadService->updateStatus($download, DownloadStatus::Downloading);

            $downloadDir = $this->config->getDownloadDir();
            if (!\is_dir($downloadDir)) {
                \mkdir($downloadDir, 0755, true);
            }

            $filePath = $downloadDir . '/' . \uniqid('vk_audio_', true) . '.mp3';
            $this->vkAudioService->downloadFile($audioData->url, $filePath);

            $rawSize = \filesize($filePath);
            $fileSize = $rawSize !== false && $rawSize > 0 ? $rawSize : null;

            $this->downloadService->markDownloaded($download, $fileSize);

            // Check file size
            $maxSize = $this->config->getMaxFileSize();
            if ($fileSize !== null && $fileSize > $maxSize) {
                $this->bot->sendMessage(
                    text: $this->translator->trans('file_too_large', [
                        'size' => (int) ($fileSize / 1024 / 1024),
                        'limit' => (int) ($maxSize / 1024 / 1024),
                    ]),
                    chat_id: $download->telegramUser->telegramId,
                );
                $this->downloadService->markFailed(
                    $download,
                    \sprintf('File too large: %d MB', (int) ($fileSize / 1024 / 1024)),
                );
                return;
            }

            // Send audio
            $this->downloadService->updateStatus($download, DownloadStatus::Sending);

            $file = \fopen($filePath, 'r');
            if ($file === false) {
                throw new \RuntimeException('Failed to open downloaded file: ' . $filePath);
            }

            try {
                $sentMessage = $this->bot->sendAudio(
                    audio: InputFile::make($file),
                    chat_id: $download->telegramUser->telegramId,
                    caption: $this->translator->trans('audio_caption', ['platform' => $download->platform]),
                    title: $audioData->title,
                    performer: $audioData->artist,
                );
            } finally {
                if (\is_resource($file)) {
                    \fclose($file);
                }
            }

            $this->downloadService->createOutputMessage(
                $download,
                MessageType::Audio,
                $sentMessage?->message_id,
            );

            $this->downloadService->markCompleted($download);
        } catch (VkTokenExpiredException $e) {
            $this->downloadService->logError($e);
            $this->downloadService->markFailed($download, $e->getMessage());

            // Clear expired token
            $download->telegramUser->vkAccessToken = null;
            $this->entityManager->persist($download->telegramUser);
            $this->entityManager->run();

            // Send re-auth message
            $state = $this->encrypter->encrypt(\json_encode([
                'telegram_user_id' => $download->telegramUser->telegramId,
                'download_id' => $download->id,
                'timestamp' => \time(),
            ]));

            $oauthUrl = $this->vkAudioService->buildOAuthUrl($state);

            $this->bot->sendMessage(
                text: $this->translator->trans('vk_token_expired'),
                chat_id: $download->telegramUser->telegramId,
                reply_markup: InlineKeyboardMarkup::make()
                    ->addRow(
                        InlineKeyboardButton::make(
                            text: $this->translator->trans('vk_auth_button'),
                            url: $oauthUrl,
                        ),
                    ),
            );
        } catch (\Throwable $e) {
            $this->downloadService->logError($e);
            $this->downloadService->markFailed($download, $e->getMessage());

            $this->bot->sendMessage(
                text: $this->translator->trans('download_failed'),
                chat_id: $download->telegramUser->telegramId,
            );
        } finally {
            $this->downloadService->cleanupFile($filePath);
        }
    }
}
