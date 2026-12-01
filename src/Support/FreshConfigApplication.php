<?php

declare(strict_types=1);

namespace Atldays\Secrets\Support;

use Closure;
use Illuminate\Container\Container;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application as ApplicationContract;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\{HandleExceptions, LoadEnvironmentVariables};
use Illuminate\Support\Facades\Facade;
use RuntimeException;

final class FreshConfigApplication
{
    public const BUILDING = 'secrets.building_config_cache';

    public const PREPARED = 'secrets.config_cache_prepared';

    private const CACHE_PATH = 'APP_CONFIG_CACHE';

    public function run(Application $application, Closure $prepare): int
    {
        $container = Container::getInstance();
        $facadeApplication = Facade::getFacadeApplication();

        try {
            $fresh = require $application->bootstrapPath('app.php');
            $fresh->useStoragePath($application->storagePath());
            $fresh->instance(self::BUILDING, true);

            return $prepare($fresh, $this->bootstrap($fresh));
        } finally {
            Container::setInstance($container);
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($facadeApplication);
        }
    }

    private function bootstrap(Application $app): string
    {
        $app->instance(LoadEnvironmentVariables::class, new class() extends LoadEnvironmentVariables
        {
            public function bootstrap(ApplicationContract $app)
            {
                // Read the environment even if the destination cache already exists.
                // Let the command catch a dotenv parse failure without printing its contents.
                $this->checkForSpecificEnvironmentFile($app);
                $this->createDotenv($app)->safeLoad();
            }
        });

        // The enclosing Artisan process already installed PHP's error handlers.
        $app->instance(HandleExceptions::class, new class()
        {
            public function bootstrap(): void {}
        });

        $destination = null;
        $restore = null;
        $app->afterLoadingEnvironment(function () use ($app, &$destination, &$restore): void {
            $destination = $app->getCachedConfigPath();
            $restore = $this->bypassCache($app);
        });

        try {
            $app->make(Kernel::class)->bootstrap();
        } finally {
            if ($restore !== null) {
                $restore();
            }
        }

        return $destination ?? throw new RuntimeException('Laravel did not load the application environment.');
    }

    private function bypassCache(Application $app): Closure
    {
        $key = self::CACHE_PATH;
        $process = getenv($key);
        $server = $_SERVER[$key] ?? null;
        $environment = $_ENV[$key] ?? null;
        $unusedPath = $app->bootstrapPath('cache/.secrets-bootstrap-' . bin2hex(random_bytes(16)));

        // Laravel checks this path during config loading and provider registration.
        if (!putenv($key . '=' . $unusedPath)) {
            throw new RuntimeException('Could not bypass the previous configuration cache.');
        }

        $_SERVER[$key] = $_ENV[$key] = $unusedPath;

        return static function () use ($key, $process, $server, $environment): void {
            putenv($process === false ? $key : $key . '=' . $process);
            if ($server === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $server;
            }

            if ($environment === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $environment;
            }
        };
    }
}
