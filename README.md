# Turnout

[![License](https://poser.pugx.org/tkotosz/turnout/license)](https://packagist.org/packages/tkotosz/turnout)
[![Latest Stable Version](https://poser.pugx.org/tkotosz/turnout/version)](https://packagist.org/packages/tkotosz/turnout)
[![CI](https://github.com/tkotosz/turnout/actions/workflows/ci.yml/badge.svg)](https://github.com/tkotosz/turnout/actions/workflows/ci.yml)
[![Documentation](https://readthedocs.org/projects/turnout/badge/?version=latest)](https://turnout.readthedocs.io/)

A web framework on Turnout's typed two-track pipelines (`tkotosz/turnout-pipeline`). An
application is one pipeline from a PSR-7 request to a response: routes are steps, every domain
error on the way is answered by a handler, and PHPStan checks that none is left unanswered. It runs
on any server speaking PSR-15, with the PSR-7/17 implementation the application chooses.

The two tracks are railway-oriented programming, from Scott Wlaschin's talk and article
[Railway Oriented Programming](https://fsharpforfunandprofit.com/rop/) (F# for Fun and Profit):
functions with two tracks, composed so that the error track runs past the steps to where errors
are handled. The library's [Where it comes from](https://turnout-pipeline.readthedocs.io/en/latest/fsharp.html)
maps its names to the F# ones.

A new application starts from the skeleton: a project with its front controller, its application
class, and a container building the routes and steps its pipeline names by class (see
[A project](docs/projects.md)).

```sh
composer create-project tkotosz/turnout-skeleton my-api
```

A larger application to read and run: [the demo](https://github.com/tkotosz/turnout-demo), a users API
with eight use cases, four of them console commands too (`composer create-project
tkotosz/turnout-demo`).

An endpoint is a class giving its pipeline: its route, then the steps it runs, named by class and
built by the container:

<!-- file: docs/example/src/Presentation/Http/Hello/HelloEndpoint.php -->
```php
<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Hello;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /hello/{name}: a greeting. */
final readonly class HelloEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Hello endpoint')
            ->pipe(Route::get('/hello/{name}'))
            ->pipe(SayHello::class);
    }
}
```

<!-- file: docs/example/src/Presentation/Http/Hello/SayHello.php -->
```php
<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Hello;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;

/** Greets the name the route read from the path. */
final readonly class SayHello
{
    public function __construct(private Respond $respond)
    {
    }

    /** @param Matched<array{name: non-empty-string}> $matched */
    public function __invoke(Matched $matched): ResponseInterface
    {
        return $this->respond->text(200, "Hello, {$matched->params['name']}!");
    }
}
```

The application lists its endpoints, and answers what none of them takes (404) and an exception in
any step (500). PHPStan refuses it while an error is left unanswered:

<!-- file: docs/example/src/Presentation/Http/Api.php -->
```php
<?php

declare(strict_types=1);

namespace Example\Presentation\Http;

use Example\Presentation\Http\AddRows\AddRowsEndpoint;
use Example\Presentation\Http\Auth\MyOrderEndpoint;
use Example\Presentation\Http\CreateUser\CreateUserEndpoint;
use Example\Presentation\Http\GetUser\GetUserEndpoint;
use Example\Presentation\Http\Hello\HelloEndpoint;
use Example\Presentation\Http\ImportUsers\ImportUsersEndpoint;
use Example\Presentation\Http\JoinTeam\JoinTeamEndpoint;
use Example\Presentation\Http\ListUsers\ListUsersEndpoint;
use Example\Presentation\Http\Notes\NoteEndpoint;
use Example\Presentation\Http\Orders\GetOrderEndpoint;
use Example\Presentation\Http\RemoveUsers\RemoveUsersEndpoint;
use Example\Presentation\Http\Session\SignInEndpoint;
use Example\Presentation\Http\Session\SignOutEndpoint;
use Example\Presentation\Http\Session\WhoAmIEndpoint;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Application;
use Turnout\Http\Auth\Forbidden;
use Turnout\Http\Auth\SameOrigin;
use Turnout\Http\NoSuchRoute;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

/** The whole application over HTTP: its endpoints (the first whose route takes the request answers it), then what is left, answered. */
final readonly class Api implements Application
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, never> */
    public function pipeline(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Example API')
            ->pipe(SameOrigin::class)
            ->pipe(Pipeline::choose(
                HelloEndpoint::class,
                ListUsersEndpoint::class,
                GetUserEndpoint::class,
                CreateUserEndpoint::class,
                ImportUsersEndpoint::class,
                RemoveUsersEndpoint::class,
                GetOrderEndpoint::class,
                MyOrderEndpoint::class,
                AddRowsEndpoint::class,
                JoinTeamEndpoint::class,
                SignInEndpoint::class,
                WhoAmIEndpoint::class,
                SignOutEndpoint::class,
                NoteEndpoint::class,
            ))
            ->pipeError(Forbidden::class)
            ->pipeError(NoSuchRoute::class)
            ->pipeError(ServerError::class);
    }
}
```

A test runs the endpoint on a request, on the application's own container:

<!-- file: docs/example/tests/Ports/Http/HelloEndpointTest.php -->
```php
<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Presentation\Http\Hello\HelloEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

final class HelloEndpointTest extends TestCase
{
    public function testItGreetsTheNameInThePath(): void
    {
        $answer = TestContainer::create()->get(Pipelines::class)
            ->run(HelloEndpoint::class, Requests::get('/hello/ada'));

        self::assertSame(200, Responses::status($answer));
        self::assertSame('Hello, ada!', (string) Responses::of($answer)->getBody());
    }

    public function testAnotherPathIsNotItsToAnswer(): void
    {
        $answer = TestContainer::create()->get(Pipelines::class)
            ->run(HelloEndpoint::class, Requests::get('/goodbye'));

        self::assertInstanceOf(NotAccepted::class, $answer);
    }
}
```

These are files of the example application in `docs/example/`, tested with the framework.

In an existing project:

```sh
composer require tkotosz/turnout
composer require nyholm/psr7                        # a PSR-7/17 implementation: this one, or any other
composer require --dev tkotosz/turnout-phpstan   # Turnout's PHPStan support: errors left, routes' parameters
composer require --dev tkotosz/turnout-viewer    # the viewer and the planner, for `turnout view` and `turnout plan`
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
  questions answered from the request (`Pipeline::answering()`, 428), 405 with `Allow`, downloads,
  files and streamed bodies, responses clients may keep (`ETag`, `Cache-Control`).
- [Around the application](docs/edge.md): 304 for a client that has the response, cross-origin
  requests (`Cors`), the client's address behind trusted proxies (`ClientIp`).
- [PSR-15, PSR-7 and PSR-17](docs/psr-15.md): `Handler`, `Middleware`, the front controller, the
  PSR-7/17 implementation.
- [Tracing](docs/tracing.md): turning it on and off, what is kept (every run or the failures,
  values, secrets masked), where the files go.
- [The viewer](docs/viewer.md): the boards, the runs replayed, trying a scenario, the scratchpad
  (a piece of code run beside the boards), `turnout view` and its options, `turnout export`.
- [Planning a pipeline](docs/planning.md): the planner (`turnout plan`), a new pipeline planned on
  a board from the project's components, new components and new types (data classes, domain
  errors) added, then its code and its test stubs written once by Generate, and checked by the
  project's PHPCS and PHPStan.
- [Working with a coding agent](docs/coding-agent.md): the application as compact text
  (`turnout map`), the runs kept as text (`turnout runs`, `turnout run <id>`).
- [The shell](docs/shell.md): a PHP prompt in the project (`turnout shell`, on PsySH), its
  container and pipelines at hand, `run()` summing a run up, a services file laid over the
  project's (`--services`), one line run with `--execute` (answering JSON with `--json`), the
  scratchpad in the viewer.
- [Console commands](docs/console.md): commands as pipelines on Symfony Console, their input
  objects (arguments asked for when not typed), progress bars and a step's questions answered on
  the terminal (`AnswersQuestions`, `Terminal`, a command's own `--yes`), stopping with Ctrl+C,
  `Outcome` (exit codes of an application's own, tables written as text, CSV or JSON with `--format`), tags and a
  guard asked before every command, the steps shown as they run (`--steps`), tests
  (`CommandLines`) and runs.
- [Command-line applications](docs/command-line-apps.md): an application's own binary
  (`Console::standalone()`, its name and version), shipped as a phar built with Box, exit codes,
  the binary tested as a process.

## The tooling

`vendor/bin/turnout` runs on Symfony Console: `list` lists the commands, `help <command>` explains
one. In a project's folder (one with `config/services.php`), it has the application's console
commands beside these tools:

- **`vendor/bin/turnout serve [--port 8000]`**: serves the project with PHP's built-in server.
- **`vendor/bin/turnout view [--port 8070] [--editor vscode|zed|phpstorm]`**: serves the viewer
  (`tkotosz/turnout-viewer`, a development dependency) on the application and the console
  commands, exported fresh on every request, and on the runs its `Traces` keep, to replay. With an
  editor (or `TURNOUT_EDITOR`), a step's file is a link opening it there; with none, no links.
  With Behat, a scenario is tried there, run as the application tests run; with PsySH, a piece of
  code is run in its scratchpad, as `turnout shell --execute` runs it.
- **`vendor/bin/turnout export`**: prints the documents (`turnout.pipeline/1`) of the application
  and the console commands as JSON, by name.
- **`vendor/bin/turnout map [<filter>] [--no-files]`**: the application's routes and console
  commands as compact text, a block each: the stages in order, the errors they give (`✗`), the
  stages that may throw (`⚡`), the errors answered, and where each stage is written.
- **`vendor/bin/turnout runs [--failed] [--examples] [--limit 20]`**: the runs kept, the newest
  first, one line each: failed or not, the id, the label, how it ended, how long it took.
- **`vendor/bin/turnout run <id> [--full]`**: one run kept, stage by stage, with the rail each
  ended on, its time, its values when kept, and where a stage threw.
- **`vendor/bin/turnout shell [--services <file>] [--execute <code> [--json]]`**: a PHP prompt in the
  project (`psy/psysh`, a development dependency), its container (`$container`), its `Pipelines`
  (`$pipelines`) and `run(Visit::class, $input)` at hand, the project's classes by their short
  names; a services file laid over `config/services.php` (`tests/services.php`: the in-memory
  adapters); one piece of code run, its result shown, with `--execute`, or answered as one line
  of JSON with `--json` (the result as HTML, what it printed and threw, the runs it kept).
- **`vendor/bin/turnout plan [--port 8071]`**: serves the planner (`tkotosz/turnout-viewer`, a
  development dependency) on the project: a new pipeline planned on a board from the project's
  components, then its class, an empty class for each new component, its new types and its test
  stubs written once. Refused when `APP_ENV` is `prod`.

Outside a project, `view`, `export` and `map` take the pipelines a file returns (`--pipelines
pipelines.php`, `return ['Users' => $pipeline, …];`), and `view`, `runs` and `run` the runs kept in
a folder (`--traces var/traces`).

The viewer is a package of its own ([tkotosz/turnout-viewer](https://github.com/tkotosz/turnout-viewer)):
`vendor/bin/turnout-viewer <folder> …` starts it on folders of documents, wherever they come from.

## Developing it

```sh
composer install
vendor/bin/phpunit            # the edge, routes, the kernel and container, traces, the console, every code block of the docs
vendor/bin/phpstan analyse    # level max
vendor/bin/phpcs              # code style (PSR-12, classes imported with use); vendor/bin/phpcbf fixes it
composer docs:sync            # README.md's copies of docs/example/ files, made as the files are
```

The docs' code is the example application in `docs/example/`, tested with the framework: the pages
include its files when they build. README.md can't include them, so it holds copies, each under a
`<!-- file: … -->` marker; a test fails when one differs from its file, and `composer docs:sync`
copies them again.

The docs build with Sphinx (`docs/requirements.txt`), strictly: `sphinx-build -W --keep-going docs
docs/_build/html`.

## License

MIT, see `LICENSE`.
