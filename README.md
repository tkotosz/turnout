# Turnout

A web framework on Turnout's typed two-track pipelines (`tkotosz/turnout-pipeline`), in the making. An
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
$respond = new Respond();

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

A new application starts from the skeleton: a project with its front controller, its application
class, and a container building the routes and steps its pipeline names by class (see
[A project](docs/projects.md)).

```sh
composer create-project tkotosz/turnout-skeleton my-api
```

In an existing project:

```sh
composer require tkotosz/turnout
composer require nyholm/psr7                        # a PSR-7/17 implementation: this one, or any other
composer require --dev tkotosz/turnout-phpstan   # Turnout's PHPStan support: errors left, routes' parameters
```

The framework uses only the PSR-7/17 interfaces, and finds the implementation installed
(`php-http/discovery`): Nyholm's (`nyholm/psr7`), Guzzle's (`guzzlehttp/psr7`), Laminas Diactoros.

The documentation, in `docs/`:

- [Getting started](docs/getting-started.md): an application step by step, on the web, tested.
- [A project](docs/projects.md): the skeleton, the kernel, the container and `config/services.php`, the environment (`APP_ENV`, `.env`), logging,
  routes and steps named by class and made by the container, the command line.
- [Routes](docs/routes.md): methods, patterns and their types, `Matched`, what PHPStan checks.
- [Request input](docs/input.md): a request read into a typed object (route, query, JSON or form, files uploaded
  body), problems by field (422), unreadable bodies (400).
- [Authentication](docs/authentication.md): credentials, `Authenticated`, 401 and 403, sessions and
  their cookie, cross-site requests.
- [Content negotiation](docs/negotiation.md): `Accept` with weights, `Negotiated`, 406.
- [Responses](docs/responses.md): `Respond`, problem details (RFC 9457), `ServerError`, a step's
  questions answered from the request (`AnswersQuestions`, 428), 405 with `Allow`, downloads,
  files and streamed bodies, responses clients may keep (`ETag`, `Cache-Control`).
- [Around the application](docs/edge.md): 304 for a client that has the response, cross-origin
  requests (`Cors`), the client's address behind trusted proxies (`ClientIp`).
- [PSR-15, PSR-7 and PSR-17](docs/psr-15.md): `Handler`, `Middleware`, the front controller, the
  PSR-7/17 implementation.
- [Tracing](docs/tracing.md): the runs kept, labeled by route, and viewed.
- [Console commands](docs/console.md): commands as pipelines on Symfony Console, their input
  objects (arguments asked for when not typed), progress bars and a step's questions answered on
  the terminal (`AnswersQuestions`, `Terminal`, `--yes`), stopping with Ctrl+C, `Outcome`, the
  steps shown as they run (`--steps`), tests and runs.

## The tooling

`vendor/bin/turnout` runs on Symfony Console: `list` lists the commands, `help <command>` explains
one. In a project's folder (one with `config/services.php`), it has the application's console
commands beside these tools:

- **`vendor/bin/turnout serve [--port 8000]`**: serves the project with PHP's built-in server.
- **`vendor/bin/turnout view [--port 8070] [--editor vscode|zed|phpstorm]`**: serves the viewer
  (its build is in `dist/viewer`) on the application and the console commands, exported fresh on
  every request, and on the
  runs its `Traces` keep, to replay. With an editor (or `TURNOUT_EDITOR`), a step's file is a
  link opening it there; with none, no links.
- **`vendor/bin/turnout export`**: prints the documents (`turnout.pipeline/1`) of the application
  and the console commands as JSON, by name.

Outside a project, `view` and `export` take the pipelines a file returns (`--pipelines
pipelines.php`, `return ['Users' => $pipeline, …];`), and `view` the runs kept in a folder
(`--traces var/traces`).

The viewer is also a project of its own, started on folders of documents wherever they come from.

## Developing it

```sh
composer install              # the library and the packages it builds on, from beside this folder until published
vendor/bin/phpunit            # the edge, routes, the kernel and container, traces, the console, every code block of the docs
vendor/bin/phpstan analyse    # level max
vendor/bin/phpcs              # code style (PSR-12); vendor/bin/phpcbf fixes it
```

The docs build with Sphinx (`docs/requirements.txt`), strictly: `sphinx-build -W --keep-going docs
docs/_build/html`.

`dist/viewer` is the viewer's build, copied in from the viewer repository (`npm run ship` there)
and committed: an application needs no Node.

## License

MIT, see `LICENSE`.
