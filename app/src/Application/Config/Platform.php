<?php

declare(strict_types=1);

namespace App\Application\Config;

final readonly class Platform
{
    public function __construct(
        public string $name,
        public string $pattern,
        public string $label,
    ) {
    }
}
