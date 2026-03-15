<?php

declare(strict_types=1);

namespace App\Enum;

enum MediaType: string
{
    case Video = 'video';
    case Audio = 'audio';
}
