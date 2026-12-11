# Tracing

A trace is the record of one run of a pipeline: every stage the input went through, on which rail,
with the time it took, and the values when asked for. The framework keeps the traces of the
application's requests and of its console commands as files, and [the viewer](viewer.md) replays
them on the board of the pipeline they ran on: to learn how an application works, and to find
where a request went wrong.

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
:end-before: /** Users whose store is down. */
```

## Where the files go

Into the folder given, one folder per pipeline, named after it, and beside them `_pipelines/`:

```text
var/traces/
  _pipelines/
    example-api-1303640cafc8.json       the application's document, once per version
    greet-command-896149fc2d93.json     a console command's
  example-api/
    20261211-224331-062036-0333.json    a request's run, named by when it ran
  greet-command/
    20261211-224331-070950-8ccf.json    a command's run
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
pipeline's name, labeled with the command's name (`hello:greet`), its input object as the data; a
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

- **A job, a queue's consumer**: `Traces::run()` runs any pipeline and keeps its run, as
  `$pipeline($input)` runs it.
- **In another framework's PSR-15 stack**: `Middleware` given `Traces` keeps the requests it
  answers; a request it hands on is not its own, and is not kept (see
  [PSR-15](psr-15.md#middleware)).
- **Other observers**: an `Observer` in the container (a logger, metrics) is told about every
  run beside the recorder; `Observers` tells several about a run as one.

```php
<?php

declare(strict_types=1);

use Tkotosz\Types\Type;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\Pipeline;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

require 'vendor/autoload.php';

$folder = sys_get_temp_dir() . '/traces-' . bin2hex(random_bytes(4));
$traces = new Traces($folder, Keep::Every);
$shout = Pipeline::for(Type::string(), 'Shout')->pipe(#[NoThrow] static function (string $s): string {
    return strtoupper($s);
});

echo $traces->run('Shout', $shout, 'hello', label: 'a greeting'), "\n";
echo $traces->runs('Shout')[0]['label'] ?? '', "\n";

array_map(unlink(...), glob("$folder/*/*.json") ?: []);
array_map(rmdir(...), glob("$folder/*") ?: []);
rmdir($folder);
```

```text
HELLO
a greeting
```

The label may also be a function, asked once the run has ended.
