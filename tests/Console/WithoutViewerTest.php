<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;

/**
 * `vendor/bin/turnout` in a project without the viewer (tkotosz/turnout-viewer, suggested, for
 * development): the tools run, and `view` says how to install it.
 */
final class WithoutViewerTest extends TestCase
{
    private const string PROJECT = __DIR__ . '/../Fixtures/Project';

    public function testTheToolsRun(): void
    {
        [$code, $output, $errors] = self::turnout(['map', '--no-files']);

        self::assertSame(0, $code, $errors);
        self::assertStringContainsString("GET /hello/{name}  SayHello\n", $output);
    }

    public function testOneCommandShowsItsMapWithoutRunningOrLoadingTheViewer(): void
    {
        [$code, $output, $errors] = self::turnout(['hello:greet', '--pipeline']);
        self::assertSame(0, $code, $errors);
        self::assertSame('', $errors);
        self::assertSame(self::turnout(['map', 'hello:greet', '--no-files'])[1], $output);
        self::assertStringContainsString('Greetings ✗TooFew', $output);
    }

    public function testNoExampleRunsAreSaidSo(): void
    {
        [$code, $output, $errors] = self::turnout(['runs', '--examples']);

        self::assertSame(0, $code, $errors);
        self::assertSame(
            "No example runs kept: TURNOUT_EXAMPLES=1 vendor/bin/behat keeps them in var/examples/.\n",
            $output,
        );
    }

    public function testViewSaysHowToInstallTheViewer(): void
    {
        [$code, , $errors] = self::turnout(['view']);

        self::assertSame(1, $code);
        self::assertStringContainsString(
            'composer require --dev tkotosz/turnout-viewer',
            (string) preg_replace('/\s+/', ' ', $errors),
        );
    }

    /**
     * bin/turnout run in the project's folder, the viewer's classes not found.
     *
     * @param list<string> $arguments
     * @return array{int, string, string} the exit code, the output and the error output
     */
    private static function turnout(array $arguments): array
    {
        $process = proc_open(
            [
                PHP_BINARY,
                '-d',
                'auto_prepend_file=' . __DIR__ . '/../Fixtures/without-viewer.php',
                dirname(__DIR__, 2) . '/bin/turnout',
                ...$arguments,
            ],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            self::PROJECT,
        );
        self::assertIsResource($process);
        fclose($pipes[0]);
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $output, $errors];
    }
}
