# A project

An application usually starts as a project made from the skeleton. In it:
- the front controller is written once and never edited;
- the application is a class, and its routes are classes;
- the pipelines name their routes, steps and handlers by class, and a container builds them, each
  with what its constructor takes.

The application stays one pipeline, written out from request to response. Nothing is found by
scanning: a route answers requests because the application lists it.

## Creating one

```sh
composer create-project tkotosz/turnout-skeleton my-api
cd my-api
vendor/bin/turnout serve      # then: curl -d name=ada http://127.0.0.1:8000/visits
```

The skeleton's example is small (it greets a visitor and counts the visits: "Hello, ada! This is
your 3rd visit."), but laid out as an application grows, in layers:

```text
my-api/
  public/index.php            the front controller
  config/services.php         the application's class, and how to build what the container can't
  src/Domain/                 the model, and the interfaces of what it needs (Visits)
  src/Application/Visit/      a use case: a command in, a domain result or domain errors out
  src/Infrastructure/         adapters of the domain's interfaces (InMemoryVisits, FileVisits)
  src/Presentation/Http/      the application over HTTP: Api.php, and an endpoint per use case
  src/Presentation/Cli/       the console commands: Cli.php, and a command per use case
  features/                   the business rules, as scenarios (Behat)
  tests/                      unit, port, contract and end-to-end tests (see Testing an application)
  var/traces/                 the runs kept
```

The layers are the application's own choice: the framework asks only for the front controller,
`config/services.php`, and an `Application` class.

## The front controller

```{code-block} php
:caption: public/index.php

<?php

declare(strict_types=1);

use Turnout\Kernel;

require __DIR__ . '/../vendor/autoload.php';

Kernel::boot(dirname(__DIR__))->serve();
```

`Kernel::boot()` reads the project's `config/services.php` and makes the container. `serve()` then
does four things:
1. it asks the container for the application, and the container for each class its pipeline
   names;
2. it reads the request PHP received;
3. it has the application answer the request;
4. it sends the response.

## The application

```{code-block} php
:caption: src/Presentation/Http/Api.php

<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Presentation\Http\Visit\VisitEndpoint;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Application;
use Turnout\Http\NoSuchRoute;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

/** The whole application over HTTP: its endpoints (the first whose route takes the request answers it), then what is left, answered. */
final readonly class Api implements Application
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, never> */
    public function pipeline(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'My API')
            ->pipe(Pipeline::choose(
                VisitEndpoint::class,
            ))
            ->pipeError(NoSuchRoute::class)
            ->pipeError(ServerError::class);
    }
}
```

`Application` asks for one method, `pipeline()`, and its type leaves no error: PHPStan refuses an
application with an error unanswered. Two answers come with the framework:
- `NoSuchRoute` answers a request no route takes with a 404 problem;
- `ServerError` answers an exception in any step with a 500 problem, made in advance (see
  [Responses](responses.md#when-something-broke)). Given as an object, it takes the response to
  give instead: `new ServerError($respond->text(500, 'Something broke.'))`.

## Classes named, made by the container

A pipeline names its routes, steps and handlers by class (`VisitEndpoint::class`), and the kernel has
the container make them when it builds the application, with `Pipelines`: it calls the
pipeline's `resolve()` with the container (see the library's "Steps named by class"). So a
class's dependencies are its own business: a route does not take its steps in its constructor to
hand them on, and the application does not take its routes.

- A class whose `__invoke()` takes nothing and returns a pipeline (a route) stands for the
  pipeline it makes, wherever it is named: in `choose`, and where a step or a handler goes too
  (`->pipeError(AnswerConflict::class)`, a flow several routes share).
- Objects go beside class names: `Route::get('/hello/{name}')` is one, and so is a step given
  something by hand.
- The application is built once, before the first request, and every class it names is built
  then: a class the container can't build fails at once, naming the chain of classes that led to
  it ("Cannot build App\SignUp\SaveUser → App\Database: …").
- Anything else running a pipeline (a test, a worker) asks the container for the same
  `Pipelines`. `$pipelines->run(SignUp::class, $newUser)` runs the pipeline a class makes on an
  input, the class named as where a pipeline names it, its run kept and observed as the kernel's
  are (see [Tracing](tracing.md#outside-the-kernel)); `$pipelines->resolve(VisitEndpoint::class)`
  gives it ready to run. Both take a pipeline built by hand as well. With
  `tkotosz/turnout-phpstan`, a class named is typed as the pipeline it makes: the input it takes,
  the value and the errors it gives. `$pipelines->with([SignUp::class => $standIn])` gives a
  `Pipelines` where that class's pipeline is replaced, wherever it is named, for a test of the way
  in that names it (see [Testing an application](testing.md#port-tests)).
- PHPStan reads a class named as its object (with `tkotosz/turnout-phpstan`): the types are the
  ones the objects would give, and a step that does not fit is reported where it is named.
- **Name a step for what it does, a value or an error for what it is.** A step is a verb
  (`SaveAccount`, `RespondCreated`, `AnswerConflict`, `ToNewUser` for reading input into a
  command), a value or an error a noun (`NewUser`, `UserAlreadyExists`). The viewer draws a
  pipeline by these names: named so, a board reads as what happens.

## A route

A route is a class that makes its pipeline: `__invoke()` returns its flow, its steps named by
class. The application names it in `choose`. In the skeleton a route is an endpoint: it reads
the request into a use case's command, runs the use case, and answers what it gives.

```{code-block} php
:caption: src/Presentation/Http/Visit/VisitEndpoint.php

<?php

declare(strict_types=1);

namespace App\Presentation\Http\Visit;

use App\Application\Visit\Data\Visitor;
use App\Application\Visit\Visit;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Input\BadRequest;
use Turnout\Http\Input\MapRequest;
use Turnout\Http\Input\UnprocessableInput;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** POST /visits: the visitor read from the request, the use case run, the greeting answered with 201; a name refused with 422. */
final readonly class VisitEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Visit endpoint')
            ->pipe(Route::post('/visits'))
            ->pipe(MapRequest::to(Visitor::class))
            ->pipe(Visit::class)
            ->pipe(RespondGreeting::class)
            ->pipeError(AnswerInvalidName::class)
            ->pipeError(UnprocessableInput::class)
            ->pipeError(BadRequest::class);
    }
}
```

Adding a route takes two edits, and a test:
1. write its class;
2. name it in the application's `choose`;
3. its port test (see [Testing an application](testing.md#port-tests)).

## The services

The container is [`tkotosz/container`](https://github.com/tkotosz/container), a small PSR-11
container of its own package (its README compares it with the others). It autowires: it creates
a class by reading its constructor, so most classes need no configuration. Each parameter gets the
service its class or interface names, else its default value, else null when it is nullable.

Every service is created once and shared. `config/services.php` returns definitions for what
autowiring can't handle, keyed by the id asked for (a class or interface name):
- **a class name**: an alias (`Mailer::class => SmtpMailer::class`), the same service under both
  ids. A string is always an alias, never a value;
- **a closure**: a factory, called once with the container; what it returns is the service;
- **any other object**: the service as it is (a test double, a frozen clock).

The container provides itself: a parameter typed `Container` or `ContainerInterface` gets it.

```{code-block} php
:caption: config/services.php

<?php

declare(strict_types=1);

use App\Domain\Visits;
use App\Infrastructure\FileVisits;
use App\Presentation\Cli\Cli;
use App\Presentation\Http\Api;
use Psr\Log\LoggerInterface;
use Tkotosz\Container\Container;
use Turnout\Application;
use Turnout\Console\Commands;
use Turnout\Environment;
use Turnout\Log\StreamLogger;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// What autowiring can't handle: every other class is created from its constructor.
return [
    // the application the kernel runs, and the console commands vendor/bin/turnout lists
    Application::class => Api::class,
    Commands::class => Cli::class,

    // where visits are counted: a JSON file, VISITS_FILE (.env: var/visits.json)
    Visits::class => static function (Container $c): Visits {
        $file = $c->get(Environment::class)->variable('VISITS_FILE') ?? 'var/visits.json';

        return new FileVisits(str_starts_with($file, '/') ? $file : dirname(__DIR__) . "/$file");
    },

    // the runs kept, to replay in the viewer (vendor/bin/turnout view): in development every run,
    // its values with secrets masked; elsewhere the failed runs only, without values. 200 at
    // most, the oldest removed first; files given relative to the project
    Traces::class => static fn (Container $c): Traces => $c->get(Environment::class)->isDevelopment()
        ? new Traces(dirname(__DIR__) . '/var/traces', Keep::Every, values: true, root: dirname(__DIR__))
        : new Traces(dirname(__DIR__) . '/var/traces', Keep::Failures, root: dirname(__DIR__)),

    // what breaks, logged: one line on the error output
    LoggerInterface::class => static fn (): LoggerInterface => new StreamLogger(),
];
```

The kernel asks the container for:
- `Application`: the class to run, for requests;
- `Commands`: the console commands, when it is defined (see [Console commands](console.md));
- `Traces`: kept runs, when it is defined (see [Tracing](tracing.md));
- an `Observer`: told about every run, when it is defined (of the run as a whole too, when it
  implements `ObservesRuns`: see [Tracing](tracing.md#the-run-as-a-whole));
- a `LoggerInterface`: when it is defined, a step that throws is logged as an error (`LogFailures`):
  the step, where it is written, the exception, the run's id. `StreamLogger` writes a line to the
  error output; Monolog, or any PSR-3 logger, does as well;
- `Cors`: the cross-origin requests allowed, when it is defined (see
  [Around the application](edge.md));
- `Middlewares`: the PSR-15 middleware every request goes through before the application, when it
  is defined (see [PSR-15](psr-15.md#middleware-around-the-application)).

## The environment

The kernel reads where the application runs before anything else, and puts it in the container
as `Environment`:
- **`APP_ENV`**: `dev`, `test` or `prod` (`$environment->isDevelopment()`,
  `isProduction()`); with none, `prod`, so what is kept or shown only in development stays off
  until asked for.
- **`.env` files**, when the project has a `.env`: `.env`, `.env.local`, `.env.$APP_ENV`,
  `.env.$APP_ENV.local`, read in that order (symfony/dotenv). A variable the real environment has
  always wins. The skeleton commits `.env` (`APP_ENV=dev`) and ignores `.env.local`, where a
  machine's own settings go; a server sets real variables.
- **A setting** is read where it is used, in a factory:
  `static fn (Container $c): Database => new Database((string) $c->get(Environment::class)->variable('DATABASE_URL'))`.

A test gives its own environment with the services: `Kernel::boot($root, [Environment::class =>
new Environment('test')])`.

When something can't be built, the error names the chain of entries that led to it:

```php
<?php

declare(strict_types=1);

namespace App;

use Tkotosz\Container\CannotBuild;
use Tkotosz\Container\Container;

require 'vendor/autoload.php';

interface Mailer
{
    public function send(string $to, string $text): string;
}

final class Outbox implements Mailer
{
    public function send(string $to, string $text): string
    {
        return "to $to: $text";
    }
}

final readonly class Welcome
{
    public function __construct(private Mailer $mailer, private string $greeting = 'Welcome')
    {
    }

    public function __invoke(string $email): string
    {
        return $this->mailer->send($email, "$this->greeting!");
    }
}

final readonly class Database
{
    public function __construct(public string $url)
    {
    }
}

final readonly class Reports
{
    public function __construct(public Database $database)
    {
    }
}

$container = new Container([Mailer::class => Outbox::class]);

echo $container->get(Welcome::class)('ada@example.com'), "\n";

try {
    $container->get(Reports::class);
} catch (CannotBuild $e) {
    echo $e->getMessage(), "\n";
}
```

```text
to ada@example.com: Welcome!
Cannot build App\Reports → App\Database: its parameter $url (string) has no default value: give the class a definition
```

## Testing it

The kernel is a PSR-15 request handler, so a test boots the project and hands it requests: no
server is needed. The services given to `boot()` go over the project's, so a test can replace a
part (a store in memory, a clock that is fixed), or take one away with null
(`[Traces::class => null]` keeps no runs); `container()` gives the container so built, and
`Pipelines` runs a use case, an endpoint or a command on it. How the skeleton tests an
application, in five kinds of tests, is in [Testing an application](testing.md).

## The command line

`vendor/bin/turnout`, run in the project's folder, has the framework's tools and the application's
console commands (see [Console commands](console.md)). `vendor/bin/turnout list` lists them, and
`vendor/bin/turnout help <command>` explains one. The tools:
- **`vendor/bin/turnout serve [--port 8000]`**: serves the project with PHP's built-in server.
- **`vendor/bin/turnout view [--port 8070] [--editor vscode|zed|phpstorm]`**: the viewer
  (`tkotosz/turnout-viewer`, a development dependency). It draws the application and the console commands, lists the runs its `Traces` kept, and replays
  each one. With an editor (or `TURNOUT_EDITOR`), a step's file opens in it
  ([The viewer](viewer.md)).
- **`vendor/bin/turnout export`**: prints the documents (`turnout.pipeline/1`) of the application
  and the console commands as JSON, by name.
- **`vendor/bin/turnout map [<filter>] [--no-files]`**: the application's routes and console
  commands as compact text, a block each, with where each stage is written
  ([Working with a coding agent](coding-agent.md)).
- **`vendor/bin/turnout runs [--failed]`** and **`vendor/bin/turnout run <id> [--full]`**: the
  runs its `Traces` kept, one line each, and one run stage by stage
  ([Working with a coding agent](coding-agent.md#the-runs-kept)).
- **`vendor/bin/turnout shell [--services <file>] [--execute <code> [--json]]`**: a PHP prompt in the
  project (`psy/psysh`, a development dependency), its container and pipelines at hand, `run()`
  running a use case ([The shell](shell.md)).
- **`vendor/bin/turnout plan [--port 8071]`**: the planner (`tkotosz/turnout-viewer`, a
  development dependency): a new pipeline planned on a board, then its code written once
  ([Planning a pipeline](planning.md)).

## Without a project

The kernel is a convenience over parts that work on their own:
- `Handler` answers requests with an application built any way;
- `Server::serve()` is a front controller in one call;
- `Middleware` mounts a pipeline in another PSR-15 stack.

[PSR-15, PSR-7 and PSR-17](psr-15.md) shows each: a pipeline answering requests without a
project, or inside another framework's stack.
