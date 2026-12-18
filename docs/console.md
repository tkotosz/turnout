# Console commands

An application's console commands are pipelines, like its HTTP application. A command takes an
input object read from the command line, runs steps on it (the same use cases an endpoint runs),
and gives back an `Outcome`: what to print, and the exit code. Every error on the way is answered
with an `Outcome`, the way an HTTP application answers every error with a response.

The framework uses [Symfony Console](https://symfony.com/doc/current/components/console.html) for
the command line: it reads what was typed, and writes help, the command list, shell completion and
usage errors. `vendor/bin/turnout` lists the framework's tools (`serve`, `view`, `export`, `map`,
`runs`, `run`, `shell`, `plan`) and, run in a project's folder, the application's commands:

```sh
vendor/bin/turnout list                       # every command
vendor/bin/turnout help users:create          # one command's arguments and options
vendor/bin/turnout users:create ada ada@example.com
```

An application whose only face is a command line has a binary of its own instead, with its name
and version, shipped as a phar if it likes: see [Command-line applications](command-line-apps.md).

## A command

A command is three parts:
- **an input class**: its constructor's parameters are the arguments and options;
- **a class making the pipeline**, marked `#[Command(name, description)]`;
- **an entry in the application's list of commands**.

In the example application, `users:create <name> <email>` creates a user from the command line,
with the same use case `POST /users` runs: one use case, two ways in. The input class says what
the command line gives:

```{literalinclude} example/src/Presentation/Cli/CreateUser/CreateUserInput.php
:language: php
:caption: src/Presentation/Cli/CreateUser/CreateUserInput.php
```

The command's pipeline does what the endpoint does, in the terminal's terms: it makes the use
case's command of the input, runs the use case, and turns its value and each of its errors into an
`Outcome`:

```{literalinclude} example/src/Presentation/Cli/CreateUser/CreateUserCommand.php
:language: php
:caption: src/Presentation/Cli/CreateUser/CreateUserCommand.php
```

- `ToNewUser` makes the use case's command, as `MapRequest` does for the endpoint.
- `SayCreated` is the 201's counterpart: an `[OK]` block, exit code 0.
- `ReportProblems` is the 422's: every problem by field, exit code 2.
- `ReportNameTaken` is the 409's: an `[ERROR]` block, exit code 1.
- `SomethingBroke` answers an exception, as `ServerError` does over HTTP; the type `never` says
  nothing is left.

```{literalinclude} example/src/Presentation/Cli/CreateUser/ReportProblems.php
:language: php
:caption: src/Presentation/Cli/CreateUser/ReportProblems.php
```

The application lists its commands in a class implementing `Commands`, which `config/services.php`
names (`Commands::class => Cli::class`, beside `Application::class => Api::class`):

```{literalinclude} example/src/Presentation/Cli/Cli.php
:language: php
:caption: src/Presentation/Cli/Cli.php
```

In a terminal:

```{code-block} text
$ vendor/bin/turnout users:create ada ada@example.com

 [OK] Created ada (ada@example.com).

$ vendor/bin/turnout users:create a nope

 [ERROR] name: at least 2 characters
         email: an email address, with an @

$ vendor/bin/turnout users:create ada

  Not enough arguments (missing: "email").

users:create [--pipeline] [--steps] [--format FORMAT] [--] <name> <email>
```

The problems go to the error output. A required argument missing is Symfony's own usage error,
and it exits with 1.

The container makes each command's class and the classes its pipeline names, as it does for the
application (see [A project](projects.md#classes-named-made-by-the-container)). A command is made
only when it runs: `list` reads only the `#[Command]` attributes. A command's name has a group
(`users:create`). The names of the framework's tools and Symfony's own (`help`, `list`,
`completion`) are taken, and a command using one is refused.

`#[Command]` is Turnout's attribute, not Symfony's `#[AsCommand]`. On a class, `#[AsCommand]` means
"Symfony calls this class's `__invoke()` with the arguments", while a Turnout command's class makes
a pipeline.

## Tags and a guard

A command can say what kind of command it is, in the application's terms: `tags` on `#[Command]`,
strings or cases of a backed enum of its own. `list` and `help` show them after the description:

```{code-block} php
#[Command('db:query', 'Runs one read-only statement', tags: [Kind::Read])]
final readonly class QueryCommand
```

```text
$ vendor/bin/turnout list
  db:query      Runs one read-only statement [read]
  db:purge      Purges a cache [write]
```

A rule every command follows goes in one **guard**: a class implementing `Guard`, named in the
services (`Guard::class => AllowedKinds::class`). Before any command's pipeline runs, on the input
already read, it is asked `refuse($command, $input)`: null runs the command; an `Outcome` is written
instead, and its code is the exit code. The pipeline never runs, and no run is kept. Here an agent
may run only the kinds `ALLOW` names:

```{code-block} php
final readonly class AllowedKinds implements Guard
{
    public function refuse(Command $command, object $input): ?Outcome
    {
        $allowed = explode(',', getenv('ALLOW') ?: 'read,tunnel,write');
        foreach (Kind::cases() as $kind) {
            if ($command->has($kind) && !in_array($kind->value, $allowed, true)) {
                return Outcome::failure("$command->name is a $kind->value command, and ALLOW leaves it out")
                    ->exitingWith(Exit::REFUSED);
            }
        }

        return null;
    }
}
```

`$command` is the `#[Command]`: its `name`, `description` and `tags`, and `has($tag)`. An
application with several rules composes them in its guard.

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
not marked, a flag as an argument, a union) is refused when the command is made, with its name. So
is a name already taken on every command line: `--pipeline`, `--steps` and `--format` (the framework's), and
Symfony's application's argument `command`, its options (`--help`, `--quiet`, `--verbose`,
`--no-interaction`, …) and their shortcuts (`-h`, `-q`, `-v`, `-n`, …).

The object is built with [Valinor](https://valinor.cuyz.io/), which reads the text as the types ask.
A command with no arguments and no options takes `NoInput`.

A value that cannot be read as its type (`--limit many` for an `int`) is a usage error. It exits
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

Nothing is asked with `--no-interaction` (`-n`), or when the standard input is not a terminal (an
agent, cron, the end of a pipe): a required argument not typed is then Symfony's usage error,
`Not enough arguments`. An option is never asked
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
`Terminal` and the command's input object, and gives an answer for each question its steps ask.
The example's `users:remove` runs the use case whose step asks to confirm
([Responses](responses.md#questions-a-step-asks) shows the same question answered from a request):

```{literalinclude} example/src/Presentation/Cli/RemoveUsers/RemoveUsersCommand.php
:language: php
:caption: src/Presentation/Cli/RemoveUsers/RemoveUsersCommand.php
:start-at: '/**'
```

```text
$ vendor/bin/turnout users:remove a

 * ada
 * alan

 Remove these 2 users? (yes/no) [no]:
 > yes

 [OK] Removed ada, alan.
```

- **`Terminal`** shows what a question is about (`listing()`) and asks: `confirm()`, `choose()`,
  `ask()`, `secret()`, on the error output, so `--format json` keeps only the data on the standard
  output. `writeln()` writes on the standard output (a command's data, such as a log it follows),
  with `--quiet` too, as an outcome's data.
- **Nobody to answer**: each question gives `null` when the command was run with
  `--no-interaction` (`-n`), when the standard input is not a terminal (an agent, cron, the end of
  a pipe: nothing is asked and the prompt's default is not taken), or after Ctrl+C.
- **A flag of the command's own** answers a yes/no question without a person: the input class
  declares it (here `--yes`, `-y`; `--force` or `--production` when that says better what is
  confirmed), and the command passes it on, `confirm($question, yes: $input->yes)`. The class is
  marked `@implements AnswersQuestions<RemoveUsersInput>`, so PHPStan knows `$input`'s type. The
  framework adds no such option: a question whose command declares none is answered only by a
  person at the terminal.
- **No answer** is the step's own domain error (`NotConfirmed`). The command answers it like any
  error, here saying to pass `--yes` with `Outcome::invalid(...)` (`NeedsYes`, exit code 2). Scripts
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
public function answers(Terminal $terminal, object $input): array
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
- **Questions after it** are not answered: the `Terminal` gives `null`, even with `yes: true`. Ctrl+C
  at a prompt is no answer, never the prompt's default.
- **The exit code is 130** (as `tail -f`), whatever the outcome says: a script can tell a run
  stopped halfway from one that finished.
- **The second Ctrl+C** ends the process at once, with 130: for a step that cannot stop early,
  or one stuck.
- **A command whose steps yield no report** ends at once on the first Ctrl+C, as any program.
  So does every command when PHP has no `pcntl` extension (on Windows).
- **SIGTERM is taken the same way**: what `docker stop`, Kubernetes and systemd send to stop a
  program. A long-running command (a worker whose step yields a report between rounds) ends its
  round, writes its outcome and exits with 143 (`Outcome::TERMINATED`, 128 + SIGTERM); a second
  SIGTERM ends it at once. `Stopping… (asked to stop)` is written on the error output.

Write the summary with `Tone::Note`, on the error output, so `> file` keeps only the lines:
`Outcome::text()->with(Tone::Note, "Stopped after $followed->lines lines")`.

## The outcome

| Made with | Written | Exit code |
|---|---|---|
| `Outcome::text(...$lines)` | plain lines, on the output | 0 |
| `Outcome::success(...$lines)` | an `[OK]` block, on the output | 0 |
| `Outcome::failure(...$lines)` | an `[ERROR]` block, on the error output | 1 |
| `Outcome::invalid($problems)` | an `[ERROR]` block of `field: problem` lines, on the error output | 2 |

| `Outcome::table($table)` | the data: a table, or CSV or JSON (see below) | 0 |

`->with(Tone::Warning, 'the list is cut at 100')` adds a message after the others: `Tone::Note`
(a `[NOTE]` block) and `Tone::Warning` go to the error output. A run stopped by Ctrl+C exits with
130 (`Outcome::INTERRUPTED`), one stopped by SIGTERM with 143 (`Outcome::TERMINATED`). The lines are
written as they are: a `<` in a name is not taken for markup.

### Exit codes of its own

`->exitingWith($code)` gives an outcome another exit code, so a script or an agent tells one failure
from another without reading the message: `Outcome::failure('Not logged in')->exitingWith(3)`. The
code is between 0 and 125; 126 and up are the shell's (130 is Ctrl+C), and are refused. The
application names its codes, as constants of a class of its own, and says what each means in its
documentation.

A command whose job is to run another program and give back its result (as `env` and `timeout`
do) passes that program's exit code on as it is, with `->passingThrough($code)`: any code a process
can give, 0 to 255, the shell's included (127 not found, 128 + a signal killed by it). A run
stopped by Ctrl+C still exits with 130.

### Data, for a person or a program

A command giving data gives a `Table`: column names, and rows of scalars or null.
`Table::of($rows)` takes rows keyed by column (the first row's keys are the columns, or give them:
`Table::of([], ['name', 'email'])` for an empty one):

```{code-block} php
return Outcome::table(Table::of(array_map(
    static fn (User $user): array => ['name' => (string) $user->name, 'admin' => $user->isAdmin()],
    $users,
)))->with(Tone::Note, count($users) . ' users');
```

Every command has a `--format` option, and the outcome is written as it says:

| `--format` | On the output | On the error output |
|---|---|---|
| `text` (the default) | the table drawn as a table, text lines, `[OK]` blocks | notes, warnings, errors |
| `csv` | the table as CSV, a header row first (a value with a comma or a quote quoted); text lines, one per row, when there is no table | every message |
| `json` | the table as a JSON array of objects, column → value, the types kept (`1080`, `true`, `null`); text lines as a JSON array of strings when there is no table | every message |

```text
$ vendor/bin/turnout users:list --format json 2>/dev/null
[
    {"name": "ada", "admin": true},
    {"name": "grace", "admin": false}
]
```

With `--quiet` (`-q`) the data is still written: the table, drawn or as CSV or JSON, and the text
lines; and so are the errors, on the error output. The other messages are left out (`[OK]`, notes,
warnings), and so are the steps and the progress bars. A command giving data is run with `-q` to
read the data alone, or why there is none. `--silent` writes nothing at all; the exit code still
tells how the command ended.

With `csv` and `json` the output holds only the data, so a program reads it whole, and tells how the
command ended by its exit code; a command giving no data (`[OK] Created ada`) leaves it empty. A
`--format` not known is a usage error (exit code 2). An input class cannot have an option named
`format`, `pipeline` or `steps`.

`SomethingBroke` is a command's last handler, the counterpart of `ServerError`. It answers a
`BrokenPipe` (an exception a step threw) with a failure that says where and what:
`Something broke in SaveAccount: the database is not there`. The person typing the command runs
the application, so they are told what an HTTP client is not.

## Discovering commands

Run `vendor/bin/turnout` to list the project’s commands. When the project defines
console commands, the list and top-level help include a short guide to `--help`,
`--pipeline` and `--steps`. For a script, use `vendor/bin/turnout list --raw` to get
just the command names and descriptions.

## Inspecting a pipeline

Use `--pipeline` before or after a command name to inspect its structure without running
the command. No arguments, answers or viewer package are needed.

```sh
vendor/bin/turnout users:sign-up --pipeline
vendor/bin/turnout --pipeline users:sign-up
```

The output is the command’s block from [the map](coding-agent.md#the-map), without
source locations. Read the stages in order. A ✗ marks a possible domain error, ⚡ marks
a step that can throw, and `answered:` pairs errors with their handlers.

Like `--help`, inspection happens before input validation. The command’s pipeline is
built, but its steps and execution guard never run. Use `--` before a literal
`--pipeline` argument. For a live trace during execution, use `--steps` instead.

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

A command is tested as an endpoint is: on its own, on input objects, with a stand-in for its use
case (`Pipelines::with()`, see [Testing an application](testing.md#port-tests)). The test checks
the command the input became, and the outcome of each result and error:

```{literalinclude} example/tests/Ports/Cli/CreateUserCommandTest.php
:language: php
:caption: tests/Ports/Cli/CreateUserCommandTest.php
```

End to end, a test boots the project and runs the command line, on the commands the kernel gives.
`CommandLines::run($console, ['users:list', '--format', 'json'])` runs it as the shell gives it to a
binary, and gives back the exit code, the output and the error output apart (`CommandLineResult`):
nothing is asked unless answers are given (`CommandLines::run($console, ['users:remove', 'a'],
['yes'])`). `CommandLines::process(['php', 'bin/tool', 'list'])` runs a real process, a binary or a
phar (see [Command-line applications](command-line-apps.md#testing-the-binary)). Symfony's
`ApplicationTester` works too. The services given to `boot()` go over the project's, as for
requests:

```{literalinclude} example/tests/EndToEnd/CreateUserCommandTest.php
:language: php
:caption: tests/EndToEnd/CreateUserCommandTest.php
```

## Runs

When the services define `Traces`, a command's runs are kept like requests: under the pipeline's
name, labeled with the command's name, with the input object as data and secrets masked by name (a
`password` option). A question its steps asked is kept with its answer, and the last progress
of each step. `vendor/bin/turnout view` shows each command's pipeline beside the application,
and replays its runs (see [Tracing](tracing.md) and [The viewer](viewer.md)); `vendor/bin/turnout
runs` and `turnout run <id>` show them as text (see [Working with a coding agent](coding-agent.md)).
