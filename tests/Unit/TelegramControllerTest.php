<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Config\TelegramConfig;
use App\Endpoint\Web\TelegramController;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use SergiX44\Nutgram\Nutgram;
use Spiral\Files\Files;
use Spiral\Http\ResponseWrapper;

final class TelegramControllerTest extends TestCase
{
    public function testWebhookRejectsMissingSecretHeaderWhenConfigured(): void
    {
        $controller = $this->createController('my-secret-token');
        $request = (new Psr17Factory())->createServerRequest('POST', '/api/telegram/webhook');
        $bot = $this->createMock(Nutgram::class);
        $bot->expects($this->never())->method('processUpdate');

        $response = $controller->webhook($request, $bot);

        $this->assertSame(403, $response->getStatusCode());
    }

    public function testWebhookRejectsInvalidSecretHeaderWhenConfigured(): void
    {
        $controller = $this->createController('my-secret-token');
        $request = (new Psr17Factory())
            ->createServerRequest('POST', '/api/telegram/webhook')
            ->withHeader('X-Telegram-Bot-Api-Secret-Token', 'wrong-token');
        $bot = $this->createMock(Nutgram::class);
        $bot->expects($this->never())->method('processUpdate');

        $response = $controller->webhook($request, $bot);

        $this->assertSame(403, $response->getStatusCode());
    }

    public function testWebhookAcceptsValidSecretHeader(): void
    {
        $controller = $this->createController('my-secret-token');
        $request = (new Psr17Factory())
            ->createServerRequest('POST', '/api/telegram/webhook')
            ->withHeader('X-Telegram-Bot-Api-Secret-Token', 'my-secret-token');
        $bot = $this->createMock(Nutgram::class);

        $response = $controller->webhook($request, $bot);

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testWebhookAllowsRequestWhenSecretNotConfigured(): void
    {
        $controller = $this->createController(null);
        $request = (new Psr17Factory())->createServerRequest('POST', '/api/telegram/webhook');
        $bot = $this->createMock(Nutgram::class);

        $response = $controller->webhook($request, $bot);

        $this->assertSame(200, $response->getStatusCode());
    }

    private function createController(?string $webhookSecret): TelegramController
    {
        $factory = new Psr17Factory();

        return new TelegramController(
            response: new ResponseWrapper($factory, $factory, new Files()),
            config: new TelegramConfig(['webhookSecret' => $webhookSecret]),
        );
    }
}
