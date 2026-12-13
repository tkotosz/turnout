<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandCompletionTester;
use Turnout\Console\Command;
use Turnout\Console\Console;
use Turnout\Console\InputClass;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Console\PipelineCommand;
use Turnout\Console\Table;
use Turnout\Console\Tone;
use Turnout\Kernel;
use Turnout\Pipeline\Pipeline;
use Turnout\Testing\CommandLines;

/** `--format`: for a person, the table drawn; for a program, only the data on the output. */
final class FormatTest extends TestCase
{
    private const string TOOL = __DIR__ . '/../Fixtures/Tool';

    public function testTextDrawsTheTableAndWritesNotesOnTheErrorOutput(): void
    {
        $ran = CommandLines::run(self::tool(), ['tunnels:list']);

        self::assertSame(0, $ran->code);
        self::assertStringContainsString('kind       port    alive', $ran->output);
        self::assertStringContainsString('rabbitmq   15672   false', $ran->output);
        self::assertStringContainsString('[NOTE] 2 tunnels', $ran->errors);
    }

    public function testJsonWritesOnlyTheRowsKeepingTheirTypes(): void
    {
        $ran = CommandLines::run(self::tool(), ['tunnels:list', '--format', 'json']);

        self::assertSame(0, $ran->code);
        self::assertSame(
            [
                ['kind' => 'proxy', 'port' => 1080, 'alive' => true],
                ['kind' => 'rabbitmq', 'port' => 15672, 'alive' => false],
            ],
            json_decode($ran->output, true, flags: JSON_THROW_ON_ERROR),
        );
        self::assertStringContainsString('[NOTE] 2 tunnels', $ran->errors);
    }

    public function testJsonIsPrettyEndingWithALineBreak(): void
    {
        $ran = CommandLines::run(
            self::console(Outcome::table(new Table(['path', 'name', 'ratio'], [['a/b', 'Éva', 1.0]]))),
            ['data', '--format', 'json'],
        );

        self::assertSame(
            "[\n    {\n        \"path\": \"a/b\",\n        \"name\": \"Éva\",\n        \"ratio\": 1.0\n    }\n]\n",
            $ran->output,
        );
    }

    public function testEveryMessageGoesToTheErrorOutputBesideTheData(): void
    {
        $ran = CommandLines::run(
            self::console(
                Outcome::table(new Table(['n'], []))->with(Tone::Note, 'first')->with(Tone::Warning, 'second'),
            ),
            ['data', '--format', 'csv'],
        );

        self::assertSame("n\n", $ran->output);
        self::assertStringContainsString('[NOTE] first', $ran->errors);
        self::assertStringContainsString('[WARNING] second', $ran->errors);
    }

    public function testTheFormatsAreSuggestedForCompletion(): void
    {
        $command = new PipelineCommand(
            new Command('data', 'Data'),
            Pipeline::for(NoInput::class)->pipe(static fn (NoInput $input): Outcome => Outcome::text('x')),
            InputClass::of(NoInput::class),
        );

        self::assertSame(['text', 'csv', 'json'], new CommandCompletionTester($command)->complete(['--format=']));
    }

    public function testCsvWritesAHeaderRowThenARowEach(): void
    {
        $ran = CommandLines::run(self::tool(), ['tunnels:list', '--format=csv']);

        self::assertSame("kind,port,alive\nproxy,1080,true\nrabbitmq,15672,false\n", $ran->output);
    }

    public function testCsvQuotesWhatNeedsIt(): void
    {
        $ran = CommandLines::run(self::console(Outcome::table(new Table(['name', 'note'], [
            ['Lovelace, Ada', 'said "hello"'],
            ['grace', null],
            ["two\nlines", "a\rreturn"],
        ]))), ['data', '--format', 'csv']);

        self::assertSame(
            "name,note\n\"Lovelace, Ada\",\"said \"\"hello\"\"\"\ngrace,\n\"two\nlines\",\"a\rreturn\"\n",
            $ran->output,
        );
    }

    public function testWithoutATableTheTextLinesAreTheData(): void
    {
        self::assertSame(
            ['hello', 'world'],
            json_decode(CommandLines::run(self::tool(), ['hello', '--format', 'json'])->output, true),
        );
        self::assertSame("hello\nworld\n", CommandLines::run(self::tool(), ['hello', '--format', 'csv'])->output);
    }

    public function testTheTextLinesOfEveryMessageAreTheData(): void
    {
        $ran = CommandLines::run(
            self::console(Outcome::text('ada')->with(Tone::Note, 'aside')->with(Tone::Text, 'grace')),
            ['data', '--format', 'json'],
        );

        self::assertSame(['ada', 'grace'], json_decode($ran->output, true));
    }

    public function testBesideATableTextLinesGoToTheErrorOutput(): void
    {
        $ran = CommandLines::run(
            self::console(Outcome::table(new Table(['n'], [[1]]))->with(Tone::Text, 'one row')),
            ['data', '--format', 'json'],
        );

        self::assertSame([['n' => 1]], json_decode($ran->output, true));
        self::assertStringContainsString('one row', $ran->errors);
    }

    public function testWithNoDataTheOutputStaysEmptyAndEveryMessageGoesToTheErrorOutput(): void
    {
        $opened = CommandLines::run(self::tool(), ['tunnels:open', 'staging', '--format', 'json']);
        $failed = CommandLines::run(self::tool(), ['db:drop', '--format', 'json']);

        self::assertSame(['', 0], [$opened->output, $opened->code]);
        self::assertStringContainsString('[OK] Opened staging', $opened->errors);
        self::assertSame(['', 3], [$failed->output, $failed->code]);
        self::assertStringContainsString('[ERROR] Not logged in', $failed->errors);
    }

    public function testAFormatNotKnownIsAUsageError(): void
    {
        $ran = CommandLines::run(self::tool(), ['hello', '--format', 'xml']);

        self::assertSame(2, $ran->code);
        self::assertSame('', $ran->output);
        self::assertStringContainsString('format: text, csv or json', $ran->errors);
    }

    public function testAnInputWithAFormatOptionOfItsOwnIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            'own:format: --format is an option every command has (text, csv or json); '
                . "name the input's option otherwise",
        );

        new PipelineCommand(
            new Command('own:format', 'Own format'),
            Pipeline::for(OwnFormat::class)->pipe(static fn (OwnFormat $input): Outcome => Outcome::text('x')),
            InputClass::of(OwnFormat::class),
        );
    }

    private static function tool(): Application
    {
        return Console::standalone(Kernel::boot(self::TOOL), 'Tool', '1.2.3');
    }

    /** A console with one command, `data`, giving the outcome. */
    private static function console(Outcome $outcome): Application
    {
        $console = new Application();
        $console->addCommand(new PipelineCommand(
            new Command('data', 'Data'),
            Pipeline::for(NoInput::class)->pipe(static fn (NoInput $input): Outcome => $outcome),
            InputClass::of(NoInput::class),
        ));

        return $console;
    }
}
