<?php

declare(strict_types=1);

namespace Atldays\Secrets\Commands;

use Atldays\Secrets\SecretsManager;
use Atldays\Secrets\Support\SecretsStore;
use Illuminate\Console\Command;
use Throwable;

class CacheSecretsCommand extends Command
{
    protected $signature = 'secrets:cache
        {--driver= : Fetch secrets from a specific driver}';

    protected $description = 'Fetch secrets from the provider and store them in the configured cache.';

    public function handle(): int
    {
        try {
            $manager = $this->getLaravel()->make(SecretsManager::class);
            $store = $this->getLaravel()->make(SecretsStore::class);
            $payload = $manager->cache($this->option('driver') ?: null);
        } catch (Throwable) {
            $this->components->error('Could not fetch or store secrets from the configured provider.');

            return self::FAILURE;
        }

        $count = count($payload->secrets);

        $this->components->info("Cached {$count} secret(s) using cache key [{$store->key()}].");

        return self::SUCCESS;
    }
}
