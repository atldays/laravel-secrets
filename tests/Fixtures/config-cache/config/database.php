<?php

declare(strict_types=1);

return [
    'default' => 'fixture',
    'connections' => ['fixture' => ['driver' => 'fixture-forbidden']],
    'redis' => [
        'client' => 'fixture-forbidden',
        'default' => [
            'password' => 'fixture-redis-fallback',
            'rotated_password' => 'fixture-rotation-fallback',
        ],
    ],
];
