<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Config\TelegramConfig;
use App\Endpoint\Telegram\Middleware\AdminMiddleware;
use PHPUnit\Framework\TestCase;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\User\User;

final class AdminMiddlewareTest extends TestCase
{
    /**
     * @test
     */
    public function it_calls_next_for_admin_user(): void
    {
        $config = new TelegramConfig(['adminIds' => [111111]]);

        $bot = $this->createMock(Nutgram::class);
        $user = new User();
        $user->id = 111111;
        $bot->method('user')->willReturn($user);

        $middleware = new AdminMiddleware($config);

        $called = false;
        $middleware($bot, static function () use (&$called): void {
            $called = true;
        });

        $this->assertTrue($called);
    }

    /**
     * @test
     */
    public function it_blocks_non_admin_user(): void
    {
        $config = new TelegramConfig(['adminIds' => [111111]]);

        $bot = $this->createMock(Nutgram::class);
        $user = new User();
        $user->id = 999999;
        $bot->method('user')->willReturn($user);

        $middleware = new AdminMiddleware($config);

        $called = false;
        $middleware($bot, static function () use (&$called): void {
            $called = true;
        });

        $this->assertFalse($called);
    }

    /**
     * @test
     */
    public function it_blocks_when_no_user(): void
    {
        $config = new TelegramConfig(['adminIds' => [111111]]);

        $bot = $this->createMock(Nutgram::class);
        $bot->method('user')->willReturn(null);

        $middleware = new AdminMiddleware($config);

        $called = false;
        $middleware($bot, static function () use (&$called): void {
            $called = true;
        });

        $this->assertFalse($called);
    }
}
