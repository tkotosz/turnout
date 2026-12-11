<?php

declare(strict_types=1);

namespace Turnout\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Turnout\Tests\Docs\Snippets;

/**
 * Every ```php block of the documentation is a complete file that runs, prints what the ```text
 * block after it shows, and that PHPStan accepts at level max with Turnout's extension; a block
 * showing an error says so (`// PHPStan: <part of the message>`). A block marked as a copy of a
 * file of the example application (docs/example/, tested on its own) is that file, as it is.
 */
final class DocsTest extends TestCase
{
    /** @var array<string, list<string>>|null PHPStan's messages by file, analysed once */
    private static ?array $reported = null;

    /** whether this run has written the blocks (once: a file from an earlier run may be stale) */
    private static bool $written = false;

    /** @return iterable<string, array{string, string, ?string}> each block: its file, its code, the output it shows */
    public static function blocks(): iterable
    {
        foreach (Snippets::all() as $snippet) {
            if ($snippet['copyOf'] === null) {
                yield $snippet['name'] => [$snippet['name'], $snippet['code'], $snippet['output']];
            }
        }
    }

    /** @return iterable<string, array{string, string}> each copy of a file of the example application: the file, the block */
    public static function copies(): iterable
    {
        foreach (Snippets::all() as $snippet) {
            if ($snippet['copyOf'] !== null) {
                yield $snippet['name'] => [$snippet['copyOf'], $snippet['code']];
            }
        }
    }

    #[DataProvider('copies')]
    public function testTheBlockIsTheExampleFileAsItIs(string $file, string $code): void
    {
        self::assertStringStartsWith('docs/example/', $file, 'a copy is of a file of the example application');
        self::assertFileExists(dirname(__DIR__) . "/$file");
        self::assertSame(
            file_get_contents(dirname(__DIR__) . "/$file"),
            $code,
            "the block is $file as it is: composer docs:sync copies it",
        );
    }

    #[DataProvider('blocks')]
    public function testTheBlockRunsAndPHPStanAcceptsIt(string $name, string $code, ?string $output): void
    {
        self::assertStringStartsWith("<?php\n", $code, 'a block is a complete file');
        $file = self::file($name);

        $process = proc_open([PHP_BINARY, $file], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__));
        self::assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        $exit = proc_close($process);

        self::assertSame([0, ''], [$exit, $stderr], "$name runs: $stdout");
        if ($output !== null) {
            self::assertSame(trim($output), trim($stdout), "$name prints what the docs show");
        }
        $expected = preg_match('#^\s*// PHPStan: (.+)$#m', $code, $match) === 1 ? $match[1] : null;
        $reported = self::reported()[realpath($file)] ?? [];
        if ($expected === null) {
            self::assertSame([], $reported, "PHPStan accepts $name");
        } else {
            self::assertNotEmpty(
                array_filter($reported, static fn (string $message): bool => str_contains($message, $expected)),
                "PHPStan reports on $name: $expected; it reported: " . implode(' / ', $reported),
            );
        }
    }

    /** The block as a file, written with the others. */
    private static function file(string $name): string
    {
        if (!self::$written) {
            Snippets::write();
            self::$written = true;
        }

        return dirname(__DIR__) . '/' . Snippets::FOLDER . "/$name.php";
    }

    /** @return array<string, list<string>> */
    private static function reported(): array
    {
        if (self::$reported !== null) {
            return self::$reported;
        }
        $root = dirname(__DIR__);
        Snippets::write();
        self::$written = true;
        $command = sprintf(
            'cd %1$s && vendor/bin/phpstan clear-result-cache -c tests/docs.neon >/dev/null 2>&1; '
            . 'vendor/bin/phpstan analyse --no-progress --error-format=json -c tests/docs.neon %2$s 2>/dev/null',
            escapeshellarg($root),
            escapeshellarg(Snippets::FOLDER),
        );
        $output = json_decode((string) shell_exec($command), true);
        self::assertIsArray($output, 'PHPStan ran');
        self::assertSame([], $output['errors'] ?? null, 'PHPStan itself had no errors');
        self::assertIsArray($output['files']);
        $reported = [];
        foreach ($output['files'] as $file => $result) {
            self::assertIsArray($result);
            self::assertIsArray($result['messages']);
            $reported[(string) $file] = array_values(array_map(
                static fn (mixed $m): string => is_array($m) && is_string($m['message'] ?? null) ? $m['message'] : '',
                $result['messages'],
            ));
        }

        return self::$reported = $reported;
    }
}
