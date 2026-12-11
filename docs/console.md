# Console commands

An application's console commands are pipelines, like its HTTP application. A command takes an
input object read from the command line, runs steps on it (the same use cases an endpoint runs),
and gives back an `Outcome`: what to print, and the exit code. Every error on the way is answered
with an `Outcome`, the way an HTTP application answers every error with a response.

The framework uses [Symfony Console](https://symfony.com/doc/current/components/console.html) for
the command line: it reads what was typed, and writes help, the command list, shell completion and
usage errors. `vendor/bin/turnout` lists the framework's tools (`serve`, `view`, `export`) and,
run in a project's folder, the application's commands:

```sh
vendor/bin/turnout list                       # every command
vendor/bin/turnout help hello:greet           # one command's arguments and options
vendor/bin/turnout hello:greet ada --times 2
```

## A command

A command is three parts:
- **an input class**: its constructor's parameters are the arguments and options;
- **a class making the pipeline**, marked `#[Command(name, description)]`;
- **an entry in the application's list of commands**.

Here they are in one file, run through Symfony's console without a project:

```php
<?php

declare(strict_types=1);

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Console\Command;
use Turnout\Console\InputClass;
use Turnout\Console\Outcome;
use Turnout\Console\PipelineCommand;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Pipeline;

require 'vendor/autoload.php';

final readonly class GreetInput
{
    public function __construct(
        #[Argument('Who to greet')] public string $name,
        #[Option('How many times')] public int $times = 1,
    ) {
    }
}

final readonly class TooFew implements DomainError
{
    #[NoThrow]
    public function __construct(public int $times)
    {
    }
}

#[Command('hello:greet', 'Greets someone')]
final readonly class GreetCommand
{
    /** @return Pipeline<GreetInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(GreetInput::class, 'Greet command')
            ->pipe(static fn (GreetInput $in): Outcome|TooFew => $in->times < 1
                ? new TooFew($in->times)
                : Outcome::text(...array_fill(0, $in->times, "Hello, $in->name!")))
            ->pipeError(static fn (TooFew $e): Outcome => Outcome::invalid(['times' => "at least 1, not $e->times"]))
            ->pipeError(new SomethingBroke());
    }
}

$console = new Application();
$console->setAutoExit(false);
$console->addCommand(new PipelineCommand(Command::of(GreetCommand::class), new GreetCommand()(), InputClass::of(GreetInput::class)));

$output = new BufferedOutput();
echo 'exit ', $console->run(new StringInput('hello:greet ada --times 2'), $output), "\n", $output->fetch();
foreach (['hello:greet ada --times 0', 'hello:greet ada --times many', 'hello:greet'] as $typed) {
    echo "$typed: exit ", $console->run(new StringInput($typed), new BufferedOutput()), "\n";
}
```

```text
exit 0
Hello, ada!
Hello, ada!
hello:greet ada --times 0: exit 2
hello:greet ada --times many: exit 2
hello:greet: exit 1
```

In a terminal, the problems go to the error output, as blocks:

```{code-block} text
$ vendor/bin/turnout hello:greet ada --times 0

 [ERROR] times: at least 1, not 0

$ vendor/bin/turnout hello:greet ada --times many

  --times: The value given is not a valid integer.

hello:greet [--times TIMES] [--] <name>
```

The last line in the example's output comes from Symfony: a required argument missing (`Not
enough arguments (missing: "name")`) is its own usage error, and it exits with 1.

In a project, the application lists its commands in a class implementing `Commands`, which
`config/services.php` names:

```{code-block} php
:caption: src/Presentation/Cli/Cli.php

<?php

declare(strict_types=1);

namespace App\Presentation\Cli;

use Turnout\Console\Commands;

final readonly class Cli implements Commands
{
    public function commands(): array
    {
        return [GreetCommand::class];
    }
}
```

```{code-block} php
:caption: config/services.php

return [
    Application::class => Api::class,
    Commands::class => Cli::class,
];
```

The container makes each command's class and the classes its pipeline names, as it does for the
application (see [A project](projects.md#classes-named-made-by-the-container)). A command is made
only when it runs: `list` reads only the `#[Command]` attributes. A command's name has a group
(`users:sign-up`). The names of the framework's tools and Symfony's own (`help`, `list`,
`completion`) are taken, and a command using one is refused.

`#[Command]` is Turnout's attribute, not Symfony's `#[AsCommand]`. On a class, `#[AsCommand]` means
"Symfony calls this class's `__invoke()` with the arguments", while a Turnout command's class makes
a pipeline.

## The input

The input class's constructor parameters are promoted, each marked with Symfony's `#[Argument]` or
`#[Option]`. The attribute gives the description, and optionally the name and an option's
shortcut. The rest comes from the parameter:

| Parameter | On the command line |
|---|---|
| `string $name` | a required argument, `<name>` |
| `int $quantity = 1` | an optional argument, `[<quantity>]` |
| `array $files` | an argument taking the rest of the words |
| `bool $dryRun = false` | a flag, `--dry-run` (the name in kebab case) |
| `int $limit = 10` | an option taking a value, `--limit 20` |
| `?Size $size = null` | an option whose values (a backed enum's) are suggested for completion |
| `array $role = []` | an option given again for each value, `--role admin --role dev` |

An option has a default, and a flag's default is false. A parameter a command line cannot give (one
not marked, a flag as an argument, a union) is refused when the command is made, with its name.

The object is built with [Valinor](https://valinor.cuyz.io/), which reads the text as the types ask.
A command with no arguments and no options takes `NoInput`.

A value that cannot be read as its type (`--times many` for an `int`) is a usage error. It exits
with 2 and lists the problems by name, never repeating the value given (it may be a secret).

### Asking for what was not typed

An argument may be asked for when it was not typed. Beside its `#[Argument]` goes Symfony's
`#[Ask]`, or `#[AskChoice]` for a choice:

```{code-block} php
final readonly class SignUpInput
{
    public function __construct(
        #[Argument('Their email address')] #[Ask('Their email address?')] public string $email,
        #[Argument('Their password')] #[Ask('Their password?', hidden: true)] public string $password,
        #[Argument('Their plan')] #[AskChoice('Which plan?')] public Plan $plan,
    ) {
    }
}
```

The questions are asked before the pipeline runs, so the pipeline gets the same input object
either way. An answer is taken as if it had been typed. An answer its type cannot take (`many` for
an `int`) is asked again, the problem said, unless the attribute has a validator of its own.
`hidden: true` keeps a password off the screen and out of the shell's history.

A choice offers the attribute's choices, or a backed enum's cases (`[pro] Pro`, the value the
answer). For an `array` argument, `#[Ask]` asks again until the answer is empty, and `#[AskChoice]`
takes several, separated by commas.

Nothing is asked with `--no-interaction` (`-n`), or when no one is at the terminal: a required
argument not typed is then Symfony's usage error, `Not enough arguments`. An option is never asked
for, and a question that cannot be asked (on an option, a choice with no choices) is refused when
the command is made.

## Progress and questions during the run

A step that needs something while it works yields effects (the library's "Steps that yield
effects"): it reports how far it is, or asks a question that depends on what it found. A command
answers them on the terminal.

**Progress** needs nothing from the command. Every command draws a step's `Progress` reports as a
progress bar on the error output, its label as the message:

```text
 Deleting 4200/10000 [===========>----------------]  42%
```

**Questions** are answered by the command's class, which implements `AnswersQuestions`. It gets a
`Terminal` and gives an answer for each question its steps ask:

```{code-block} php
#[Command('users:delete-matching', 'Delete the users whose name starts with a prefix')]
final readonly class DeleteMatchingCommand implements AnswersQuestions
{
    public function answers(Terminal $terminal): array
    {
        return [
            Answer::to(ConfirmDeletion::class, static function (ConfirmDeletion $q) use ($terminal): ?bool {
                $terminal->listing($q->names);

                return $terminal->confirm(sprintf('Delete these %d users?', count($q->names)));
            }),
        ];
    }

    /** @return Pipeline<DeleteMatchingInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DeleteMatchingInput::class, 'Delete matching users command')
            ->pipe(ToPattern::class)
            ->pipe(DeleteMatchingUsers::class)
            ->pipe(DeletedThem::class)
            ->pipeError(NeedsYes::class)                // DeletionNotConfirmed → Outcome::invalid(...)
            ->pipeError(SomethingBroke::class);
    }
}
```

- **`Terminal`** shows what a question is about (`writeln()`, `listing()`) and asks: `confirm()`,
  `choose()`, `ask()`, `secret()`. Each gives `null` when nobody can answer: the command was run
  with `--no-interaction` (`-n`).
- **`--yes` (`-y`)**: a command answering questions has it. `confirm()` then gives `true` without
  asking. It answers yes/no questions only: a choice or a text with no one at the terminal stays
  unanswered.
- **No answer** is the step's own domain error (`DeletionNotConfirmed`). The command answers it
  like any error, usually saying to pass `--yes` with `Outcome::invalid(...)` (exit code 2). Scripts
  and agents pass `--yes`, or get that answer.
- The command's answers come first: one for `Progress` replaces the progress bar.

A step yielding effects without `#[Effects]` never runs. A command whose last step is one ends with
an error saying so, and `SomethingBroke` adds the library's hint when the step after it broke on the
generator.

## Stopping with Ctrl+C

A command whose steps yield reports can be stopped cleanly: following a log until Ctrl+C, or an
import cut off halfway. The step asks for the answer to its reports and ends when it is `Stop` (the
library's "Stopping a step"):

```{code-block} php
/** @return \Generator<int, LogLine|Waiting, mixed, Followed> */
#[Effects]
public function __invoke(OpenTails $tails): \Generator
{
    $lines = 0;
    while ($tails->open()) {
        foreach ($tails->read(timeout: 1.0) as $line) {
            ++$lines;
            if ((yield from Ask::for(new LogLine($line->node, $line->text))) instanceof Stop) {
                return $tails->close(new Followed($lines, stopped: true));
            }
        }
        if ((yield from Ask::for(new Waiting())) instanceof Stop) {
            return $tails->close(new Followed($lines, stopped: true));
        }
    }

    return new Followed($lines, stopped: false);
}
```

The command writes each line as it comes, in its answer for the report, on the standard output:

```{code-block} php
public function answers(Terminal $terminal): array
{
    return [
        Answer::to(LogLine::class, static function (LogLine $l) use ($terminal): null {
            $terminal->writeln("[$l->node] $l->line");

            return null;
        }),
    ];
}
```

- **The first Ctrl+C** asks the run to stop. `Stopping… (Ctrl+C again to end at once)` is
  written on the error output, and from then on every report is answered `Stop`, after the
  command's own answer for it ran. The step closes what it opened and gives its value, the
  handlers answer as in any run, the outcome is written and the run is kept as a trace.
- **Questions after it** are not answered: the `Terminal` gives `null`, even with `--yes`. Ctrl+C
  at a prompt is no answer, never the prompt's default.
- **The exit code is 130** (as `tail -f`), whatever the outcome says: a script can tell a run
  stopped halfway from one that finished.
- **The second Ctrl+C** ends the process at once, with 130: for a step that cannot stop early,
  or one stuck.
- **A command whose steps yield no report** ends at once on the first Ctrl+C, as any program.
  So does every command when PHP has no `pcntl` extension (on Windows).

Write the summary with `Tone::Note`, on the error output, so `> file` keeps only the lines:
`Outcome::text()->with(Tone::Note, "Stopped after $followed->lines lines")`.

## The outcome

| Made with | Written | Exit code |
|---|---|---|
| `Outcome::text(...$lines)` | plain lines, on the output | 0 |
| `Outcome::success(...$lines)` | an `[OK]` block, on the output | 0 |
| `Outcome::failure(...$lines)` | an `[ERROR]` block, on the error output | 1 |
| `Outcome::invalid($problems)` | an `[ERROR]` block of `field: problem` lines, on the error output | 2 |

`->with(Tone::Warning, 'the list is cut at 100')` adds a message after the others: `Tone::Note`
(a `[NOTE]` block) and `Tone::Warning` go to the error output. A run stopped by Ctrl+C exits with
130 (`Outcome::INTERRUPTED`). The lines are
written as they are: a `<` in a name is not taken for markup.

`SomethingBroke` is a command's last handler, the counterpart of `ServerError`. It answers a
`BrokenPipe` (an exception a step threw) with a failure that says where and what:
`Something broke in SaveAccount: the database is not there`. The person typing the command runs
the application, so they are told what an HTTP client is not.

## Seeing the steps

Every command has a `--steps` option: the pipeline's steps written as they run, on the error output,
so the output stays as it is. A step is written when it is done, with how it ended and how long it
took; a nested pipeline is a heading, its steps under it:

```text
$ vendor/bin/turnout users:sign-up grace ada@example.com 'correct horse' --terms --steps
✓ ToNewUser  0.1 ms
Sign up
  validate all
    ✓ CheckName  0.0 ms
    ✓ CheckEmail  0.0 ms
    ✓ CheckPassword  0.0 ms
    ✓ CheckConfirmation  0.0 ms
    ✓ CheckTerms  0.0 ms
  ✓ NewAccount  0.0 ms
  ✗ SaveAccount → UserAlreadyExists  0.0 ms
  Note a conflict (answers the error)
    ✓ LogConflict  0.0 ms
✓ AnswerEmailTaken (answers the error)  0.1 ms

 [ERROR] ada@example.com is taken.
```

`✗` is a step that gave a domain error, `!` one that threw. A construct (`each`, `all`, `choose`)
adds no heading of its own: it is the one step of the pipeline made for it, whose name says it
(`each Save a user`), and the steps it runs are under that. The names are the ones the viewer
shows: the name given to a step, else its class. `--steps` is an option of its own, so `-v` and the
other verbosity levels keep the meaning Symfony gives them.

## Testing it

A command's pipeline is tested on input objects, like a use case. Its steps are made by the
container, with `Pipelines` (`$pipelines->resolve(GreetCommand::class)`; see
[Testing an application](testing.md#port-tests)), or built by hand:

```{code-block} php
self::assertEquals(Outcome::text('Hello, ada!'), new GreetCommand()()->run(new GreetInput('ada')));
```

End to end, a test boots the project and runs the command line with Symfony's `ApplicationTester`.
The services given to `boot()` go over the project's, as for requests:

```{code-block} php
$console = new Application();
$console->setAutoExit(false);
$console->addCommands(Kernel::boot(dirname(__DIR__))->commands());
$tester = new ApplicationTester($console);

self::assertSame(0, $tester->run(['command' => 'hello:greet', 'name' => 'ada']));
self::assertSame("Hello, ada!\n", $tester->getDisplay());
```

## Runs

When the services define `Traces`, a command's runs are kept like requests: under the pipeline's
name, labeled with the command's name, with the input object as data and secrets masked by name (a
`password` option). A question its steps asked is kept with its answer, and the last progress
of each step. `vendor/bin/turnout view` shows each command's pipeline beside the application,
and replays its runs (see [Tracing](tracing.md)).
