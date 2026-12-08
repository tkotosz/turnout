# A project

An application usually starts as a project made from the skeleton. In it:
- the front controller is written once and never edited;
- the application is a class, and its routes are classes beside it;
- a container builds them all, each with what its constructor takes.

The application stays one pipeline, written out from request to response. Nothing is found by
scanning: a route answers requests because the application lists it.

## Creating one

```sh
composer create-project turnout/skeleton my-api
cd my-api
vendor/bin/turnout serve      # then open http://127.0.0.1:8000/hello/ada
```

```text
my-api/
  public/index.php        the front controller
  config/services.php     the application's class, and how to build what the container can't
  src/Api.php             the application: its routes, then the errors they give, answered
  src/Hello/SayHello.php  a route: GET /hello/{name}
  src/Hello/Greet.php     its step: the greeting
  tests/ApiTest.php       requests answered through the kernel
  var/traces/             the runs kept
```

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
1. it asks the container for the application;
2. it reads the request PHP received;
3. it has the application answer the request;
4. it sends the response.

## The application

```{code-block} php
:caption: src/Api.php

<?php

declare(strict_types=1);

namespace App;

use App\Hello\SayHello;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Application;
use Turnout\Http\NoSuchRoute;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

/** The whole application: its routes (the first that takes the request answers it), then the errors they give, answered. */
final readonly class Api implements Application
{
    public function __construct(private SayHello $sayHello)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, never> */
    public function pipeline(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'My API')
            ->pipe(Pipeline::choose(
                $this->sayHello,
            ))
            ->pipeError(new NoSuchRoute())
            ->pipeError(new ServerError());
    }
}
```

`Application` asks for one method, `pipeline()`, and its type leaves no error: PHPStan refuses an
application with an error unanswered. Two answers come with the framework:
- `NoSuchRoute` answers a request no route takes with a 404 problem;
- `ServerError` answers an exception in any step with a 500 problem, made in advance (see
  [Responses](responses.md#when-something-broke)).

## A route

A route is a class that makes its pipeline: what it needs comes in through its constructor, and
`__invoke()` returns its flow. `choose` takes it as it is, and calls it once when the application
is built. A flow several routes share (answering a conflict, say) is a class of the same shape;
where a step goes (`pipeError`, `pipe`), it is called: `->pipeError(($this->answerConflict)())`.

```{code-block} php
:caption: src/Hello/SayHello.php

<?php

declare(strict_types=1);

namespace App\Hello;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** GET /hello/{name}: a greeting for the name in the path. */
final readonly class SayHello
{
    public function __construct(private Greet $greet)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Say hello')
            ->pipe(Route::get('/hello/{name}'))
            ->pipe($this->greet);
    }
}
```

Adding a route takes two edits:
1. write its class;
2. add it to the application: a constructor parameter, and a line in `choose`.

## The services

The container builds a class from its constructor:
- a parameter typed with a class or an interface gets the container's entry for that type;
- any other parameter gets its default value, or null when it takes null.

Each entry is built once. `config/services.php` covers what the container can't build that way.
It returns definitions, keyed by the name asked for:
- **a class name**: that class is built instead (an interface and the class answering it);
- **a closure**: called once with the container; its result is the entry;
- **any other object**: the entry, as it is.

```{code-block} php
:caption: config/services.php

<?php

declare(strict_types=1);

use App\Api;
use Turnout\Application;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// What the container can't build from a constructor alone: anything else is built by giving
// each constructor parameter what its type names.
return [
    // the application the kernel runs
    Application::class => Api::class,

    // every request's run kept, to replay in the viewer (vendor/bin/turnout view): its values left
    // out, 200 at most, the oldest removed first; Keep::Failures keeps the runs where something broke
    Traces::class => static fn (): Traces => new Traces(dirname(__DIR__) . '/var/traces', Keep::Every),
];
```

The kernel asks the container for:
- `Application`: the class to run, always;
- `Traces`: kept runs, when it is defined (see [Tracing](tracing.md));
- an `Observer`: told about every run, when it is defined.

Settings come from the environment, read where they are used:
`static fn (): Database => new Database((string) getenv('DATABASE_URL'))`.

When something can't be built, the error names the chain of entries that led to it:

```php
<?php

declare(strict_types=1);

namespace App;

use Turnout\Container\CannotBuild;
use Turnout\Container\Container;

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
Cannot build App\Reports → App\Database: its parameter $url (string) has no default value: give the class a definition (config/services.php)
```

## Testing it

The kernel is a PSR-15 request handler, so a test boots the project and hands it requests. No
server is needed. The services given to `boot()` go over the project's, so a test can replace a
part (a store that is down, a clock that is fixed), or take one away with null
(`[Traces::class => null]` keeps no runs).

```{code-block} php
:caption: tests/ApiTest.php

<?php

declare(strict_types=1);

namespace App\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Turnout\Kernel;

final class ApiTest extends TestCase
{
    public function testAGreetingForTheNameInThePath(): void
    {
        $response = Kernel::boot(dirname(__DIR__))->handle(new Psr17Factory()->createServerRequest('GET', '/hello/ada'));

        self::assertSame([200, '{"greeting":"Hello, ada!"}'], [$response->getStatusCode(), (string) $response->getBody()]);
    }
}
```

A step is tested on its own too, built by hand: `new Greet(new Respond())`.

## The command line

Run these in the project's folder:
- **`vendor/bin/turnout serve [--port 8000]`**: serves the project with PHP's built-in server.
- **`vendor/bin/turnout view [--port 8070]`**: the viewer. It draws the application, lists the
  runs its `Traces` kept, and replays each one.
- **`vendor/bin/turnout export`**: prints the application's document (`turnout.pipeline/1`) as
  JSON.

## Without a project

The kernel is a convenience over parts that work on their own:
- `Handler` answers requests with an application built any way;
- `Server::serve()` is a front controller in one call;
- `Middleware` mounts a pipeline in another PSR-15 stack.

[Getting started](getting-started.md) builds an application that way, all in one file. See also
[PSR-15, PSR-7 and PSR-17](psr-15.md).
