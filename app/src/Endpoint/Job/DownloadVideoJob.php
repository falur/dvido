<?php

declare(strict_types=1);

namespace App\Endpoint\Job;

use App\UseCase\DownloadVideoUseCase;
use Spiral\Queue\JobHandler;

final class DownloadVideoJob extends JobHandler
{
    public function invoke(DownloadVideoUseCase $useCase, array $payload): void
    {
        $dto = DownloadVideoPayload::fromArray($payload);

        $useCase->execute($dto->downloadId);
    }
}
