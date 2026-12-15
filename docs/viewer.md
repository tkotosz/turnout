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
  examples come in.

```{figure} pictures/viewer-replay.png
:alt: A failed run replayed inside the get-a-user endpoint: the use case marked RuntimeException.

A failed `GET /users/{name}`, replayed inside its endpoint: the route and the input passed, the
use case threw (the users' store was down), and the side panel says where the endpoint is written.
```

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
