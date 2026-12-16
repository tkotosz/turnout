# The shell

`vendor/bin/turnout shell` opens a PHP prompt in the project: the kernel booted, its container and
pipelines at hand, a line of code run and its result shown. A use case is tried with the
application's own data, or with the in-memory adapters, without a request or a command to write
first.

The prompt is [PsySH](https://psysh.org/), a package of its own, installed for development:

```sh
composer require --dev psy/psysh
```

PsySH shows values with `symfony/var-dumper`, which it brings along. On PHP 8.4 that has to be
5.4.40, 6.4.8, 7.0.8 or later: older releases fail there. Without PsySH, `turnout shell` says so. A production install leaves development packages out, so
the shell is not there.

## At hand

In the skeleton:

```text
$ vendor/bin/turnout shell
Psy Shell v0.12.24 (PHP 8.5.12 — cli) by Justin Hileman
The container: config/services.php (APP_ENV dev). At hand: $container, $pipelines, run(<class or pipeline>, $input).
> $greeting = run(Visit::class, new Visitor('ada'))
Visit  CheckName ✓ › CountVisit ✓  4.05 ms  run 20261215-231624-969864-83ff
= App\Domain\Greeting {#5408
    +name: App\Domain\VisitorName {#5403},
    +visit: 1,
  }
```

- **The line it starts with** names the files the container is made from and the environment it
  runs in. It is the project's container as the kernel boots it: in development, its development
  data, read and changed for real.
- **`$container`**: the container (`$container->get(Visits::class)`).
- **`$pipelines`**: the project's `Pipelines` (`$pipelines->resolve(Visit::class)`).
- **`run()`**: runs a pipeline (see below).
- **The project's classes by their short names**: the classes in the folders its `composer.json`
  maps to namespaces (`autoload`, PSR-4) are imported when the shell starts, so `Visit` and
  `Visitor` need no `use`. A short name two of them have (the skeleton has two `CheckName`), or one
  of PHP's own (`DateTime`), is typed in full. They are loaded too, so PsySH's `ls`, `doc`, `show`
  and its completion know them.

PsySH works as it always does: its history, its commands (`help` lists them), and a
`.psysh.php` in the project's folder, which applies (the project is trusted: it is its own
command). The shell does not look for PsySH updates.

## `run()`

`run(Visit::class, $input)` runs the pipeline a class makes, as `$pipelines->run()` does, or a
pipeline given (`run($pipeline, $input)`). It gives back the run's value, or the domain error it
ended with, so the shell shows it and a variable can keep it. Before it, a line sums the run up:

- **The pipeline's name**, then **the stages** it went through (those inside a stage left out),
  each with the rail it ended on: `✓` a value, `✗` a domain error, `⚡` it threw, or gave the
  `BrokenPipe` of a stage inside it.
- **How long it took.**
- **`run <id>`**: the run's id, when it was kept. The run goes as `Pipelines::run()` runs one:
  through the project's `Traces`, labeled `turnout shell`, and told to the project's observer
  (logged when it breaks, as a request or a command is): in the skeleton's development setup every
  run is kept, with its values. `vendor/bin/turnout run <id>` shows it stage by stage, and
  `turnout view` replays it (see [Working with a coding agent](coding-agent.md)).
- Under it, **the stage that threw**, with its exception and the file and line of the stage (the
  skeleton counting visits in a file it cannot write, `VISITS_FILE=/proc/nope/visits.json`):

  ```text
  > run(Visit::class, new Visitor('grace'))
  Visit  CheckName ✓ › CountVisit ⚡  3.14 ms  run 20261215-231724-747608-0b78
    ⚡ CountVisit threw RuntimeException: Visits can't be counted in /proc/nope/visits.json: An error occurred  src/Application/Visit/Component/CountVisit.php:18
  ```

A step's questions (a step marked `#[Effects]`) are answered on the terminal as in a console
command, when the class named answers them (`AnswersQuestions`, see
[Console commands](console.md)): `run(RemoveUsersCommand::class, $input)` asks before it removes.
Progress is drawn as a bar. A question nobody answers (a use case that does not answer its own, or
no terminal) gets null, and the step decides what that means.

## How values are shown

As PsySH shows any value (an object by its fields), with Turnout's own made readable:

- **A domain error** is marked as the error rail's: `✗ App\Domain\InvalidName { +name: "r2d2" }`.
- **A `BrokenPipe`**, marked `⚡`: the stage that threw, where it is written (`at`), the exception,
  and the hint the library gives, when it has one.
- **A pipeline**: its name, what it takes, and its stages as `describe()` gives them, not its
  closures:

  ```text
  > $pipelines->resolve(Visit::class)
  = Turnout\Pipeline\Pipeline {#5394
      name: "Visit",
      input: "Visitor",
      stages: [
        "CheckName: Visitor → VisitorName|InvalidName",
        "CountVisit: VisitorName → Greeting",
      ],
    }
  ```

- **`Invalid`**: its errors by part (`name: ✗ NameTooShort {…}`).

## Another container: `--services`

`turnout shell --services <file>` lays the definitions a file returns over
`config/services.php`, as `Kernel::boot()` lays the services it is given: the file returns an
array like `config/services.php`, holding only what differs, and a definition of `null` takes one
away. A test's container, the in-memory adapters and no runs kept, is the usual one:

```{code-block} php
:caption: tests/services.php

<?php

declare(strict_types=1);

use App\Application\VisitsOf\ReadModel\VisitCounts;
use App\Domain\Visits;
use App\Infrastructure\InMemoryVisits;
use Turnout\Trace\Traces;

$visits = new InMemoryVisits();

return [
    Visits::class => $visits,
    VisitCounts::class => $visits,
    Traces::class => null,
];
```

```sh
vendor/bin/turnout shell --services tests/services.php
```

The line the shell starts with names the file: `The container: config/services.php,
tests/services.php laid over it (APP_ENV dev).` Any other file does as well
(`config/services.demo-data.php`, seeded adapters). The file is read at every start.

## One line: `--execute`

`turnout shell --execute '<code>'` runs the code, shows its result as the prompt would, and exits:
for a script, and for a coding agent trying a use case.

```text
$ vendor/bin/turnout shell --services tests/services.php --execute 'run(Visit::class, new Visitor("ada"))'
Visit  CheckName ✓ › CountVisit ✓  0.52 ms
= App\Domain\Greeting {#5393
    +name: App\Domain\VisitorName {#5391},
    +visit: 1,
  }
```

The exit code is 0, or 1 when the code threw (the exception is shown), or the code it exited with
(`exit(3)`). Colors only on a terminal. Nobody answers a step's questions: there is no terminal to
ask on.

## One line after another

With PHP's `pcntl` extension, PsySH runs each line in a fork of the session's process, so that it
can come back from a fatal error. What a line changes is there in the next one, in-memory adapters
included. A fatal error (memory exhausted, a function declared twice) takes the session back to
where it was before the line: what the line changed in memory is gone, what it wrote to a database
or a file is not.
