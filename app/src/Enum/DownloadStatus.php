<?php

declare(strict_types=1);

namespace App\Enum;

enum DownloadStatus: string
{
    case Pending = 'pending';
    case Downloading = 'downloading';
    case Downloaded = 'downloaded';
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
}
