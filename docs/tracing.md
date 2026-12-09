# Tracing

The library records a run of a pipeline as a document (`turnout.trace/1`): every stage it went
through, with the time, and the values when asked for. The framework keeps them as files, and
writes beside them the document of each version of the pipeline they ran on
(`turnout.pipeline/1`): a viewer started on the folder replays every run on the board it ran on.

## At the edge

Given `Traces`, the `Handler` keeps each request's run, labeled with the route it took, never its
path (a path may hold personal data):

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Handler;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Http\ServerError;
use Turnout\Pipeline\NoneAccepted;
use Turnout\Pipeline\Pipeline;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

require 'vendor/autoload.php';

$factory = new Psr17Factory();
$respond = new Respond();

$app = Pipeline::for(ServerRequestInterface::class, 'Hello')
    ->pipe(Pipeline::choose(
        Pipeline::for(ServerRequestInterface::class, 'Greet')
            ->pipe(Route::get('/hello/{name}'))
            ->pipe(static fn (Matched $m): ResponseInterface => $m->params['name'] === 'nobody'
                ? throw new \RuntimeException('nobody to greet')
                : $respond->text(200, "Hello, {$m->params['name']}!")),
    ))
    ->pipeError(static fn (NoneAccepted $e): ResponseInterface => $respond->text(404, 'Not found.'))
    ->pipeError(new ServerError($respond->text(500, 'Something broke.')));

$folder = sys_get_temp_dir() . '/traces-' . bin2hex(random_bytes(4));
$handler = new Handler($app, traces: new Traces($folder, Keep::Every));

foreach (['/hello/ada', '/goodbye', '/hello/nobody'] as $path) {
    $handler->handle($factory->createServerRequest('GET', $path));
}

foreach (new Traces($folder)->runs('Hello') as $run) {
    echo $run['label'], ': ', $run['outcome'], $run['failed'] ? ', something broke' : '', "\n";
}
$files = array_map(
    static fn (string $file): string => (string) preg_replace(['/[0-9a-f]{12}\.json$/', '#/[0-9a-f-]+\.json$#'], ['<version>.json', '/<run>.json'], substr($file, strlen($folder) + 1)),
    glob("$folder/*/*.json") ?: [],
);
echo implode("\n", array_unique($files)), "\n";

array_map(unlink(...), glob("$folder/*/*.json") ?: []);
array_map(rmdir(...), glob("$folder/*") ?: []);
rmdir($folder);
```

```text
GET /hello/{name}: value, something broke
GET (no route): value
GET /hello/{name}: value
_pipelines/hello-<version>.json
hello/<run>.json
```

- **What is kept**: `Keep::Every` keeps every run; `Keep::Failures` (the default) the runs where
  something broke, or that did not end with a value. At most `most` runs a pipeline (200 by
  default), the oldest removed first.
- **Values** are left out unless asked for (`new Traces($folder, values: true)`): a run keeps types,
  errors' and exceptions' classes, and times. Values may be personal data. Kept, a request is its
  method, path, query, headers, cookies and body (parsed, or its text; JSON read as data), a
  response its status, headers and body (`Trace\HttpMessages`); other objects their public
  fields.
- **Secrets** are kept as `***` when values are: a field, a key or a header named with one of
  the library's `Recorder::SECRETS` (`password`, `token`, `authorization`, `cookie`, `apikey`,
  `session`, …; `X-Api-Key`, `csrf_token` too), or of the words given instead (`new
  Traces($folder, values: true, secrets: ['password', 'pin'])`). A step named so (`HashPassword`),
  or in a part of `all` named so, has what it takes and gives masked as a whole.
- **Where steps are written**: the pipeline's documents give each step's file relative to the
  project (`new Traces($folder, root: $projectFolder)`; with none, the file's name only), never a
  path from the machine's root, so the files can be shared.
- **The label** is the route the request took (`GET /hello/{name}`): the last route given on the
  way, so a route inside a route's pipeline is the more precise. A request no route took: its
  method and `(no route)`.
- **The pipeline's document** is written once per version, in `_pipelines/`, when a run on that
  version is kept.
- An exception leaving the application (code that said it throws nothing, and threw) is kept,
  then thrown on.

A `Middleware` given `Traces` keeps the requests it answers; one it hands on is not its own, and is
not kept.

## Elsewhere

`Traces::run()` runs any pipeline and keeps its run, as `$pipeline($input)` runs it: a job, a
command, a queue's consumer.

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

The label may also be a function, asked once the run has ended, and an observer may be told about
the run beside the recorder: `Handler` uses both. `Observers` tells several observers about a run
as one.

## Viewing them

The Turnout viewer (a project of its own) is started on the folder: it draws each pipeline, lists
its runs, and replays each on the board of the version it ran on; runs kept while it is open come
in by themselves. In a project, `vendor/bin/turnout view` serves the viewer from this package, on
the application, the console commands and the runs its `Traces` keep (see [A project](projects.md#the-command-line)).
Outside one, `vendor/bin/turnout view --pipelines pipelines.php --traces <folder>` serves it on
the pipelines the file returns.

The viewer shows each step's class by its full name, and its file and line, each with a copy
button. Started with an editor (`--editor vscode`, `zed` or `phpstorm`, or `TURNOUT_EDITOR`), the
file is a link opening the editor at that line; with none, there are no links. Another editor is
given as its address, with `{path}` (the file's whole path) or `{file}` (relative to the
project), and `{line}`: `--editor 'subl://open?url=file://{path}&line={line}'`.
