<?php

declare(strict_types=1);

namespace App\Enum;

enum MessageDirection: string
{
    case Incoming = 'incoming';
    case Outgoing = 'outgoing';
}
