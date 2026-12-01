<?php

declare(strict_types=1);

use Tests\Fakes\{ConfigCacheDriver, SecondFakeDriver};

return [
    'cache' => [
        'store' => env('SECRETS_TEST_STORE', 'redis'),
    ],
    'config_variables' => [
        env('SECRETS_TEST_PATH', 'database.redis.default.password') => env('SECRETS_TEST_REQUIRED_KEY', 'REDIS_PASSWORD'),
        'app.key' => 'OPTIONAL_KEY',
        'app.secret_zero' => 'ZERO',
    ],
    'validation' => [
        'required' => [env('SECRETS_TEST_REQUIRED_KEY', 'REDIS_PASSWORD'), 'ZERO'],
        'optional' => ['OPTIONAL_KEY'],
    ],
    'drivers' => [
        ConfigCacheDriver::class => [
            'name' => env('SECRETS_TEST_NAME', 'first'),
        ],
        SecondFakeDriver::class => [
            'secrets' => ['REDIS_PASSWORD' => 'second-driver-password', 'ZERO' => '0'],
        ],
    ],
    'test_unserializable' => env('SECRETS_TEST_UNSERIALIZABLE', false) ? static fn () => null : null,
];
