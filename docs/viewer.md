# The viewer

The viewer draws the application and its console commands as boards, a step a chip, the value
rail above, the error rail below, and replays the runs [Tracing](tracing.md) kept on them. It only
shows: nothing is edited there, the pipelines are the code.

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
  [Trying a scenario](#trying-a-scenario)) are listed there too. The tests keep them only when
  asked, `TURNOUT_EXAMPLES=1 vendor/bin/behat`: with no `var/examples/` yet, `turnout view` says
  so when it starts.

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
No example runs yet: TURNOUT_EXAMPLES=1 vendor/bin/behat keeps them in var/examples/ (the viewer picks them up)
```

(The last line only until the tests have kept the example runs.)

- **Try**, at the top right, opens the Try panel (its right edge drags it wider). **Add a step**
  picks a `Given`, `When` or `Then` the contexts define (never free text), grouped by context
  (`CompareUsersContext`: `Compare users`): each placeholder (`:name`, a regex's group) is a
  field of its own, a step taking a table gets a grid, one taking a text block a text area. Steps
  are dragged into their order by their handle.
- **Run** runs it, by `vendor/bin/behat` in a process of its own: a change to the code is in the
  next try, no restart. It says, apart, what the last run gave (**Pipeline output**: a value, or
  an error) and what the `Then`s said (**Scenario expectation**: match, not match, none without a
  `Then`, or not checked when a step before them broke), marks each step with its outcome, and
  replays the runs it kept on their boards; Behat's output is folded under them. A step no
  context defines fails it.
- **Try from here**, on an example replayed: the panel filled with the whole scenario the
  example came from (its Background's first, its `Then`s too), each value in its field. Change
  a name, a count, an expectation, a step, and run.
- **Copy as scenario**: the try, as a scenario to paste into a feature file. The viewer never
  writes into one: it does not edit code.

A try's runs are kept in `var/tries/<id>/`, beside the scenario Behat ran (`try.feature`) and its
output, and listed with the examples, labeled `Tries › Try <id>`; the newest 20 tries are kept.
It is offered only when the project has Behat (`vendor/bin/behat` and `behat.php`), its test
container keeps the runs in the folder `TURNOUT_EXAMPLES` names, and `APP_ENV` is not `prod`:
see [Trying a scenario](testing.md#trying-a-scenario). The viewer still listens on `127.0.0.1`
only, and a try is run only when asked from the viewer's own page: a page of another site, open
in the same browser, can't start one.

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
