<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Turnout\Console\Commands;
use Turnout\Console\Console;
use Turnout\Kernel;
use Turnout\Testing\CommandLines;

/** A command-line application of its own: its name, its version, only its commands. */
final class StandaloneTest extends TestCase
{
    private const string TOOL = __DIR__ . '/../Fixtures/Tool';

    public function testItHasItsNameAndVersion(): void
    {
        $ran = CommandLines::run(self::tool(), ['--version']);

        self::assertSame(0, $ran->code);
        self::assertSame("Tool 1.2.3\n", $ran->output);
    }

    public function testItListsOnlyItsCommandsWithTheirTags(): void
    {
        $listed = CommandLines::run(self::tool(), ['list'])->output;

        self::assertStringContainsString('tunnels:list  The open tunnels [read]', $listed);
        self::assertStringContainsString('db:drop       Drops the database [write]', $listed);
        self::assertStringContainsString('hello         Says hello', $listed, 'no tags, no brackets');
        foreach (['serve', 'view', 'export', 'map'] as $tool) {
            self::assertStringNotContainsString("  $tool ", $listed, "the turnout tool's $tool is not the tool's");
        }
        self::assertStringContainsString('completion', $listed, "Symfony's own stay");
    }

    public function testInspectionNeedsNoArgumentsAndDoesNotRunEvenWithArguments(): void
    {
        $tool = self::tool();
        $expected = "tunnels:open  OpenTunnel\n  OpenTunnelInput → Outcome ⚡\n  answered: BrokenPipe→Something broke\n";
        $after = CommandLines::run($tool, ['tunnels:open', '--pipeline'], ['unused']);
        $before = CommandLines::run($tool, ['--pipeline', 'tunnels:open', 'production', '--steps']);
        foreach ([$after, $before] as $inspection) {
            self::assertSame(0, $inspection->code);
            self::assertSame($expected, $inspection->output);
            self::assertSame('', $inspection->errors);
        }
        $help = CommandLines::run($tool, ['tunnels:open', '--help']);
        self::assertStringContainsString('--pipeline', $help->output);
        self::assertStringContainsString('Show the pipeline without running the command', $help->output);
    }

    public function testAfterTheSeparatorPipelineIsAnArgument(): void
    {
        $run = CommandLines::run(self::tool(), ['tunnels:open', '--', '--pipeline']);
        self::assertSame(0, $run->code);
        self::assertStringContainsString('Opened --pipeline', $run->errors . $run->output);
    }

    public function testTheOptionalMapOnlyShowsTheApplicationsCommands(): void
    {
        $tool = Console::standalone(Kernel::boot(self::TOOL), 'Tool', '1.2.3', map: true);
        $all = CommandLines::run($tool, ['map']);
        self::assertSame(0, $all->code, $all->errors);
        $blocks = [];
        foreach (['tunnels:list', 'tunnels:open', 'db:drop', 'hello'] as $name) {
            $blocks[] = CommandLines::run($tool, [$name, '--pipeline'])->output;
        }
        self::assertSame(implode("\n", $blocks), $all->output);
        self::assertSame($blocks[0] . "\n" . $blocks[1], CommandLines::run($tool, ['map', 'TUNNELS:'])->output);
        self::assertSame($blocks[1], CommandLines::run($tool, ['map', 'OpenTunnel'])->output);
        self::assertSame("No matching commands.\n", CommandLines::run($tool, ['map', 'missing'])->output);
        $help = CommandLines::run($tool, ['map', '--help'])->output;
        self::assertStringContainsString('Only commands whose name, pipeline or class contains this text', $help);
        self::assertStringNotContainsString('--pipelines', $help);
        self::assertNotSame(0, CommandLines::run($tool, ['map', '--pipelines', 'file.php'])->code);
    }

    public function testHelpShowsTheTags(): void
    {
        self::assertStringContainsString(
            'Opens a tunnel [tunnel]',
            CommandLines::run(self::tool(), ['help', 'tunnels:open'])->output,
        );
    }

    public function testACommandTakingSymfonysNameIsRefused(): void
    {
        $kernel = Kernel::boot(self::TOOL, [Commands::class => new class implements Commands {
            public function commands(): array
            {
                return [Help::class];
            }
        }]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The console command help: the name is taken');

        Console::standalone($kernel, 'Tool', '1.0.0');
    }

    public function testItRunsFromAnyFolder(): void
    {
        $ran = CommandLines::process(['php', self::TOOL . '/bin/tool', 'hello'], sys_get_temp_dir());

        self::assertSame(0, $ran->code, $ran->errors);
        self::assertSame("hello\nworld\n", $ran->output);
    }

    private static function tool(): Application
    {
        return Console::standalone(Kernel::boot(self::TOOL), 'Tool', '1.2.3');
    }
}
