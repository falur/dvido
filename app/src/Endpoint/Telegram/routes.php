<?php

declare(strict_types=1);

use App\Endpoint\Telegram\Handler\FallbackHandler;
use App\Endpoint\Telegram\Handler\MediaTypeCallbackHandler;
use App\Endpoint\Telegram\Handler\StartCommandHandler;
use App\Endpoint\Telegram\Handler\UrlMessageHandler;
use App\Endpoint\Telegram\Middleware\SetLocaleMiddleware;
use SergiX44\Nutgram\Nutgram;

return static function (Nutgram $bot): void {
    $bot->middleware(SetLocaleMiddleware::class);

    $bot->onCommand('start', StartCommandHandler::class)
        ->description('Start the bot');

    $bot->onText('(https?://\S+)', UrlMessageHandler::class);

    $bot->onCallbackQueryData('media:{id}:{type}', MediaTypeCallbackHandler::class);

    $bot->onMessage(FallbackHandler::class);
};
