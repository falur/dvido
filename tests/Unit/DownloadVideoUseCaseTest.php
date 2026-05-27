<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\UseCase\DownloadVideoUseCase;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class DownloadVideoUseCaseTest extends TestCase
{
    public function testInstagramUsesRouteFallbacks(): void
    {
        $this->assertSame(
            [null, '--force-ipv4', '--force-ipv6'],
            $this->invokePrivate('getNetworkFallbackFlags', 'https://www.instagram.com/reel/example/'),
        );
    }

    public function testNonInstagramUsesDefaultRouteOnly(): void
    {
        $this->assertSame(
            [null],
            $this->invokePrivate('getNetworkFallbackFlags', 'https://www.youtube.com/watch?v=example'),
        );
    }

    public function testOnlyNetworkErrorsAreRetriable(): void
    {
        $this->assertTrue($this->invokePrivate('isRetriableNetworkError', 'ERROR: [Errno 113] No route to host'));
        $this->assertTrue($this->invokePrivate('isRetriableNetworkError', 'curl: (7) Couldn\'t connect to server'));
        $this->assertTrue($this->invokePrivate('isRetriableNetworkError', 'TLS handshake timed out'));
        $this->assertFalse($this->invokePrivate('isRetriableNetworkError', 'Instagram sent an empty media response'));
    }

    private function invokePrivate(string $method, mixed ...$args): mixed
    {
        $class = new ReflectionClass(DownloadVideoUseCase::class);
        $instance = $class->newInstanceWithoutConstructor();

        return $class->getMethod($method)->invoke($instance, ...$args);
    }
}
