<?php

declare(strict_types=1);

namespace App\Endpoint\Web;

use Spiral\Router\Annotation\Route;

final readonly class PingController
{
    #[Route(route: '/ping', name: 'ping', methods: ['GET'])]
    public function pong(): string
    {
        return 'pong';
    }
}
