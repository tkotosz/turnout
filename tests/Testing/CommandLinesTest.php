<?php

declare(strict_types=1);

namespace Turnout\Tests\Testing;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Turnout\Console\Command;
use Turnout\Console\InputClass;
use Turnout\Console\Outcome;
use Turnout\Console\PipelineCommand;
use Turnout\Console\Tone;
use Turnout\Pipeline\Pipeline;
use Turnout\Testing\CommandLineResult;
use Turnout\Testing\CommandLines;

/** A command line run as it is typed: in the test's process, or as a process of its own. */
final class CommandLinesTest extends TestCase
{
    public function testTheOutputsAreKeptApart(): void
    {
        $ran = CommandLines::run(self::console(), ['greet', 'ada']);

        self::assertSame([0, "ada\n"], [$ran->code, $ran->output]);
        self::assertStringContainsString('[NOTE] greeted', $ran->errors);
        self::assertStringNotContainsString("\e[", $ran->errors, 'no colors');
    }

    public function testNothingIsAskedWithoutAnswers(): void
    {
        $ran = CommandLines::run(self::console(), ['greet']);

        self::assertSame(1, $ran->code);
        self::assertStringContainsString('Not enough arguments (missing: "name")', $ran->errors);
    }

    public function testEachQuestionTakesTheNextAnswer(): void
    {
        $ran = CommandLines::run(self::console(), ['greet'], ['grace']);

        self::assertSame(0, $ran->code);
        self::assertStringContainsString('Who?', $ran->output);
        self::assertStringEndsWith("grace\n", $ran->output);
    }

    public function testAnswersAreALineEach(): void
    {
        $ran = CommandLines::run(self::twoQuestions(), ['pair'], ['ada', 'grace']);

        self::assertStringEndsWith("ada & grace\n", $ran->output);
    }

    public function testAQuietRunLeavesTheNextOneAsItIs(): void
    {
        $quiet = CommandLines::run(self::console(), ['greet', 'ada', '-q']);
        $next = CommandLines::run(self::console(), ['greet', 'ada']);

        self::assertStringNotContainsString('[NOTE]', $quiet->errors);
        self::assertStringContainsString('[NOTE] greeted', $next->errors);
    }

    public function testOptionsAreReadAsTheShellGivesThem(): void
    {
        $apart = CommandLines::run(self::console(), ['greet', 'ada', '--format', 'json']);
        $joined = CommandLines::run(self::console(), ['greet', '--format=json', 'ada']);

        self::assertSame(['ada'], json_decode($apart->output, true));
        self::assertSame(['ada'], json_decode($joined->output, true));
    }

    public function testAProcessRunsInTheFolderWithTheVariablesGiven(): void
    {
        $folder = sys_get_temp_dir();

        $ran = CommandLines::process(
            ['php', '-r', 'echo getcwd(), "|", getenv("TURNOUT_GREETING"); fwrite(STDERR, "aside"); exit(3);'],
            $folder,
            ['TURNOUT_GREETING' => 'hello'],
        );

        self::assertEquals(new CommandLineResult(3, realpath($folder) . '|hello', 'aside'), $ran);
    }

    public function testAProcessInheritsTheTestsVariables(): void
    {
        putenv('TURNOUT_INHERITED=yes');
        try {
            $ran = CommandLines::process(['php', '-r', 'echo getenv("TURNOUT_INHERITED");']);
        } finally {
            putenv('TURNOUT_INHERITED');
        }

        self::assertSame('yes', $ran->output);
    }

    public function testAProcessWritingMuchOnBothOutputsDoesNotHang(): void
    {
        $ran = CommandLines::process([
            'php',
            '-r',
            'for ($i = 0; $i < 2000; $i++) { echo str_repeat("o", 100), "\n"; '
                . 'fwrite(STDERR, str_repeat("e", 100) . "\n"); }',
        ]);

        self::assertSame([0, 202000, 202000], [$ran->code, strlen($ran->output), strlen($ran->errors)]);
    }

    private static function twoQuestions(): Application
    {
        $console = new Application();
        $console->addCommand(new PipelineCommand(
            new Command('pair', 'Pairs'),
            Pipeline::for(AskedPair::class)->pipe(
                static fn (AskedPair $pair): Outcome => Outcome::text("$pair->first & $pair->second"),
            ),
            InputClass::of(AskedPair::class),
        ));

        return $console;
    }

    private static function console(): Application
    {
        $console = new Application();
        $console->addCommand(new PipelineCommand(
            new Command('greet', 'Greets'),
            Pipeline::for(Asked::class)->pipe(
                static fn (Asked $asked): Outcome => Outcome::text($asked->name)->with(Tone::Note, 'greeted'),
            ),
            InputClass::of(Asked::class),
        ));

        return $console;
    }
}
