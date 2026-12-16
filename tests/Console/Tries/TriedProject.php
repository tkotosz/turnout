<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Tries;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * A copy of the project with a tiny Behat suite (tests/Fixtures/Behat), in a folder of its own:
 * its `vendor/bin/behat` the framework's Behat, its `.env` saying where it runs.
 */
final class TriedProject
{
    private const string FIXTURE = __DIR__ . '/../../Fixtures/Behat';

    private function __construct()
    {
    }

    public static function make(string $environment = 'dev'): string
    {
        $root = sys_get_temp_dir() . '/turnout-tries-' . bin2hex(random_bytes(4));
        foreach (['behat.php', 'config/services.php', 'features/visit.feature'] as $file) {
            @mkdir(dirname("$root/$file"), 0777, true);
            copy(self::FIXTURE . "/$file", "$root/$file");
        }
        mkdir("$root/vendor/bin", 0777, true);
        $behat = var_export(dirname(__DIR__, 3) . '/vendor/bin/behat', true);
        file_put_contents("$root/vendor/bin/behat", "<?php\n\ninclude $behat;\n");
        file_put_contents("$root/.env", "APP_ENV=$environment\n");

        return $root;
    }

    public static function remove(string $root): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($root);
    }
}
