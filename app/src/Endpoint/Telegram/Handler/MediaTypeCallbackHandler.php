<?php

declare(strict_types=1);

namespace App\Endpoint\Telegram\Handler;

use App\Endpoint\Job\DownloadAudioJob;
use App\Endpoint\Job\DownloadAudioPayload;
use App\Endpoint\Job\DownloadVideoJob;
use App\Endpoint\Job\DownloadVideoPayload;
use App\Enum\MediaType;
use App\Repository\DownloadRepository;
use App\UseCase\Dto\UpdateDownloadDto;
use App\UseCase\UpdateDownloadUseCase;
use SergiX44\Nutgram\Nutgram;
use Spiral\Queue\QueueInterface;
use Spiral\Translator\TranslatorInterface;

final readonly class MediaTypeCallbackHandler
{
    public function __construct(
        private DownloadRepository $downloadRepository,
        private UpdateDownloadUseCase $updateDownload,
        private QueueInterface $queue,
        private TranslatorInterface $translator,
    ) {}

    public function __invoke(Nutgram $bot): void
    {
        $callbackQuery = $bot->callbackQuery();

        if ($callbackQuery === null || $callbackQuery->data === null) {
            return;
        }

        $parts = \explode(':', $callbackQuery->data);

        if (\count($parts) !== 3 || $parts[0] !== 'media') {
            return;
        }

        $downloadId = (int) $parts[1];
        $type = $parts[2];

        $mediaType = MediaType::tryFrom($type);

        if ($mediaType === null) {
            $bot->answerCallbackQuery(text: 'Invalid selection.');
            return;
        }

        $download = $this->downloadRepository->findByPK($downloadId);

        if ($download === null) {
            $bot->answerCallbackQuery(text: 'Download not found.');
            return;
        }

        // Security: verify the callback sender owns the download
        if ($download->telegramUser->telegramId !== $callbackQuery->from->id) {
            $bot->answerCallbackQuery(text: 'Access denied.');
            return;
        }

        // Update download with chosen media type
        $this->updateDownload->execute($download, new UpdateDownloadDto(
            status: $download->status,
            mediaType: $mediaType,
        ));

        // Push appropriate job
        if ($mediaType === MediaType::Video) {
            $this->queue->push(
                DownloadVideoJob::class,
                new DownloadVideoPayload($download->id)->toArray(),
            );

            $queuedText = $this->translator->trans('video_queued', ['platform' => $download->platform]);
        } else {
            $this->queue->push(
                DownloadAudioJob::class,
                new DownloadAudioPayload($download->id)->toArray(),
            );

            $queuedText = $this->translator->trans('audio_queued', ['platform' => $download->platform]);
        }

        // Edit original message: remove inline keyboard, show status
        $bot->editMessageText(
            text: $queuedText,
            message_id: $callbackQuery->message?->message_id,
            chat_id: $callbackQuery->message?->chat?->id,
        );

        $bot->answerCallbackQuery();
    }
}
