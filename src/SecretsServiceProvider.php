<?php

declare(strict_types=1);

namespace Atldays\Secrets;

use Atldays\Secrets\Commands\{CacheSecretsCommand, ClearSecretsCacheCommand, ConfigCacheCommand, GetSecretCommand, ListSecretsCommand};
use Atldays\Secrets\Data\AwsSecretManagerConfig;
use Atldays\Secrets\Drivers\AwsSecretManager;
use Atldays\Secrets\Support\{FreshConfigApplication, SecretsStore};
use Dotenv\Repository\RepositoryInterface as DotenvRepository;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\{BindingResolutionException, Container};
use Illuminate\Support\Env;
use Spatie\LaravelPackageTools\{Package, PackageServiceProvider};
use Symfony\Component\Console\Input\ArgvInput;

class SecretsServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('laravel-secrets')
            ->hasConfigFile('secrets')
            ->hasCommand(CacheSecretsCommand::class)
            ->hasCommand(ConfigCacheCommand::class)
            ->hasCommand(ClearSecretsCacheCommand::class)
            ->hasCommand(ListSecretsCommand::class)
            ->hasCommand(GetSecretCommand::class);
    }

    public function registeringPackage(): void
    {
        $this->registerAwsSecretManager();

        $this->app->singleton(SecretsStore::class, function (Container $app) {
            $config = $app->make(Config::class);
            $store = (string)$config->get('secrets.cache.store', 'file');

            return new SecretsStore(
                cache: static fn () => $app->make(CacheFactory::class)->store($store),
                key: (string)$config->get('secrets.cache.key'),
                ttl: $config->get('secrets.cache.ttl'),
            );
        });

        $this->app->singleton(DotenvRepository::class, static function (): DotenvRepository {
            return Env::getRepository();
        });

        $this->app->singleton(SecretsManager::class);
    }

    /**
     * @throws BindingResolutionException
     */
    public function packageBooted(): void
    {
        if ($this->app->bound(FreshConfigApplication::BUILDING)
            || $this->app['config']->get(FreshConfigApplication::PREPARED) === true
            || $this->isPreparingConfigCache()) {
            return;
        }

        $this->app->make(SecretsManager::class)->apply();
    }

    protected function isPreparingConfigCache(): bool
    {
        if (!$this->app->runningInConsole()) {
            return false;
        }

        // The console kernel boots providers before Symfony dispatches the command.
        $argv = $_SERVER['argv'] ?? [];
        $envOption = array_search('--env', $argv, true);
        if ($envOption !== false) {
            array_splice($argv, $envOption, 2);
        }

        return (new ArgvInput($argv))->getFirstArgument() === ConfigCacheCommand::NAME;
    }

    protected function registerAwsSecretManager(): void
    {
        $this->app->singleton(AwsSecretManagerConfig::class, function (Container $app): AwsSecretManagerConfig {
            return AwsSecretManagerConfig::fromConfig($app->make(Config::class));
        });

        $this->app->singleton(AwsSecretManager::class);
    }
}
