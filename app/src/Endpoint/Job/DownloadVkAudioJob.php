<?php

declare(strict_types=1);

namespace App\Endpoint\Job;

use App\UseCase\DownloadVkAudioUseCase;
use Spiral\Queue\JobHandler;

final class DownloadVkAudioJob extends JobHandler
{
    public function invoke(DownloadVkAudioUseCase $useCase, array $payload): void
    {
        $dto = DownloadVkAudioPayload::fromArray($payload);

        $useCase->execute($dto->downloadId);
    }
}
