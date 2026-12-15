# Tracing

A trace is the record of one run of a pipeline: every stage the input went through, on which rail,
with the time it took, and the values when asked for. The framework keeps the traces of the
application's requests and of its console commands as files, and [the viewer](viewer.md) replays
them on the board of the pipeline they ran on: to learn how an application works, and to find
where a request went wrong. `vendor/bin/turnout runs` and `turnout run <id>` show them as text
(see [Working with a coding agent](coding-agent.md#the-runs-kept)).

## Turning it on

Tracing is on when the container has `Traces`: `config/services.php` defines it, with the folder the
runs go to. The skeleton's definition keeps every run, with its values, in development, and only
the failed runs, without values, anywhere else:

```{literalinclude} example/config/services.php
:language: php
:caption: config/services.php
:start-at: // the runs kept
:end-before: ];
```

Where the application runs is `APP_ENV` (`dev`, `test`, `prod`; `.env` and the real environment,
see [A project](projects.md#the-environment)). With no `APP_ENV` anywhere it is `prod`: what is
kept or shown only in development stays off unless asked for.

## Turning it off

Leave `Traces` out of `config/services.php`, and nothing is kept: the kernel runs the application
without a recorder. A test takes it away for itself, keeping the project's definition:

```{code-block} php
Kernel::boot(dirname(__DIR__), [Traces::class => null]);
```

## What is kept

`new Traces($folder, keep: …, values: …, most: …, root: …, secrets: …)`:

- **`keep`**: `Keep::Failures`, the default, keeps a run where something broke (a step threw) or
  that did not end with a value; `Keep::Every` keeps every run. An application answers every error
  with a response, so in production a failed run is a request a step threw on: the 500s.
- **`values`**: off by default. A run then keeps the types on each rail, the classes of the errors
  and exceptions, and the times, but no value. On, it keeps the values too: a request as its
  method, path, query, headers, cookies and body (parsed when it is JSON or a form), a response as
  its status, headers and body, other objects as their public fields. Values may be personal data:
  keep them in development, not in production.
- **`secrets`**: with values on, a field, a key or a header named with one of these words is kept
  as `***`. The default is the library's list (`password`, `token`, `authorization`, `cookie`,
  `apikey`, `session`, …), so `X-Api-Key` and `csrf_token` are masked too. A step named so
  (`HashPassword`) has what it takes and gives masked as a whole.
- **`most`**: at most this many runs a pipeline, 200 by default; the oldest go first.
- **`root`**: the project's folder. The pipelines' documents give each step's file relative to it,
  never a path from the machine's root, so the files can be shared.

A run kept with values, a request with a token:

```{literalinclude} example/tests/EndToEnd/TracesTest.php
:language: php
:caption: tests/EndToEnd/TracesTest.php
:start-at: public function testValuesAreKeptOnlyWhenAskedForWithSecretsMasked
```

## Where the files go

Into the folder given, one folder per pipeline, named after it, and beside them `_pipelines/`:

```text
var/traces/
  _pipelines/
    example-api-d6723b82fce8.json              the application's document, once per version
    create-a-user-command-ab7182618f07.json    a console command's
  example-api/
    20261211-225942-299414-d138.json           a request's run, named by when it ran
  create-a-user-command/
    20261211-225942-583708-0bb5.json           a command's run
```

- **A run** is a `turnout.trace/1` document: its label, when it ran, how long it took, its outcome
  (a value, or the error it ended with), whether something broke, and every stage.
- **A pipeline's document** (`turnout.pipeline/1`) is written once per version, when the first run
  on that version is kept: a run is always replayed on the board it ran on, even after the code
  has changed. The version is a hash of the document.
- Both formats have JSON Schemas (`tkotosz/turnout-schemas`).
- The folder is the application's to manage: the skeleton puts it under `var/`, which git ignores,
  and it can be deleted at any time.

The requests are kept under the application's name, and labeled with the route they took, never
their path (a path may hold personal data): `GET /users/{name}`, or `GET (no route)`. A route
inside a route's pipeline is the more precise label. A console command's runs are kept under its
pipeline's name, labeled with the command's name (`users:create`), its input object as the data; a
question its steps asked is kept with its answer, and the last progress of each step.

```{literalinclude} example/tests/EndToEnd/TracesTest.php
:language: php
:caption: tests/EndToEnd/TracesTest.php
:start-at: public function testEveryRunIsKeptByTheRouteItTook
:end-before: public function testValuesAreKeptOnlyWhenAskedForWithSecretsMasked
```

An exception leaving the application (code that said it throws nothing, and threw) is kept too,
then thrown on.

## Outside the kernel

`Traces::run()` runs any pipeline and keeps its run, as `$pipeline($input)` runs it: a job, a
queue's consumer, anything that is neither a request nor a command. In the example application,
a consumer is given each import as a message, and runs the `ImportUsers` use case through it:

```{literalinclude} example/src/Presentation/Jobs/ImportUsersJob.php
:language: php
:caption: src/Presentation/Jobs/ImportUsersJob.php
```

- The first argument names the pipeline: its runs are kept under it, as the application's are
  under its name.
- The label tells the runs apart in the viewer's list; given as a function, it is asked once the
  run has ended. A run with no label of its own gets the `Traces`' default label, when it has one
  (see [A default label](#a-default-label)).
- `Traces` and `Pipelines` come from the container, so the job uses the project's definition: in
  development every run, elsewhere the failures.
- The job hands `Traces::run()` the pipeline `resolve()` gives, so the run is kept once, under the
  job's name.

`Pipelines::run()` keeps its runs too: through the container's `Traces` when it defines one, under
the pipeline's name (`Pipeline::for(Import::class, 'Import users')`: `Import users`), as the kernel
keeps a request under the application's name and a command under its pipeline's. It tells them to
the same observer as the kernel: the container's `Observer`, and `LogFailures` when it defines a
logger. A resolver, a consumer or a job that needs no name of its own runs its use case with
`$pipelines->run(ImportUsers::class, $import)`, and its runs are kept, logged and observed like a
request's. `resolve()` keeps nothing: what runs the pipeline it gives decides.

```{literalinclude} example/tests/EndToEnd/ImportUsersJobTest.php
:language: php
:caption: tests/EndToEnd/ImportUsersJobTest.php
```

Elsewhere:

- **In another framework's PSR-15 stack**: `Middleware` given `Traces` keeps the requests it
  answers; a request it hands on is not its own, and is not kept (see
  [PSR-15](psr-15.md#middleware)).
- **Other observers**: an `Observer` in the container (a logger, metrics) is told about every
  run beside the recorder; `Observers` tells several about a run as one.

## A default label

`new Traces(…, label: fn (): ?string => …)`: a function asked once a run has ended, when the run
brings no label of its own (none given, or its function gave null). It gives what the code around
the runs knows and the runs do not: a test suite keeping its runs as examples labels each with the
scenario running it (see [Example runs](testing.md#example-runs)). The kernel labels every request
with its route and every command with its name, so the default label is for `Pipelines::run()`
and `Traces::run()` without one.

## The run as a whole

An `Observer` is told about stages: each one starting, giving a value or an error, or throwing. An
observer that implements the library's `ObservesRuns` is told about the run as a whole too, once
each, around it:

- `runStarted(string $name, ?string $runId)`: the name the run is kept under (the application's,
  a command's pipeline's, the pipeline's for `Pipelines::run()`, the name given to
  `Traces::run()`), and its id when the run is recorded: the name of its file
  (`20261215-093000-123456-a1b2`). Null when no `Traces` is defined.
- `runEnded(string $outcome, bool $kept)`: `value`, `error` (a domain error), `broken` (a
  `BrokenPipe`: a stage threw, and the pipeline gave it on), or `thrown` (an exception left the
  run); and whether its file was kept, so there is a run to replay.

Every way the framework runs a pipeline tells it: the HTTP handler, a console command,
`Middleware`, `Pipelines::run()`, `Traces::run()`. A run is told once, whichever way it came in: a
request kept by `Traces` is told by `Traces::run()`, not by the handler again. A run started from a
step of another run (a job a request starts) is a run of its own, told between the other's start
and end. `Observers` tells the observers it holds that implement `ObservesRuns`; code running a
pipeline itself without `Traces` tells them with `ObservedRun::run($name, $pipeline, $input,
$observer)`.

What it is for: a span for the run, holding its stages' spans, with the run's id on it
(`tkotosz/turnout-opentelemetry`, a package of its own, sends a run's stages to OpenTelemetry as
spans); a log line naming the run.

## Logs

With a `LoggerInterface` in the container, `LogFailures` logs a step that threw as an error: the
step, where it is written, the exception, and `runId`, the id of the run it broke in, null when the
run is not recorded. The id is in the message too, for a logger writing only the message:

```text
[2026-12-15T09:30:00+00:00] error: Something broke in Save the user (run 20261215-093000-123456-a1b2): the database is not there […]
```

The run's file is named by it: `var/traces/<pipeline>/20261215-093000-123456-a1b2.json`.

The id of the request's trace in the monitoring (OpenTelemetry's trace id) is the logger's business,
not the framework's: every line a logger writes should carry it, not only Turnout's. An
application's own processor adds it (a Monolog processor reading the active span), or
OpenTelemetry's PSR-3 instrumentation does (`open-telemetry/opentelemetry-auto-psr3`, with the
`opentelemetry` extension): with `OTEL_PHP_PSR3_MODE=inject` it adds `trace_id` and `span_id` to the
context of every message logged.

## In production

- **`Keep::Failures`**: the runs where something broke, not every request.
- **No values**: requests, responses and the objects in between may hold personal data. A run
  kept without values still says where the input went, on which rail, what threw and where.
- **The folder on a volume**: a container's own files go with a redeploy; a volume keeps them.
- **`most`** as the space allows: at most so many runs a pipeline, the oldest removed first.

To replay one, copy the run's folder from the server (the pipeline's folder, and `_pipelines/`
beside it) and run `vendor/bin/turnout view --traces <folder>`. The run's id, in the log line or on
the span, names its file.
