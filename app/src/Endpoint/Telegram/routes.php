<?php

declare(strict_types=1);

use App\Endpoint\Telegram\Handler\AdminCallbackHandler;
use App\Endpoint\Telegram\Handler\AdminCommandHandler;
use App\Endpoint\Telegram\Handler\FallbackHandler;
use App\Endpoint\Telegram\Handler\MediaTypeCallbackHandler;
use App\Endpoint\Telegram\Handler\StartCommandHandler;
use App\Endpoint\Telegram\Handler\UrlMessageHandler;
use App\Endpoint\Telegram\Middleware\AdminMiddleware;
use App\Endpoint\Telegram\Middleware\SetLocaleMiddleware;
use SergiX44\Nutgram\Nutgram;

return static function (Nutgram $bot): void {
    $bot->middleware(SetLocaleMiddleware::class);

    $bot->onCommand('start', StartCommandHandler::class)
        ->description('Start the bot');

    $bot->onText('(https?://\S+)', UrlMessageHandler::class);

    $bot->onCallbackQueryData('media:{id}:{type}', MediaTypeCallbackHandler::class);

    $bot->group(static function (Nutgram $bot): void {
        $bot->onCommand('admin', AdminCommandHandler::class);
        $bot->onCallbackQueryData('admin:users:{page}', AdminCallbackHandler::class);
        $bot->onCallbackQueryData('admin:user:{userId}', AdminCallbackHandler::class);
        $bot->onCallbackQueryData('admin:user_msgs:{userId}:{page}', AdminCallbackHandler::class);
        $bot->onCallbackQueryData('admin:user_dls:{userId}:{page}', AdminCallbackHandler::class);
        $bot->onCallbackQueryData('admin:menu', AdminCallbackHandler::class);
    })->middleware(AdminMiddleware::class);

    $bot->onMessage(FallbackHandler::class);
};
