<?php

declare(strict_types=1);

namespace Atldays\Secrets\Support;

use RuntimeException;

final class ConfigCacheWriter
{
    public function write(string $destination, array $config): void
    {
        $temporary = dirname($destination) . '/.secrets-config-' . bin2hex(random_bytes(16));
        $mask = umask(0077);

        try {
            $file = @fopen($temporary, 'xb');
        } finally {
            umask($mask);
        }

        if ($file === false) {
            throw new RuntimeException('Could not create a temporary configuration cache.');
        }

        try {
            try {
                $stat = @fstat($file);

                if ($stat === false || ($stat['mode'] & 0777) !== 0600) {
                    throw new RuntimeException('The temporary configuration cache is not private.');
                }

                $contents = '<?php return ' . var_export($config, true) . ';' . PHP_EOL;

                if (@fwrite($file, $contents) !== strlen($contents) || !@fflush($file)) {
                    throw new RuntimeException('Could not write the temporary configuration cache.');
                }
            } finally {
                $closed = @fclose($file);
            }

            if (!$closed) {
                throw new RuntimeException('Could not close the temporary configuration cache.');
            }

            // Laravel loads its normal config cache using require.
            if (!is_array(require $temporary)) {
                throw new RuntimeException('Laravel could not load the temporary configuration cache.');
            }

            if (!@rename($temporary, $destination)) {
                throw new RuntimeException('Could not replace the configuration cache.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
