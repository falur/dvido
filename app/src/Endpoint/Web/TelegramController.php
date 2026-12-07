<?php

declare(strict_types=1);

namespace App\Endpoint\Web;

use App\Application\Config\TelegramConfig;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use SergiX44\Nutgram\Hydrator\Hydrator;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Common\Update;
use Spiral\Http\ResponseWrapper;
use Spiral\Router\Annotation\Route;

final class TelegramController
{
    /**
     * Window during which a duplicate update_id is suppressed. Telegram retries
     * unacknowledged webhooks for a few minutes; after that we let lock files
     * be reaped on the next sweep.
     */
    private const DEDUP_TTL_SECONDS = 600;

    public function __construct(
        private readonly ResponseWrapper $response,
        private readonly TelegramConfig $config,
    ) {}

    #[Route(route: '/api/telegram/webhook', name: 'telegram.webhook', methods: ['POST'])]
    public function webhook(ServerRequestInterface $request, Nutgram $bot): ResponseInterface
    {
        if (!$this->isValidWebhookSecret($request)) {
            return $this->response->create(403);
        }

        $body = (string) $request->getBody();

        /** @var array<string, mixed>|null $data */
        $data = \json_decode($body, true);

        if (\is_array($data) && $data !== []) {
            $updateId = $data['update_id'] ?? null;

            if (\is_int($updateId) && $this->isDuplicate($updateId)) {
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

    private function isValidWebhookSecret(ServerRequestInterface $request): bool
    {
        $expectedSecret = $this->config->getWebhookSecret();

        if ($expectedSecret === null) {
            return true;
        }

        $providedSecret = $request->getHeaderLine('X-Telegram-Bot-Api-Secret-Token');

        return $providedSecret !== '' && \hash_equals($expectedSecret, $providedSecret);
    }

    /**
     * Atomic claim of an update_id across RoadRunner workers.
     *
     * Uses fopen($path, 'x'), which opens with O_CREAT|O_EXCL — the kernel
     * guarantees that exactly one caller succeeds when racing on the same path.
     * This replaces the previous check-then-set against the in-memory cache,
     * which had a TOCTOU window: with multiple HTTP workers, two webhook
     * deliveries of the same update_id could both pass `has()` before either
     * called `set()`, and the bot would handle the same message twice.
     */
    private function isDuplicate(int $updateId): bool
    {
        $dir = directory('runtime') . 'tg-updates';

        if (!\is_dir($dir) && !@\mkdir($dir, 0775, true) && !\is_dir($dir)) {
            // If we cannot create the lock dir, fall through and process —
            // duplicate sends are better than dropping every update silently.
            return false;
        }

        $this->sweepStaleLocks($dir);

        $lockFile = $dir . '/' . $updateId . '.lock';

        // O_EXCL: returns false if file already exists. Atomic across workers.
        $fp = @\fopen($lockFile, 'x');

        if ($fp === false) {
            return true;
        }

        \fclose($fp);

        return false;
    }

    /**
     * Best-effort cleanup of expired lock files. Runs on a small probability
     * per request to avoid scanning the directory on every webhook delivery.
     */
    private function sweepStaleLocks(string $dir): void
    {
        if (\random_int(1, 100) !== 1) {
            return;
        }

        $cutoff = \time() - self::DEDUP_TTL_SECONDS;
        $files = \glob($dir . '/*.lock');

        if ($files === false) {
            return;
        }

        foreach ($files as $file) {
            $mtime = @\filemtime($file);
            if ($mtime !== false && $mtime < $cutoff) {
                @\unlink($file);
            }
        }
    }
}
