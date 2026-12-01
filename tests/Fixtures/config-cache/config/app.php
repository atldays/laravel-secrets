<?php

declare(strict_types=1);

use Atldays\Secrets\SecretsServiceProvider;
use Illuminate\Support\ServiceProvider;
use Spatie\LaravelData\LaravelDataServiceProvider;

return [
    'name' => 'Secrets cache fixture',
    'env' => env('APP_ENV', 'testing'),
    'debug' => true,
    'timezone' => 'UTC',
    'locale' => 'en',
    'fallback_locale' => 'en',
    'key' => 'fixture-fallback-key',
    'providers' => ServiceProvider::defaultProviders()->merge([
        LaravelDataServiceProvider::class,
        SecretsServiceProvider::class,
    ])->toArray(),
];
