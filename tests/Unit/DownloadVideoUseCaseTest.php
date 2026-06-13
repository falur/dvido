<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Config\TelegramConfig;
use App\UseCase\DownloadVideoUseCase;
use PHPUnit\Framework\TestCase;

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

    public function testFindDownloadedArtifactsIgnoresInfoJson(): void
    {
        $dir = $this->createTempDir();
        $outputTemplate = $dir . '/video.%(ext)s';
        $videoPath = $dir . '/video.mp4';
        $infoJsonPath = $dir . '/video.info.json';

        try {
            \file_put_contents($infoJsonPath, '{}');
            \file_put_contents($videoPath, 'video');

            $this->assertSame(
                [$videoPath, $infoJsonPath],
                $this->invokePrivate('findDownloadedArtifacts', $outputTemplate),
            );
        } finally {
            $this->removeTempDir($dir);
        }
    }

    public function testFindDownloadedArtifactsRequiresVideoFile(): void
    {
        $dir = $this->createTempDir();
        $outputTemplate = $dir . '/video.%(ext)s';

        try {
            \file_put_contents($dir . '/video.info.json', '{}');

            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('Downloaded video file not found');

            $this->invokePrivate('findDownloadedArtifacts', $outputTemplate);
        } finally {
            $this->removeTempDir($dir);
        }
    }

    public function testExtractTitleReadsTrimmedTitle(): void
    {
        $file = $this->createTempJsonFile(['title' => '  Example title  ']);

        try {
            $this->assertSame('Example title', $this->invokePrivate('extractTitle', $file));
        } finally {
            @\unlink($file);
        }
    }

    public function testExtractTitleReturnsNullForMissingInvalidOrEmptyTitle(): void
    {
        $invalidJsonFile = \tempnam(\sys_get_temp_dir(), 'video_info_');
        self::assertIsString($invalidJsonFile);
        \file_put_contents($invalidJsonFile, '{');

        $emptyTitleFile = $this->createTempJsonFile(['title' => '   ']);

        try {
            $this->assertNull($this->invokePrivate('extractTitle', null));
            $this->assertNull($this->invokePrivate('extractTitle', $invalidJsonFile));
            $this->assertNull($this->invokePrivate('extractTitle', $emptyTitleFile));
        } finally {
            @\unlink($invalidJsonFile);
            @\unlink($emptyTitleFile);
        }
    }

    public function testExtractTitleTruncatesToTelegramCaptionLimit(): void
    {
        $file = $this->createTempJsonFile(['title' => \str_repeat('a', 1100)]);

        try {
            $title = $this->invokePrivate('extractTitle', $file);

            $this->assertIsString($title);
            $this->assertSame(1024, \mb_strlen($title));
        } finally {
            @\unlink($file);
        }
    }

    public function testFailureNoticeIsSuppressedAfterTelegramDeliveryAttempt(): void
    {
        $this->assertTrue($this->invokePrivate('shouldSendFailureNotice', false));
        $this->assertFalse($this->invokePrivate('shouldSendFailureNotice', true));
    }

    public function testYtDlpCommandUsesConfiguredCookiesFile(): void
    {
        $command = $this->invokePrivateWithConfig(
            new TelegramConfig([
                'ytDlpCookiesPath' => '/var/lib/tg-video-bot/instagram-cookies.txt',
            ]),
            'buildYtDlpCommand',
            'yt-dlp',
            '/tmp/video.%(ext)s',
            'https://www.instagram.com/reel/example/',
            null,
        );

        $this->assertContains('--cookies', $command);
        $this->assertContains('/var/lib/tg-video-bot/instagram-cookies.txt', $command);
    }

    private function invokePrivate(string $method, mixed ...$args): mixed
    {
        $class = new \ReflectionClass(DownloadVideoUseCase::class);
        $instance = $class->newInstanceWithoutConstructor();

        return $class->getMethod($method)->invoke($instance, ...$args);
    }

    private function invokePrivateWithConfig(TelegramConfig $config, string $method, mixed ...$args): mixed
    {
        $class = new \ReflectionClass(DownloadVideoUseCase::class);
        $instance = $class->newInstanceWithoutConstructor();
        $property = $class->getProperty('config');
        $property->setValue($instance, $config);

        return $class->getMethod($method)->invoke($instance, ...$args);
    }

    private function createTempDir(): string
    {
        $dir = \sys_get_temp_dir() . '/video_title_' . \bin2hex(\random_bytes(8));
        \mkdir($dir);

        return $dir;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function createTempJsonFile(array $data): string
    {
        $file = \tempnam(\sys_get_temp_dir(), 'video_info_');
        self::assertIsString($file);

        \file_put_contents($file, \json_encode($data, \JSON_THROW_ON_ERROR));

        return $file;
    }

    private function removeTempDir(string $dir): void
    {
        foreach (\glob($dir . '/*') ?: [] as $file) {
            @\unlink($file);
        }

        @\rmdir($dir);
    }
}
