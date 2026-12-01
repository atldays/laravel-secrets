<?php

declare(strict_types=1);

namespace Atldays\Secrets\Commands;

use Atldays\Secrets\Facades\Secrets;
use Atldays\Secrets\Support\SecretsStore;
use Illuminate\Console\Command;
use Throwable;

class ListSecretsCommand extends Command
{
    protected $signature = 'secrets:list
        {--driver= : Read from a specific driver when using --fresh}
        {--fresh : Read directly from the provider instead of the configured cache}
        {--reveal : Print full secret values}
        {--force : Allow sensitive output in production}';

    protected $description = 'List secrets from the configured cache or directly from a provider.';

    public function handle(): int
    {
        $fresh = (bool)$this->option('fresh');
        try {
            $secrets = $fresh ? Secrets::fetch($this->option('driver') ?: null) : Secrets::values();
            $source = $fresh
                ? 'the provider'
                : 'cache key [' . $this->getLaravel()->make(SecretsStore::class)->key() . ']';
        } catch (Throwable) {
            $this->components->error('Could not read secrets from the requested source.');

            return self::FAILURE;
        }

        if ($secrets === []) {
            $source = $fresh ? 'provider' : 'configured cache';

            $this->components->warn("No secrets found in {$source}.");

            return self::SUCCESS;
        }

        $revealing = (bool)$this->option('reveal');

        if ($revealing && !$this->confirmSecretsMayBeRevealed()) {
            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Showing %d secret(s) from %s.',
            count($secrets),
            $source,
        ));

        foreach ($secrets as $key => $value) {
            $this->components->twoColumnDetail(
                $key,
                $revealing ? $value : '********',
            );
        }

        return self::SUCCESS;
    }

    protected function confirmSecretsMayBeRevealed(): bool
    {
        if (!$this->getLaravel()->environment('production') || $this->option('force')) {
            return true;
        }

        $this->components->error('Revealing secrets in production requires --force.');

        return false;
    }
}
