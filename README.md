# Turnout

A web framework on Turnout's typed two-track pipelines (`turnout/pipeline`), in the making. An
application is one pipeline from a PSR-7 request to a response: routes are steps, every domain
error on the way is answered by a handler, and PHPStan checks that none is left unanswered. It runs
on any server speaking PSR-15, with the PSR-7/17 implementation the application chooses.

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

require 'vendor/autoload.php';

$factory = new Psr17Factory();
$respond = new Respond($factory, $factory);

$app = Pipeline::for(ServerRequestInterface::class, 'Hello')
    ->pipe(Pipeline::choose(
        Pipeline::for(ServerRequestInterface::class, 'Greet')
            ->pipe(Route::get('/hello/{name}'))
            ->pipe(static fn (Matched $m): ResponseInterface => $respond->text(200, "Hello, {$m->params['name']}!")),
    ))
    ->pipeError(static fn (NoneAccepted $e): ResponseInterface => $respond->text(404, 'Not found.'))
    ->pipeError(new ServerError($respond->text(500, 'Something broke.')));

$handler = new Handler($app);   // refused by PHPStan if an error were left unanswered

foreach (['/hello/ada', '/goodbye'] as $path) {
    $response = $handler->handle($factory->createServerRequest('GET', $path));
    echo $response->getStatusCode(), ' ', $response->getBody(), "\n";
}
```

```text
200 Hello, ada!
404 Not found.
```

```sh
composer require turnout/turnout
composer require nyholm/psr7 nyholm/psr7-server             # a PSR-7/17 implementation: this one, or any other
composer require --dev turnout/phpstan-extension   # Turnout's PHPStan support: errors left, routes' parameters
```

The framework uses only the PSR-7/17 interfaces: the examples use Nyholm's implementation
(`nyholm/psr7`, and `nyholm/psr7-server` for the request PHP received); Guzzle's
(`guzzlehttp/psr7`) or Laminas Diactoros work the same.

The documentation, in `docs/`:

- [Getting started](docs/getting-started.md): an application step by step, on the web, tested.
- [Routes](docs/routes.md): methods, patterns and their types, `Matched`, what PHPStan checks.
- [Responses](docs/responses.md): `Respond`, problem details (RFC 9457), `ServerError`.
- [PSR-15, PSR-7 and PSR-17](docs/psr-15.md): `Handler`, `Middleware`, the front controller, the
  PSR-7/17 implementation.
- [Tracing](docs/tracing.md): the runs kept, labeled by route, and viewed.

## The tooling

- **`vendor/bin/turnout view [--pipelines pipelines.php] [--port 8070] [--traces var/traces]`**:
  serves the viewer (its build is in `dist/viewer`) on the pipelines a `pipelines.php` returns
  (`return ['Users' => $pipeline, …];`), exported fresh on every request, and on the runs kept in
  a folder, to replay.
- **`vendor/bin/turnout export [--pipelines pipelines.php]`**: prints those pipelines' documents
  (`turnout.pipeline/1`) as JSON, by name.

The viewer is also a project of its own, started on folders of documents wherever they come from.

## Developing it

```sh
composer install              # the library and the packages it builds on, from beside this folder until published
vendor/bin/phpunit            # the edge, routes, traces, the commands, every code block of the docs
vendor/bin/phpstan analyse    # level max
```

The docs build with Sphinx (`docs/requirements.txt`), strictly: `sphinx-build -W --keep-going docs
docs/_build/html`.

`dist/viewer` is the viewer's build, copied in from the viewer repository (`npm run ship` there)
and committed: an application needs no Node.

## License

MIT, see `LICENSE`.
