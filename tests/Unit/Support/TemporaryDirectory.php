<?php

declare(strict_types=1);

namespace Pollora\HexaBlock\Plugin\Tests\Unit\Support;

/**
 * A directory of the system's temporary folder, filled by a test and removed after it.
 */
final readonly class TemporaryDirectory
{
    public string $path;

    public function __construct()
    {
        $this->path = sys_get_temp_dir().'/hexablock-unit-'.bin2hex(random_bytes(6));
        mkdir($this->path, 0777, true);
    }

    /** Writes a file, creating its folders; returns its path. */
    public function write(string $file, string $contents): string
    {
        $path = $this->path.'/'.$file;

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        file_put_contents($path, $contents);

        return $path;
    }

    public function remove(): void
    {
        self::delete($this->path);
    }

    private static function delete(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }

        if (! is_dir($path)) {
            return;
        }

        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
            self::delete($path.'/'.$entry);
        }

        rmdir($path);
    }
}
