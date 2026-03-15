<?php

declare(strict_types=1);

namespace App\Endpoint\Job;

final readonly class DownloadVkAudioPayload
{
    public function __construct(
        public int $downloadId,
    ) {}

    /**
     * @param array{downloadId: int|string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            downloadId: (int) $data['downloadId'],
        );
    }

    /**
     * @return array{downloadId: int}
     */
    public function toArray(): array
    {
        return [
            'downloadId' => $this->downloadId,
        ];
    }
}
