<?php

declare(strict_types=1);

namespace App\Enum;

enum MessageType: string
{
    case Text = 'text';
    case Video = 'video';
    case Document = 'document';
    case Audio = 'audio';
    case Command = 'command';
}
