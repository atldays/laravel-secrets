<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;

require getenv('SECRETS_TEST_AUTOLOAD');

$app = require __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$input = new ArgvInput;

if ($input->getFirstArgument() === 'fixture:probe') {
    $kernel->bootstrap();

    exit($app['config']->get('database.redis.default.password') === '  first-password  ' ? 0 : 1);
}

$status = $kernel->handle($input, new ConsoleOutput);
$kernel->terminate($input, $status);

exit($status);
