<?php

declare(strict_types=1);

namespace App\Endpoint\Web;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\SimpleCache\CacheInterface;
use SergiX44\Nutgram\Hydrator\Hydrator;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Common\Update;
use Spiral\Http\ResponseWrapper;
use Spiral\Router\Annotation\Route;

final class TelegramController
{
    public function __construct(
        private readonly ResponseWrapper $response,
        private readonly CacheInterface $cache,
    ) {}

    #[Route(route: '/api/telegram/webhook', name: 'telegram.webhook', methods: ['POST', 'GET'])]
    public function webhook(ServerRequestInterface $request, Nutgram $bot): ResponseInterface
    {
        $body = (string) $request->getBody();

        /** @var array<string, mixed>|null $data */
        $data = \json_decode($body, true);

        if (\is_array($data) && $data !== []) {
            $updateId = $data['update_id'] ?? null;

            if ($updateId !== null && $this->isDuplicate($updateId)) {
                return $this->response->create(200);
            }

            $hydrator = $bot->getContainer()->get(Hydrator::class);
            \assert($hydrator instanceof Hydrator);

            $update = $hydrator->hydrate($data, Update::class);
            \assert($update instanceof Update);

            $bot->processUpdate($update);
        }

        return $this->response->create(200);
    }

    private function isDuplicate(int $updateId): bool
    {
        $key = 'tg_update_' . $updateId;

        if ($this->cache->has($key)) {
            return true;
        }

        $this->cache->set($key, true, 60);

        return false;
    }
}
