<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Console\Kernel;
use Illuminate\Foundation\Exceptions\Handler;

$app = new Application(dirname(__DIR__));
$app->singleton(ConsoleKernel::class, Kernel::class);
$app->singleton(ExceptionHandler::class, Handler::class);

if (getenv('SECRETS_TEST_FORBID_SERVICES') === '1') {
    $fail = static function () use ($app): never {
        file_put_contents($app->storagePath('external-service-calls'), 'connection' . PHP_EOL, FILE_APPEND);

        throw new RuntimeException('An external application service was accessed.');
    };

    // Laravel may build service managers during bootstrap. Fail only on store or connection resolution.
    $app->afterResolving('cache', static fn ($cache) => $cache->extend('redis', $fail));
    $app->afterResolving('db', static fn ($database) => $database->extend('fixture-forbidden', $fail));
    $app->afterResolving('redis', static fn ($redis) => $redis->extend('fixture-forbidden', $fail));
}

return $app;
