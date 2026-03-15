<?php

declare(strict_types=1);

namespace App\Application\Config;

use App\Enum\MediaType;

final readonly class Platform
{
    /**
     * @param non-empty-string $pattern
     */
    public function __construct(
        public string $name,
        public string $pattern,
        public string $label,
        public ?MediaType $mediaType = null,
    ) {}
}
