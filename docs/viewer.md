# The viewer

The viewer draws the application and its console commands as boards, a step a chip, the value
rail above, the error rail below, and replays the runs [Tracing](tracing.md) kept on them. It only
shows: nothing is edited there, the pipelines are the code. In development it runs things too: a
scenario put together from the application tests' steps ([a try](#trying-a-scenario)), and a piece
of code ([the scratchpad](#the-scratchpad)).

## Starting it

The viewer is a package of its own, installed for development (the skeleton has it):

```sh
composer require --dev tkotosz/turnout-viewer
```

Then, in the project's folder:

```sh
vendor/bin/turnout view
```

```text
The viewer, on http://127.0.0.1:8070 (Ctrl+C to stop)
```

It is served by PHP's built-in server on `127.0.0.1` only: it is never reachable from another
machine, and it should not be, as it shows the values the runs kept. It stops with the command.
It reads the project as it is on every request: change a pipeline, reload, and the board is the
new one.

## What it shows

```{figure} pictures/viewer-board.png
:alt: The example application's board, its runs listed beside it.

The example application: the same-origin check, the endpoints (`choose`), and the handlers
answering what is left. Beside it, the runs kept, the newest first; the failed one marked.
```

- **The boards**: the application, and each console command, named at the top. A chip says what
  it is (a step, a handler, `choose`); the rails say what they carry, the value's type above, the
  errors so far below. Clicking a chip shows its class, the file and line it is written in, and
  its types; a chip marked "opens" (an endpoint, a use case) is double-clicked to step inside it.
- **The runs** of the pipeline shown, the newest first: when, the label (the route, or the
  command's name), whether it failed, how long it took. Runs kept while it is open come in by
  themselves.
- **A run replayed**: picked from the list, the board shows where the input went: each step it
  passed ticked, the step that threw marked with the exception, the steps it never reached dimmed.
  ◀ and ▶ go through it a stage at a time; clicking a value on a rail shows it, when values were
  kept. A run is replayed on the version of the pipeline it ran on.

- **The examples**: the runs the application tests kept in `var/examples/` (see
  [Example runs](testing.md#example-runs)), when the folder is there, under a heading of their
  own below the runs that happened, each marked `example` and labeled with its scenario. One is
  replayed like any run. The folder is read on every request: run the tests again, and the new
  examples come in. The runs of the scenarios tried (`var/tries/`, see
  [Trying a scenario](#trying-a-scenario)) are listed there too.

```{figure} pictures/viewer-replay.png
:alt: A failed run replayed inside the get-a-user endpoint: the use case marked RuntimeException.

A failed `GET /users/{name}`, replayed inside its endpoint: the route and the input passed, the
use case threw (the users' store was down), and the side panel says where the endpoint is written.
```

## Trying a scenario

In a project with Behat, the viewer also runs something: a small scenario put together from the
steps the application tests define, run as the tests run (on the test container and its
in-memory adapters), and its runs replayed at once. The `Given` steps set the state, a `When`
gives the input; `Then`s, if any, check.

```text
The viewer, on http://127.0.0.1:8070 (Ctrl+C to stop)
Scenarios are tried with Behat, their runs kept in var/tries/
```

- **Try**, at the top right, opens the Try panel. **Add a step** picks a `Given`, `When` or
  `Then` the contexts define (never free text): each placeholder (`:name`, a regex's group) is a
  field of its own, and a step taking a table or a text block gets a text area.
- **Run** runs it, by `vendor/bin/behat` in a process of its own: a change to the code is in the
  next try, no restart. It says whether it passed, replays the runs it kept on their boards, and
  shows Behat's output under the steps. A step no context defines fails it.
- **Try from here**, on an example replayed: the panel filled with the steps of the scenario the
  example came from (its Background's first, the `Then`s left out), each value in its field.
  Change a name, a count, a step, and run.
- **Copy as scenario**: the try, as a scenario to paste into a feature file. The viewer never
  writes into one: it does not edit code.

A try's runs are kept in `var/tries/<id>/`, beside the scenario Behat ran (`try.feature`) and its
output, and listed with the examples, labeled `Tries › Try <id>`; the newest 20 tries are kept.
It is offered only when the project has Behat (`vendor/bin/behat` and `behat.php`), its test
container keeps the runs in the folder `TURNOUT_EXAMPLES` names, and `APP_ENV` is not `prod`:
see [Trying a scenario](testing.md#trying-a-scenario). The viewer still listens on `127.0.0.1`
only, and a try is run only when asked from the viewer's own page: a page of another site, open
in the same browser, can't start one.

## The scratchpad

In a project with [the shell](shell.md) (PsySH), the viewer runs a piece of PHP too: typed in a
pane beside the board, run in the application, its result shown under it, and the runs it kept
replayed at once.

```text
The viewer, on http://127.0.0.1:8070 (Ctrl+C to stop)
Pieces of code are run in its scratchpad, kept in var/scratch/
```

- **Scratchpad**, at the top right, opens the pane. The code is typed as at the shell's prompt (no
  `<?php`): `run(Visit::class, new Visitor('ada'))`, with `$container`, `$pipelines` and the
  project's classes by their short names at hand.
- **The services laid over the container**: none (the project's container, its development data),
  `tests/services.php` (the in-memory adapters), or another `services*.php` file the project has in
  `config/` or `tests/`.
- **Run** (or Ctrl+Enter) runs it by `turnout shell --execute '<code>' --json` in a process of its
  own, in the project's folder, with the services file chosen: a change to the code is in the next
  run, no restart. A run longer than 60 seconds is stopped (killed 2 seconds later if it goes
  on). Its result shows as var-dumper shows it (values folded and unfolded, Turnout's own as the
  shell shows them), then what it printed; when it threw, the exception's class, message, file
  and line. The runs it kept are listed, the
  last one replayed on its board; the bar says **Replaying from the scratchpad**.
- **Save** (or Ctrl+S) keeps the code under a name, in `var/scratch/<name>.php` (the newest 50);
  **Saved pieces** lists them, and a click picks one up again.

The runs come from the project's `Traces` (`var/traces/`, listed with the others), or, with a
services file, from a `Traces` keeping them where `TURNOUT_EXAMPLES` says
(`var/scratch/runs/<id>/`): see [The scratchpad in the viewer](shell.md#the-scratchpad-in-the-viewer).
The scratchpad is offered only when the project has PsySH (`psy/psysh`) and `vendor/bin/turnout`,
and `APP_ENV` is not `prod`. Like a try, a piece of code runs only when asked from the viewer's
own page, at `127.0.0.1` or `localhost`.

## Options

- **`--port 8070`**: another port.
- **`--traces <folder>`**: the runs in another folder instead of the project's (runs copied from a
  server, say), replayed on the boards their own documents describe.
- **`--editor vscode`** (`zed`, `phpstorm`), or `TURNOUT_EDITOR` in the environment: a step's file
  is a link that opens it in the editor at its line. Another editor is given as its address, with
  `{path}` (the file's whole path) or `{file}` (relative to the project), and `{line}`:
  `--editor 'subl://open?url=file://{path}&line={line}'`. Without one, a file and its line have a
  copy button.
- **`--pipelines <file>`**: outside a project, the pipelines a file returns
  (`return ['Orders' => $pipeline, …];`), with `--traces` for their runs.

## The documents on their own

`vendor/bin/turnout export` prints the documents (`turnout.pipeline/1`) of the application and the
console commands as JSON, by name: for a tool of one's own, or to compare two versions. Outside a
project it takes `--pipelines` too. `vendor/bin/turnout map` prints them as compact text, and
`turnout runs` and `turnout run <id>` the runs kept (see
[Working with a coding agent](coding-agent.md)).
