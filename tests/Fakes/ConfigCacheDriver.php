<?php

declare(strict_types=1);

namespace Tests\Fakes;

use Atldays\Secrets\Contracts\Driver;
use Illuminate\Contracts\Config\Repository as Config;
use RuntimeException;

class ConfigCacheDriver implements Driver
{
    public const EXCEPTION_SECRET = 'fixture-sensitive-exception-text';

    private string $name;

    public function __construct(Config $config)
    {
        $this->name = $config->get('secrets.drivers.' . self::class . '.name');
        if ($this->name === 'throw-constructor') {
            throw new RuntimeException(self::EXCEPTION_SECRET);
        }
    }

    public function fetch(): array
    {
        file_put_contents(storage_path('provider-calls'), $this->name . PHP_EOL, FILE_APPEND);

        return match ($this->name) {
            'first' => [
                'REDIS_PASSWORD' => '  first-password  ',
                'OPTIONAL_KEY' => " \t ",
                'ZERO' => '0',
                'NOT_MAPPED' => 'fixture-unused-provider-value',
            ],
            'rotated' => [
                'ROTATED_PASSWORD' => 'rotated-password',
                'ZERO' => '0',
            ],
            'return-empty' => ['REDIS_PASSWORD' => '', 'ZERO' => '0'],
            'return-whitespace' => ['REDIS_PASSWORD' => '   ', 'ZERO' => '0'],
            'missing' => ['ZERO' => '0'],
            default => throw new RuntimeException(self::EXCEPTION_SECRET),
        };
    }
}
