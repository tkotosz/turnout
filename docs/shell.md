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

### As JSON: `--json`

With `--json`, `--execute` answers as one line of JSON instead, for a tool, and for
[the scratchpad in the viewer](#the-scratchpad-in-the-viewer), which runs its code this way:

```text
$ vendor/bin/turnout shell --execute 'run(Visit::class, new Visitor("ada"))' --json
{"html":"<script> Sfdump = …</style><pre class=sf-dump …>…</pre>…","output":"Visit  CheckName ✓ › CountVisit ✓  3.12 ms  run 20261216-101500-120004-5c1e\n","thrown":null,"runs":[{"id":"20261216-101500-120004-5c1e","pipeline":"Visit","file":"var/traces/visit/20261216-101500-120004-5c1e.json","pipelineFile":"var/traces/_pipelines/visit-345a3b6b0743.json"}],"exit":0}
```

- **`html`**: the result, as var-dumper's `HtmlDumper` shows it (values folded and unfolded), with
  the shell's casters: a page of its own, its style and script in it. Null when the code gave no
  value: it threw, it exited, or it ended with a statement (`unset($user);`).
- **`output`**: what the code printed, `run()`'s summaries and PsySH's warnings among it, in the
  order they came. What the code writes to `STDOUT` itself (`fwrite(STDOUT, …)`) goes before the
  line of JSON: the answer is always the last thing written.
- **`thrown`**: what the code threw, `{"class", "message", "file", "line"}`, or null. Thrown by the
  code itself, or a parse error in it, its file is `scratch` and its line the code's (PsySH runs
  the code as it prints it again: a statement written over several lines may move the line); thrown
  in the project, its file is relative to the project.
- **`runs`**: the runs `run()` kept, in the order they ran: each its id, its pipeline, its file and
  the file of the document of the pipeline it ran on, relative to the project when they are in it.
- **`exit`**: the exit code, as without `--json`. A project that can't be booted (a services file
  that is not there) answers what was thrown too.

## One line after another

With PHP's `pcntl` extension, PsySH runs each line in a fork of the session's process, so that it
can come back from a fatal error. What a line changes is there in the next one, in-memory adapters
included. A fatal error (memory exhausted, a function declared twice) takes the session back to
where it was before the line: what the line changed in memory is gone, what it wrote to a database
or a file is not.

## The scratchpad in the viewer

[The viewer](viewer.md) has the shell's prompt as a pane beside the boards: a piece of code typed
there runs in the project, its result shows under it, and the runs it kept are replayed on their
boards at once.

```text
$ vendor/bin/turnout view
The viewer, on http://127.0.0.1:8070 (Ctrl+C to stop)
Pieces of code are run in its scratchpad, kept in var/scratch/
```

- **Each run is a new process**: `turnout shell --execute '<code>' --json`, in the project's
  folder. A change to the code is in the next run, no restart; a run longer than 60 seconds is
  stopped (SIGTERM, then SIGKILL 2 seconds later). The code is typed as at the prompt (no
  `<?php`), with `$container`, `$pipelines`, `run()` and the project's classes by their short
  names at hand.
- **The services file** laid over the container is picked in the pane: none (the project's
  container, its development data), `tests/services.php`, or another `services*.php` file the
  project has in `config/` or `tests/` (`config/services.demo-data.php`). `config/services.php`
  itself is the container they are laid over.
- **The runs replayed** are those `run()` kept. The project's container keeps them where its
  `Traces` says (`var/traces/`, listed with the other runs). A run gets
  `TURNOUT_EXAMPLES=var/scratch/runs/<id>` in its environment: a services file keeping runs on
  demand, as the test container keeps [example runs](testing.md#example-runs), keeps them there
  (the newest 20 folders kept); one setting `Traces::class => null` keeps none, and nothing is
  replayed.

  ```{code-block} php
  :caption: tests/services.php

  <?php

  declare(strict_types=1);

  use App\Application\VisitsOf\ReadModel\VisitCounts;
  use App\Domain\Visits;
  use App\Infrastructure\InMemoryVisits;
  use Turnout\Trace\Keep;
  use Turnout\Trace\Traces;

  $visits = new InMemoryVisits();
  $examples = (string) getenv('TURNOUT_EXAMPLES');   // '1', or a folder of its own

  return [
      Visits::class => $visits,
      VisitCounts::class => $visits,
      // no runs kept, unless asked for: the example runs, a try, the scratchpad
      Traces::class => $examples === ''
          ? null
          : new Traces(
              dirname(__DIR__) . '/' . ($examples === '1' ? 'var/examples' : $examples),
              Keep::Every,
              values: true,
              root: dirname(__DIR__),
          ),
  ];
  ```

- **The pieces of code saved** in the pane are kept in `var/scratch/<name>.php` (the newest 50),
  the code after `<?php`: open one in the editor, and pick it up again in the pane. `var/` is
  git-ignored.

The scratchpad is there when the project has PsySH and `vendor/bin/turnout`, and `APP_ENV` is not
`prod`: a project in production never runs code from the viewer. The viewer listens on `127.0.0.1`
only, and runs a piece of code only when asked from its own page, at `127.0.0.1` or `localhost`: a
page of another site, open in the same browser, can't run one. A step's questions are not asked
there: nobody answers them.
