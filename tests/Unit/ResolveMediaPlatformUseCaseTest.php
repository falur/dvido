<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Config\TelegramConfig;
use App\Application\Config\Platform;
use App\Enum\MediaType;
use App\UseCase\ResolveMediaPlatformUseCase;
use Tests\TestCase;

final class ResolveMediaPlatformUseCaseTest extends TestCase
{
    public function testInstagramStoriesAreSupported(): void
    {
        $resolved = $this->getContainer()
            ->get(ResolveMediaPlatformUseCase::class)
            ->execute('https://www.instagram.com/stories/example/3570766765028588805/');

        $this->assertNotNull($resolved);
        $this->assertSame('instagram', $resolved->name);
        $this->assertSame('Instagram Stories', $resolved->label);
        $this->assertSame(MediaType::Video, $resolved->mediaType);
    }

    public function testInstagramHighlightsAreSupported(): void
    {
        $resolved = $this->getContainer()
            ->get(ResolveMediaPlatformUseCase::class)
            ->execute('https://www.instagram.com/stories/highlights/18090946048123978/');

        $this->assertNotNull($resolved);
        $this->assertSame('instagram', $resolved->name);
        $this->assertSame('Instagram Stories', $resolved->label);
        $this->assertSame(MediaType::Video, $resolved->mediaType);
    }

    public function testInstagramPostsAreStillSupported(): void
    {
        $resolved = $this->getContainer()
            ->get(ResolveMediaPlatformUseCase::class)
            ->execute('https://www.instagram.com/p/example/');

        $this->assertNotNull($resolved);
        $this->assertSame('instagram', $resolved->name);
        $this->assertSame('Instagram Reels / Posts', $resolved->label);
        $this->assertSame(MediaType::Video, $resolved->mediaType);
    }

    public function testInstagramShareReelsAreSupported(): void
    {
        $resolved = $this->getContainer()
            ->get(ResolveMediaPlatformUseCase::class)
            ->execute('https://www.instagram.com/share/reel/example/');

        $this->assertNotNull($resolved);
        $this->assertSame('instagram', $resolved->name);
        $this->assertSame('Instagram Reels / Posts', $resolved->label);
        $this->assertSame(MediaType::Video, $resolved->mediaType);
    }

    public function testVkVideoRuLinksAreSupported(): void
    {
        $resolved = $this->getContainer()
            ->get(ResolveMediaPlatformUseCase::class)
            ->execute('https://vkvideo.ru/video-12108639_456239474');

        $this->assertNotNull($resolved);
        $this->assertSame('vk', $resolved->name);
        $this->assertSame('VK Video', $resolved->label);
        $this->assertNull($resolved->mediaType);
    }

    public function testSupportedPlatformLabelsMentionInstagramStories(): void
    {
        $labels = \array_map(
            static fn(Platform $platform): string => $platform->label,
            $this->getContainer()->get(TelegramConfig::class)->getPlatforms(),
        );

        $this->assertContains('Instagram Stories', $labels);
        $this->assertContains('Instagram Reels / Posts', $labels);
    }
}
