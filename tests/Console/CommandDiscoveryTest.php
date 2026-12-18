<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use Turnout\Console\Console;
use Turnout\Kernel;
use Turnout\Testing\CommandLines;

final class CommandDiscoveryTest extends TestCase
{
    private const string TOOL = __DIR__ . '/../Fixtures/Tool';
    private const string HEADING = 'Exploring application commands:';

    public function testTheListAndGeneralHelpExplainInspectionAndExecution(): void
    {
        $app = Console::standalone(Kernel::boot(self::TOOL), 'Tool', '1', documentation: 'https://example.org/tool/');
        foreach ([[], ['list'], ['help'], ['--help'], ['-h'], ['list', '--help'], ['help', 'list']] as $args) {
            $result = CommandLines::run($app, $args);
            self::assertSame(0, $result->code, $result->errors);
            self::assertStringContainsString("\n\n" . self::HEADING, $result->output);
            self::assertSame(1, substr_count($result->output, self::HEADING), implode(' ', $args));
            self::assertStringContainsString('<command> --help      Show arguments and options', $result->output);
            self::assertStringContainsString(
                '<command> --pipeline  Inspect steps and error handlers without running the command',
                $result->output,
            );
            self::assertStringContainsString(
                '<command> --steps     Run the command and show step timings on standard error',
                $result->output,
            );
            self::assertStringContainsString("Documentation: https://example.org/tool/\n", $result->output);
        }
    }

    public function testTheGuideUsesTheLauncherAndNeedsNoDocumentationUrl(): void
    {
        $result = CommandLines::process([PHP_BINARY, self::TOOL . '/bin/tool'], sys_get_temp_dir());
        self::assertSame(0, $result->code, $result->errors);
        self::assertStringStartsWith("Tool @version@\n\n" . self::HEADING, $result->output);
        self::assertStringContainsString('bin/tool <command> --pipeline', $result->output);
        self::assertStringNotContainsString('Documentation:', $result->output);
        self::assertMatchesRegularExpression('/Exploring .*Available commands:/s', $result->output);
    }

    public function testRawAndStructuredOutputAndIndividualCommandsStayFocused(): void
    {
        $app = Console::standalone(Kernel::boot(self::TOOL), 'Tool', '1');
        $cases = [
            ['list', '--raw'], ['help', '--raw'], ['help', 'hello'], ['hello', '--help'],
            ['list', '--format=json'], ['help', '--format=json'], ['help', '--format=xml'],
            ['list', '--format=md'], ['hello'], ['tunnels:list', '--format=csv'],
        ];
        foreach ($cases as $args) {
            $result = CommandLines::run($app, $args);
            self::assertSame(0, $result->code, $result->errors);
            self::assertStringNotContainsString(self::HEADING, $result->output . $result->errors);
        }
    }

    public function testTheProjectConsoleOnlyAdvertisesOptionsWhenItHasApplicationCommands(): void
    {
        $autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
        $project = Console::application(self::TOOL, $autoload);
        $tools = Console::application(__DIR__, $autoload);
        foreach ([['list'], ['help']] as $args) {
            $result = CommandLines::run($project, $args);
            self::assertStringContainsString(self::HEADING, $result->output);
            self::assertStringContainsString('Documentation: https://turnout.readthedocs.io/', $result->output);
            self::assertStringNotContainsString(self::HEADING, CommandLines::run($tools, $args)->output);
        }
    }
}
