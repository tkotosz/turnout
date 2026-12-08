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
  observer may be given, told about every stage of every request; and `Traces`, keeping each
  request's run (every one, or the failures: `new Handler($app, traces: new Traces('var/traces'))`),
  labeled with the route it took (`GET /users/{name}`, or `GET (no route)`), never its path.
- **`Middleware`** (`MiddlewareInterface`) mounts a pipeline in an existing PSR-15 stack, one route
  at a time: it answers what it takes, and hands on what it gives `NotAccepted` for. With
  `Traces`, it keeps the runs of the requests it answers; one it hands on is not its own.
- **`Respond`**: responses from PSR-17 factories: `text()`, `html()`, `json()`, `empty()`,
  `redirect()`, and `problem()`: problem details as RFC 9457 has them (`application/problem+json`;
  `type`, `title`, `status`, `detail`, `instance`, and members of the application's own). What
  each domain error says stays the application's, in its handlers.
- **`ServerError`**: the last handler, answering a `BrokenPipe` with a response prepared in
  advance. It calls nothing, so PHPStan can tell it throws nothing, and the application ends with
  no error left (making a response with a factory is not code that says it throws nothing).
- **`Emitter`**: sends a response from a front controller: status, headers, body in chunks.

## Routes

A route is the first step of a pipeline answering one method and path. It takes the request when
both match, and gives it on with the parameters read from the path, typed (`Matched`); otherwise it
gives `NotAccepted`, so `Pipeline::choose()` tries the next pipeline, and `NoneAccepted` (none took
it) is the application's 404:

```php
$app = Pipeline::for(ServerRequestInterface::class, 'App')
    ->pipe(Pipeline::choose(
        Pipeline::for(ServerRequestInterface::class, 'Show an order')
            ->pipe(Route::get('/users/{name}/orders/{id:int}'))
            ->pipe(new ShowOrder($orders)),   // takes Matched<array{name: string, id: int}>
        Pipeline::for(ServerRequestInterface::class, 'Create a user')
            ->pipe(Route::post('/users'))
            ->pipe(new CreateUser($users)),   // reads the body from $matched->request, as it likes
    ))
    ->pipeError(static fn (NoneAccepted $e): ResponseInterface => $respond->text(404, 'not found'))
    ->pipeError(new ServerError($respond->text(500, 'Something broke.')));
```

- **`Route::get|post|put|patch|delete($pattern)`**, `Route::of($method, $pattern)`. A `GET` route
  takes `HEAD` too.
- **Patterns**: literal segments and parameters, each a whole segment: `{name}` a string (decoded),
  `{id:int}` an integer (digits, no leading zeros, within PHP's range). A value that is not of its
  type is not accepted, as a path that does not match. A pattern that is not one is an
  `InvalidArgumentException` when the route is made, never when a request comes.
- **`Matched`**: the `request` as it came (PSR-7: the body, headers and query are the
  application's to read), the `route` (`GET /users/{name}`: no value from the path in it, so a
  label may show it), the `params`.
- **PHPStan** (with `turnout/phpstan-extension`) reads a constant pattern:
  `Route::get('/users/{name}/orders/{id:int}')` is a `Route<array{name: non-empty-string, id:
  int}>`, a step taking `Matched<array{id: string}>` after it is refused, and a pattern that is not
  one is reported where it is written.
- On the board, a route is titled by its method and pattern (`GET /users/{name}`): an object step
  given no name is titled by its `__toString()`.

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
  exception leaving the run is kept, then thrown on. Beside the runs, in `_pipelines/`, it writes
  the document of each version of a pipeline a kept run ran on, once: started on the folder, the
  viewer replays every run on the board it ran on. A label may also be a function, asked once
  the run has ended, and an observer may be told about the run beside the recorder (`Handler`
  uses both, with `Routing\RouteLabel`). `Observers` tells several observers about a run as one.

The viewer is also a project of its own, started on folders of documents wherever they come from.

## Developing it

```sh
composer install              # the library, its types and the PHPStan packages, from beside this folder until published
vendor/bin/phpunit            # the HTTP edge, routes and messages (PSR-7 conformance too), runs kept as files, the commands
vendor/bin/phpstan analyse    # level max
```

`dist/viewer` is the viewer's build, copied in from the viewer repository (`npm run ship` there)
and committed: an application needs no Node.

## License

MIT, see `LICENSE`.
