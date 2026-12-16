<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Scratchpad;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * A copy of the shell's project (tests/Fixtures/Shell), in a folder of its own: its
 * `vendor/bin/turnout` the framework's, as Composer's proxy runs it, its `.env` saying where it
 * runs, and its development container keeping every run in `var/traces`.
 */
final class ScratchedProject
{
    private const string FIXTURE = __DIR__ . '/../../Fixtures/Shell';

    private function __construct()
    {
    }

    public static function make(string $environment = 'dev'): string
    {
        $root = sys_get_temp_dir() . '/turnout-scratch-' . bin2hex(random_bytes(4));
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(self::FIXTURE, FilesystemIterator::SKIP_DOTS),
        );
        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $copy = $root . substr($file->getPathname(), strlen(self::FIXTURE));
            @mkdir(dirname($copy), 0777, true);
            copy($file->getPathname(), $copy);
        }
        file_put_contents("$root/config/services.php", <<<'PHP'
            <?php

            declare(strict_types=1);

            use Turnout\Tests\Fixtures\Shell\App\Visits;
            use Turnout\Trace\Keep;
            use Turnout\Trace\Traces;

            return [
                Visits::class => static fn (): Visits => new Visits(['ada' => 2]),
                Traces::class => new Traces(
                    dirname(__DIR__) . '/var/traces',
                    Keep::Every,
                    values: true,
                    root: dirname(__DIR__),
                ),
            ];
            PHP);
        mkdir("$root/vendor/bin", 0777, true);
        $framework = dirname(__DIR__, 3);
        file_put_contents("$root/vendor/bin/turnout", sprintf(
            "<?php\n\n\$GLOBALS['_composer_autoload_path'] = %s;\n\ninclude %s;\n",
            var_export("$framework/vendor/autoload.php", true),
            var_export("$framework/bin/turnout", true),
        ));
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
