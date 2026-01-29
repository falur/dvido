<?php

declare(strict_types=1);

namespace App\Endpoint\Telegram\Middleware;

use SergiX44\Nutgram\Nutgram;
use Spiral\Translator\CatalogueManagerInterface;
use Spiral\Translator\Config\TranslatorConfig;
use Spiral\Translator\TranslatorInterface;

final readonly class SetLocaleMiddleware
{
    public function __construct(
        private TranslatorInterface $translator,
        private TranslatorConfig $config,
        private CatalogueManagerInterface $catalogueManager,
    ) {}

    public function __invoke(Nutgram $bot, callable $next): void
    {
        $languageCode = $bot->user()?->language_code;

        $locale = $languageCode !== null && $this->catalogueManager->has($languageCode)
            ? $languageCode
            : $this->config->getFallbackLocale();

        $this->translator->setLocale($locale);

        $next($bot);
    }
}
