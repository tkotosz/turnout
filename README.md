# Turnout

A web framework on Turnout's typed two-track pipelines (`turnout/pipeline`), in the making. The
pipelines themselves (steps, handlers, constructs, PHPStan's checks, a pipeline and a run as
JSON) are the library, `turnout/pipeline`, with its own documentation; this package builds on it.

## The HTTP edge

An application is one pipeline from a PSR-7 request to a response, with every error answered on
the way; any PSR-7 implementation and any server speaking PSR-15 run it:

```php
$respond = new Respond($factory, $factory);   // the application's PSR-17 factories

$app = Pipeline::for(ServerRequestInterface::class, 'App')
    ->pipe(new FindPage())                                        // ResponseInterface|NoSuchPage
    ->pipeError(static fn (NoSuchPage $e): ResponseInterface => $respond->text(404, 'no such page'))
    ->pipeError(new ServerError($respond->text(500, 'Something broke.')));

Emitter::emit(new Handler($app)->handle($request));               // a front controller
```

- **`Handler`** (`RequestHandlerInterface`) runs `Pipeline<ServerRequestInterface,
  ResponseInterface, never>`: PHPStan refuses an application with an error left unanswered. An
  observer may be given, told about every stage of every request.
- **`Middleware`** (`MiddlewareInterface`) mounts a pipeline in an existing PSR-15 stack, one route
  at a time: it answers what it takes, and hands on what it gives `NotAccepted` for.
- **`Respond`**: responses from PSR-17 factories: `text()`, `html()`, `json()`, `empty()`,
  `redirect()`.
- **`ServerError`**: the last handler, answering a `BrokenPipe` with a response prepared in
  advance. It calls nothing, so PHPStan can tell it throws nothing, and the application ends with
  no error left (making a response with a factory is not code that says it throws nothing).
- **`Emitter`**: sends a response from a front controller: status, headers, body in chunks.

## HTTP messages

`Turnout\Http\Message\` is a PSR-7 and PSR-17 implementation of its own (the framework works with
any other too): `Request`, `ServerRequest`, `Response`, `Stream`, `Uri`, `UploadedFile`, and
`HttpFactory`, every PSR-17 factory in one. `HttpFactory::fromGlobals()` reads the request PHP
received (method, URI, headers, protocol, cookies, query, a form posted, files uploaded in the
shape of the form, the body to read), for a front controller:

```php
$factory = new HttpFactory();
$respond = new Respond($factory, $factory);
Emitter::emit(new Handler(App::pipeline($respond))->handle(HttpFactory::fromGlobals()));
```

The PSR-7 conformance tests (`php-http/psr7-integration-tests`) run on it with the others.

## The tooling

- **`vendor/bin/turnout view [--pipelines pipelines.php] [--port 8070] [--traces var/traces]`**:
  serves the viewer (its build is in `dist/viewer`) on the pipelines a `pipelines.php` returns
  (`return ['Users' => $pipeline, …];`), exported fresh on every request, and on the runs kept in
  a folder, to replay.
- **`vendor/bin/turnout export [--pipelines pipelines.php]`**: prints those pipelines' documents
  (`turnout.pipeline/1`) as JSON, by name.
- **`Turnout\Trace\Traces`**: runs a pipeline as `$pipeline($input)` does, and keeps the run's
  trace (`turnout.trace/1`, from the library's `Recorder`) as a file, one folder per pipeline:

  ```php
  $traces = new Traces('var/traces', Keep::Failures, values: false, most: 200);
  $response = $traces->run('Users', $app, $request, "$request->method $route");
  ```

  `Keep::Every` keeps every run, `Keep::Failures` (the default) the runs where something broke or
  that did not end with a value; at most `most` files per pipeline, the oldest removed first. An
  exception leaving the run is kept, then thrown on.

The viewer is also a project of its own, started on folders of documents wherever they come from.

## Developing it

```sh
composer install              # the library, its types and the PHPStan packages, from beside this folder until published
vendor/bin/phpunit            # the HTTP edge and messages (PSR-7 conformance too), runs kept as files, the commands
vendor/bin/phpstan analyse    # level max
```

`dist/viewer` is the viewer's build, copied in from the viewer repository (`npm run ship` there)
and committed: an application needs no Node.

## License

MIT, see `LICENSE`.
