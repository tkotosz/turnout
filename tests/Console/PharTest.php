<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Turnout\Testing\CommandLineResult;
use Turnout\Testing\CommandLines;

/**
 * A command-line application built into a phar with Box, and run from it: the tool fixture
 * (tests/Fixtures/Tool) as a project of its own, the framework taken from this checkout. Needs Box
 * (`box` on the PATH, or BOX naming it) and Composer reaching Packagist; skipped without Box. Run
 * with `vendor/bin/phpunit --group phar`; CI's "Phar" job does.
 */
#[Group('phar')]
final class PharTest extends TestCase
{
    private const string FRAMEWORK = __DIR__ . '/../..';

    private const string TOOL = __DIR__ . '/../Fixtures/Tool';

    private static string $phar = '';

    private static string $work = '';

    public static function setUpBeforeClass(): void
    {
        $box = self::box();
        if ($box === null) {
            return;
        }
        self::$work = sys_get_temp_dir() . '/turnout-phar-' . bin2hex(random_bytes(4));
        $framework = self::$work . '/framework';
        $project = self::$work . '/project';
        // the framework as Composer installs it: its source and composer.json, not its vendor
        self::copy(self::FRAMEWORK . '/src', "$framework/src");
        copy(self::FRAMEWORK . '/composer.json', "$framework/composer.json");
        self::copy(self::TOOL . '/config', "$project/config");
        self::copy(self::TOOL . '/bin', "$project/bin");
        copy(self::TOOL . '/box.json', "$project/box.json");
        foreach (glob(self::TOOL . '/*.php') ?: [] as $class) {
            self::copy($class, "$project/src/" . basename($class));
        }
        file_put_contents("$project/composer.json", json_encode([
            'name' => 'turnout/phar-test',
            'type' => 'project',
            'require' => ['tkotosz/turnout' => '*@dev', 'nyholm/psr7' => '^1.8'],
            'repositories' => [['type' => 'path', 'url' => $framework, 'options' => ['symlink' => false]]],
            'autoload' => ['psr-4' => ['Turnout\\Tests\\Fixtures\\Tool\\' => 'src/']],
            'config' => ['allow-plugins' => ['php-http/discovery' => false]],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        self::mustRun(['composer', 'install', '--no-dev', '--no-interaction', '--no-progress'], $project);
        self::mustRun([...$box, 'compile', '--no-interaction', '--working-dir', $project], $project);
        self::$phar = "$project/tool.phar";
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$work !== '') {
            self::remove(self::$work);
        }
    }

    protected function setUp(): void
    {
        if (self::$phar === '') {
            self::markTestSkipped(
                'No Box: put box on the PATH, or name it with BOX (https://github.com/box-project/box)',
            );
        }
    }

    public function testItRunsWithItsNameAndVersionFromAnotherFolderWritingNothing(): void
    {
        $folder = self::emptyFolder('run');
        $home = self::emptyFolder('home');

        $version = self::phar(['--version'], $folder, $home);
        $listed = self::phar(['list'], $folder, $home);
        $data = self::phar(['tunnels:list', '--format', 'json'], $folder, $home);
        $inspection = self::phar(['tunnels:open', '--pipeline'], $folder, $home);
        self::assertSame(0, $inspection->code, $inspection->errors);
        self::assertStringStartsWith("tunnels:open  OpenTunnel\n", $inspection->output);
        $failed = self::phar(['db:drop'], $folder, $home);

        self::assertSame([0, "Tool 1.2.3\n"], [$version->code, $version->output], $version->errors);
        self::assertStringContainsString('tunnels:list  The open tunnels [read]', $listed->output);
        self::assertSame(
            [
                ['kind' => 'proxy', 'port' => 1080, 'alive' => true],
                ['kind' => 'rabbitmq', 'port' => 15672, 'alive' => false],
            ],
            json_decode($data->output, true),
            $data->errors,
        );
        self::assertSame(3, $failed->code);
        self::assertSame([], self::files($folder), 'nothing written where it ran');
        self::assertSame([], self::files($home), 'nor in the home folder');
    }

    public function testItsGuardWorksInThePhar(): void
    {
        $ran = self::phar(
            ['db:drop'],
            self::emptyFolder('guard'),
            self::emptyFolder('guard-home'),
            ['TOOL_ALLOW' => 'read'],
        );

        self::assertSame(4, $ran->code);
        self::assertStringContainsString('db:drop is a write command', $ran->errors);
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     */
    private static function phar(
        array $arguments,
        string $folder,
        string $home,
        array $environment = [],
    ): CommandLineResult {
        return CommandLines::process(
            [PHP_BINARY, self::$phar, ...$arguments],
            $folder,
            ['HOME' => $home, ...$environment],
        );
    }

    /** @return list<string>|null the command running Box, or null when there is none */
    private static function box(): ?array
    {
        $named = getenv('BOX');
        if (is_string($named) && $named !== '') {
            return str_ends_with($named, '.phar') ? [PHP_BINARY, $named] : [$named];
        }
        $found = trim((string) shell_exec('command -v box 2>/dev/null'));

        return $found === '' ? null : [$found];
    }

    /** @param non-empty-list<string> $command */
    private static function mustRun(array $command, string $folder): void
    {
        $ran = CommandLines::process($command, $folder);
        if ($ran->code !== 0) {
            throw new RuntimeException(implode(' ', $command) . " failed ($ran->code):\n$ran->output\n$ran->errors");
        }
    }

    private static function emptyFolder(string $name): string
    {
        $folder = self::$work . "/$name";
        mkdir($folder, 0777, true);

        return $folder;
    }

    /** @return list<string> */
    private static function files(string $folder): array
    {
        return array_values(array_diff(scandir($folder) ?: [], ['.', '..']));
    }

    private static function copy(string $from, string $to): void
    {
        if (is_file($from)) {
            @mkdir(dirname($to), 0777, true);
            copy($from, $to);

            return;
        }
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS));
        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            self::copy($file->getPathname(), $to . substr($file->getPathname(), strlen($from)));
        }
    }

    private static function remove(string $folder): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($folder);
    }
}
