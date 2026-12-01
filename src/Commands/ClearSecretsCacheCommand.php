<?php

declare(strict_types=1);

namespace Atldays\Secrets\Commands;

use Atldays\Secrets\SecretsManager;
use Atldays\Secrets\Support\SecretsStore;
use Illuminate\Console\Command;
use Throwable;

class ClearSecretsCacheCommand extends Command
{
    protected $signature = 'secrets:clear';

    protected $description = 'Delete the secrets entry from the configured cache.';

    public function handle(): int
    {
        try {
            $manager = $this->getLaravel()->make(SecretsManager::class);
            $store = $this->getLaravel()->make(SecretsStore::class);
            $cleared = $manager->clear();
        } catch (Throwable) {
            $this->components->error('Could not clear the configured secrets cache.');

            return self::FAILURE;
        }

        if (!$cleared) {
            $this->components->warn("No cached secrets found for key [{$store->key()}].");

            return self::SUCCESS;
        }

        $this->components->info("Cleared cached secrets for key [{$store->key()}].");

        return self::SUCCESS;
    }
}
