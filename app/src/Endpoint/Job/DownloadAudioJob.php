<?php

declare(strict_types=1);

namespace App\Endpoint\Job;

use App\UseCase\DownloadAudioUseCase;
use Spiral\Queue\JobHandler;

final class DownloadAudioJob extends JobHandler
{
    public function invoke(DownloadAudioUseCase $useCase, array $payload): void
    {
        $dto = DownloadAudioPayload::fromArray($payload);

        $useCase->execute($dto->downloadId);
    }
}
