<?php

declare(strict_types=1);

namespace Atldays\Secrets\Commands;

use Atldays\Secrets\SecretsManager;
use Atldays\Secrets\Support\{ConfigCacheWriter, FreshConfigApplication};
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Foundation\Application;
use RuntimeException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

class ConfigCacheCommand extends Command
{
    public const NAME = 'secrets:config-cache';

    protected $signature = self::NAME . '
        {--driver= : Fetch secrets from a specific driver}';

    protected $description = 'Fetch and validate secrets, then write the Laravel configuration cache.';

    public function handle(): int
    {
        $stage = 'load fresh Laravel configuration';

        try {
            $status = (new FreshConfigApplication)->run(
                $this->getLaravel(),
                function (Application $app, string $destination) use (&$stage): int {
                    $stage = 'fetch secrets from the configured provider';
                    $secrets = $app->make(SecretsManager::class)->fetch($this->option('driver') ?: null);

                    $stage = 'validate and apply the configured secrets';
                    $config = $app->make(Config::class);
                    if (!$this->applySecrets($config, $secrets)) {
                        return self::FAILURE;
                    }

                    $stage = 'write the Laravel configuration cache';
                    $app->make(ConfigCacheWriter::class)->write($destination, $config->all());

                    return self::SUCCESS;
                },
            );
        } catch (Throwable) {
            $this->components->error("Could not {$stage}.");

            return self::FAILURE;
        }

        if ($status === self::SUCCESS) {
            $this->components->info('Laravel configuration cached successfully.');
        }

        return $status;
    }

    private function applySecrets(Config $config, array $secrets): bool
    {
        $missingRequired = $this->missingKeys($config->get('secrets.validation.required', []), $secrets);
        $missingOptional = $this->missingKeys($config->get('secrets.validation.optional', []), $secrets);

        foreach ($missingRequired as $key) {
            $this->components->error('Required secret is missing or empty: ' . OutputFormatter::escape($key));
        }

        if ($missingRequired !== []) {
            return false;
        }

        foreach ($missingOptional as $key) {
            $this->components->warn('Optional secret is missing or empty: ' . OutputFormatter::escape($key));
            unset($secrets[$key]);
        }

        foreach ($config->get('secrets.config_variables', []) as $path => $key) {
            if (is_string($secrets[$key] ?? null)) {
                $config->set($path, $secrets[$key]);
            }
        }

        $config->set(FreshConfigApplication::PREPARED, true);

        return true;
    }

    private function missingKeys(array $keys, array $secrets): array
    {
        $missing = [];
        foreach (array_unique($keys, SORT_REGULAR) as $key) {
            if (!is_string($key) || $key === '') {
                throw new RuntimeException('Secret validation requires non-empty key names.');
            }

            $value = $secrets[$key] ?? null;
            if (!is_string($value) || trim($value) === '') {
                $missing[] = $key;
            }
        }

        return $missing;
    }
}
