<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Turnout\Console\Command;
use Turnout\Console\Console;
use Turnout\Console\Guard;
use Turnout\Console\Outcome;
use Turnout\Kernel;
use Turnout\Testing\CommandLines;
use Turnout\Tests\Fixtures\Tool\OpenTunnelInput;

/** The application's guard, asked before every command. */
final class GuardTest extends TestCase
{
    private const string TOOL = __DIR__ . '/../Fixtures/Tool';

    protected function tearDown(): void
    {
        putenv('TOOL_ALLOW');
    }

    public function testACommandTheGuardRefusesNeverRuns(): void
    {
        putenv('TOOL_ALLOW=read,tunnel');

        $ran = CommandLines::run(self::tool(), ['db:drop']);

        self::assertSame(4, $ran->code);
        self::assertStringContainsString('db:drop is a write command; TOOL_ALLOW allows read,tunnel', $ran->errors);
        self::assertStringNotContainsString('Not logged in', $ran->errors, 'its pipeline never ran');
    }

    public function testACommandTheGuardLetsThroughRuns(): void
    {
        putenv('TOOL_ALLOW=read,tunnel');

        self::assertSame(0, CommandLines::run(self::tool(), ['tunnels:list'])->code);
        self::assertSame(0, CommandLines::run(self::tool(), ['tunnels:open', 'staging'])->code);
        self::assertSame(0, CommandLines::run(self::tool(), ['hello'])->code, 'no tags');
    }

    public function testTheGuardGetsTheCommandAndTheInputRead(): void
    {
        $guard = new class implements Guard {
            public ?Command $command = null;

            public ?object $input = null;

            public function refuse(Command $command, object $input): ?Outcome
            {
                $this->command = $command;
                $this->input = $input;

                return null;
            }
        };

        CommandLines::run(self::tool([Guard::class => $guard]), ['tunnels:open', 'staging']);

        self::assertSame('tunnels:open', $guard->command?->name);
        self::assertEquals(new OpenTunnelInput('staging'), $guard->input);
    }

    public function testWithoutAGuardEveryCommandRuns(): void
    {
        self::assertSame(3, CommandLines::run(self::tool([Guard::class => null]), ['db:drop'])->code);
    }

    /** @param array<string, string|object|null> $services */
    private static function tool(array $services = []): Application
    {
        return Console::standalone(Kernel::boot(self::TOOL, $services), 'Tool', '1.2.3');
    }
}
