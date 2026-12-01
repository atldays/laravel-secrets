<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Fakes\{ConfigCacheDriver, SecondFakeDriver};

class ConfigCacheCommandTest extends TestCase
{
    private const ENV_SECRET = 'fixture-fake-secret';

    private string $directory;

    private string $cache;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir() . '/laravel-secrets-test-' . bin2hex(random_bytes(8));
        $this->cache = $this->directory . '/bootstrap/cache/config.php';

        $files = new Filesystem;
        $files->copyDirectory(dirname(__DIR__) . '/Fixtures/config-cache', $this->directory);
        $files->ensureDirectoryExists(dirname($this->cache));
        $files->ensureDirectoryExists($this->directory . '/storage/logs');
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_it_prepares_config_offline_and_the_next_process_only_reads_the_laravel_cache(): void
    {
        $this->assertFileDoesNotExist($this->cache);
        $process = $this->build();

        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        $this->assertStringContainsString('Optional secret is missing or empty: OPTIONAL_KEY', $process->getOutput());
        $this->assertSame(0600, fileperms($this->cache) & 0777);
        $this->assertStringNotContainsString('fixture-unused-provider-value', file_get_contents($this->cache));
        $this->assertFileDoesNotExist($this->directory . '/.env');

        $config = require $this->cache;
        $this->assertSame('  first-password  ', $config['database']['redis']['default']['password']);
        $this->assertSame('0', $config['app']['secret_zero']);
        $this->assertSame('fixture-fallback-key', $config['app']['key']);
        $this->assertSame('throw', $config['secrets']['failure_mode']);

        $probe = $this->artisan(['fixture:probe']);
        $this->assertSame(0, $probe->getExitCode(), $probe->getOutput() . $probe->getErrorOutput());
        $this->assertSame(['first'], file($this->directory . '/storage/provider-calls', FILE_IGNORE_NEW_LINES));
        $this->assertFileDoesNotExist($this->directory . '/storage/external-service-calls');
        $this->assertSame([], $this->temporaryFiles());
    }

    public function test_it_reloads_the_environment_and_mappings_when_the_custom_cache_already_exists(): void
    {
        $destination = $this->directory . '/config-cache.php';
        $environment = ['APP_CONFIG_CACHE' => $destination];
        $process = $this->build(environment: $environment);
        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        $this->assertFileDoesNotExist($this->cache);
        $this->assertSame('  first-password  ', (require $destination)['database']['redis']['default']['password']);

        $dotenv = <<<'ENV'
            SECRETS_TEST_NAME=rotated
            SECRETS_TEST_PATH=database.redis.default.rotated_password
            SECRETS_TEST_REQUIRED_KEY=ROTATED_PASSWORD
            ENV;
        file_put_contents($this->directory . '/.env', $dotenv . PHP_EOL);

        $process = $this->build(environment: $environment);
        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        $this->assertStringContainsString('Optional secret is missing or empty: OPTIONAL_KEY', $process->getOutput());
        $config = require $destination;
        $this->assertSame('fixture-redis-fallback', $config['database']['redis']['default']['password']);
        $this->assertSame('rotated-password', $config['database']['redis']['default']['rotated_password']);
        $this->assertSame('fixture-fallback-key', $config['app']['key']);
        $this->assertSame($dotenv . PHP_EOL, file_get_contents($this->directory . '/.env'));
        $this->assertSame(['first', 'rotated'], file($this->directory . '/storage/provider-calls', FILE_IGNORE_NEW_LINES));
        $this->assertSame([], $this->temporaryFiles($destination));
    }

    public function test_it_uses_all_drivers_in_order_by_default_and_can_select_one(): void
    {
        $process = $this->artisan(['secrets:config-cache', '--no-interaction']);
        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        $this->assertSame('second-driver-password', (require $this->cache)['database']['redis']['default']['password']);

        unlink($this->directory . '/storage/provider-calls');
        $process = $this->build(SecondFakeDriver::class);
        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        $this->assertFileDoesNotExist($this->directory . '/storage/provider-calls');
    }

    public function test_laravel_rejects_an_invalid_environment_file_before_the_first_cache_build(): void
    {
        file_put_contents($this->directory . '/.env', 'SECRETS_TEST_NAME=' . self::ENV_SECRET . ' with unquoted whitespace' . PHP_EOL);

        $process = $this->build();

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString('The environment file is invalid', $process->getErrorOutput());
        $this->assertFileDoesNotExist($this->cache);
        $this->assertFileDoesNotExist($this->directory . '/storage/provider-calls');
        $this->assertSame([], $this->temporaryFiles());
    }

    public function test_it_redacts_an_invalid_environment_file_error_when_refreshing_the_cache(): void
    {
        $process = $this->build();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        $previous = file_get_contents($this->cache);
        file_put_contents($this->directory . '/.env', 'SECRETS_TEST_NAME=' . self::ENV_SECRET . ' with unquoted whitespace' . PHP_EOL);

        $process = $this->build();

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString('Could not load fresh Laravel configuration', $process->getOutput());
        $this->assertStringNotContainsString(self::ENV_SECRET, $process->getOutput() . $process->getErrorOutput());
        $log = $this->directory . '/storage/logs/laravel.log';
        $this->assertStringNotContainsString(self::ENV_SECRET, is_file($log) ? file_get_contents($log) : '');
        $this->assertSame(['first'], file($this->directory . '/storage/provider-calls', FILE_IGNORE_NEW_LINES));
        $this->assertSame($previous, file_get_contents($this->cache));
        $this->assertSame([], $this->temporaryFiles());
    }

    #[DataProvider('failedBuilds')]
    public function test_it_preserves_the_previous_cache_on_failure(array $environment, string $message): void
    {
        $process = $this->build();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        $previous = file_get_contents($this->cache);

        $process = $this->build(environment: $environment);

        $this->assertSame(1, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        $this->assertStringContainsString($message, $process->getOutput());
        $this->assertSame($previous, file_get_contents($this->cache));
        $this->assertSame([], $this->temporaryFiles());
    }

    public static function failedBuilds(): array
    {
        return [
            'provider error' => [['SECRETS_TEST_NAME' => 'throw'], 'Could not fetch secrets'],
            'missing required key' => [['SECRETS_TEST_NAME' => 'missing'], 'Required secret is missing or empty: REDIS_PASSWORD'],
            'empty required key' => [['SECRETS_TEST_NAME' => 'return-empty'], 'Required secret is missing or empty: REDIS_PASSWORD'],
            'whitespace-only required key' => [['SECRETS_TEST_NAME' => 'return-whitespace'], 'Required secret is missing or empty: REDIS_PASSWORD'],
            'unloadable temporary file' => [['SECRETS_TEST_UNSERIALIZABLE' => 'true'], 'Could not write the Laravel configuration cache'],
        ];
    }

    public function test_it_preserves_the_previous_cache_when_it_cannot_open_the_temporary_file(): void
    {
        $process = $this->build();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        $previous = file_get_contents($this->cache);
        $directory = dirname($this->cache);
        chmod($directory, 0500);

        try {
            clearstatcache();
            if (is_writable($directory)) {
                $this->markTestSkipped('This runner can write in directories without owner write permission.');
            }

            $process = $this->build();
            $this->assertSame(1, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
            $this->assertStringContainsString('Could not write the Laravel configuration cache', $process->getOutput());
            $this->assertSame($previous, file_get_contents($this->cache));
            $this->assertSame([], $this->temporaryFiles());
        } finally {
            chmod($directory, 0700);
        }
    }

    #[DataProvider('providerFailures')]
    public function test_it_keeps_the_original_driver_exception_out_of_output_and_logs(
        string $command,
        string $name,
        array $flags,
    ): void {
        $process = $this->artisan(
            [$command, '--no-interaction', '--driver=' . ConfigCacheDriver::class, ...$flags],
            [
                'SECRETS_TEST_NAME' => $name,
                'SECRETS_TEST_STORE' => 'array',
                'SECRETS_TEST_FORBID_SERVICES' => '0',
            ],
        );

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString('Could not fetch', $process->getOutput());
        $this->assertStringNotContainsString(ConfigCacheDriver::EXCEPTION_SECRET, $process->getOutput());
        $this->assertStringNotContainsString(ConfigCacheDriver::EXCEPTION_SECRET, $process->getErrorOutput());

        $log = $this->directory . '/storage/logs/laravel.log';
        $this->assertStringNotContainsString(ConfigCacheDriver::EXCEPTION_SECRET, is_file($log) ? file_get_contents($log) : '');
    }

    public static function providerFailures(): array
    {
        return [
            ['secrets:config-cache', 'throw', []],
            ['secrets:config-cache', 'throw', ['-vvv']],
            ['secrets:config-cache', 'throw-constructor', ['-vvv']],
            ['secrets:cache', 'throw', []],
            ['secrets:cache', 'throw', ['-vvv']],
            ['secrets:cache', 'throw-constructor', ['-vvv']],
        ];
    }

    private function build(string $driver = ConfigCacheDriver::class, array $environment = []): Process
    {
        return $this->artisan(['secrets:config-cache', '--no-interaction', '--driver=' . $driver], $environment);
    }

    private function artisan(array $arguments, array $environment = []): Process
    {
        $process = new Process(
            [PHP_BINARY, 'artisan.php', ...$arguments],
            $this->directory,
            array_replace([
                'APP_CONFIG_CACHE' => false,
                'APP_ENV' => 'testing',
                'SECRETS_TEST_AUTOLOAD' => dirname(__DIR__, 2) . '/vendor/autoload.php',
                'SECRETS_TEST_FORBID_SERVICES' => '1',
            ], $environment),
        );
        $process->run();

        return $process;
    }

    private function temporaryFiles(?string $destination = null): array
    {
        return glob(dirname($destination ?? $this->cache) . '/.secrets-*');
    }
}
