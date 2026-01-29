<?php

declare(strict_types=1);

namespace App\Endpoint\Telegram\Handler;

use SergiX44\Nutgram\Nutgram;
use Spiral\Translator\TranslatorInterface;

final readonly class FallbackHandler
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Nutgram $bot): void
    {
        $bot->sendMessage(
            text: $this->translator->trans('fallback_hint'),
        );
    }
}
