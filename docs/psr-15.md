# PSR-15, PSR-7 and PSR-17

The framework speaks the PHP standards for HTTP: an application is answered by a PSR-15 request
handler, on PSR-7 messages made by PSR-17 factories. Any implementation of them works: the
application chooses one.

## Handler

`Handler` (a `RequestHandlerInterface`) runs the application for every request:
`Pipeline<ServerRequestInterface, ResponseInterface, never>`. Its type takes only an application
with no error left (see [Getting started](getting-started.md)); at run time, a result that is not a
response (PHPStan bypassed) is a `LogicException` naming what it was.

It may be given an observer, told about every stage of every request's run (a logger, metrics),
and `Traces`, keeping each request's run (see [Tracing](tracing.md)).

## Middleware

`Middleware` (a `MiddlewareInterface`) mounts a pipeline in an existing PSR-15 stack: it answers
the requests its pipeline takes, and hands the others to the next handler. Its pipeline may end
with `NotAccepted`, a request not its own, as a route gives:

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Turnout\Http\Middleware;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

require 'vendor/autoload.php';

$factory = new Psr17Factory();
$respond = new Respond();

// the application there already: answers everything else
$existing = new class ($respond) implements RequestHandlerInterface {
    public function __construct(private readonly Respond $respond)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->respond->text(200, 'the existing application');
    }
};

$orders = new Middleware(
    Pipeline::for(ServerRequestInterface::class, 'Orders')
        ->pipe(Route::get('/orders/{id:int}'))
        ->pipe(static fn (Matched $m): ResponseInterface => $respond->text(200, "order {$m->params['id']}"))
        ->pipeError(new ServerError($respond->text(500, 'Something broke.'))),
);

foreach (['/orders/7', '/about'] as $path) {
    echo $path, ': ', $orders->process($factory->createServerRequest('GET', $path), $existing)->getBody(), "\n";
}
```

```text
/orders/7: order 7
/about: the existing application
```

## Middleware around the application

A project lists the PSR-15 middleware every request goes through before its application: a class
implementing `Middlewares`, named in `config/services.php` (`Middlewares::class => Stack::class`),
gives their classes in order, and the container makes each one. The first listed sees the request
first and the response last. For what the whole application needs and its pipeline should not
carry: a correlation id read from a header and kept for the logs, a tracing span, a request
counter. A middleware may answer itself, without passing the request on.

```php
<?php

declare(strict_types=1);

use Psr\Http\Server\MiddlewareInterface;
use Turnout\Http\Middlewares;

require 'vendor/autoload.php';

/** The middleware of a project, in order: the first sees each request first. */
final readonly class Stack implements Middlewares
{
    /** @return list<class-string<MiddlewareInterface>> */
    public function middlewares(): array
    {
        return [];
    }
}

echo count(new Stack()->middlewares()), " middleware\n";
```

```text
0 middleware
```

`Kernel::handle()` and `Kernel::serve()` answer through them; without `Middlewares` defined the
application answers alone. `Turnout\Http\Stack` is the same on its own: a list of middleware in
front of any request handler, `new Stack([$correlation, $tracing], $handler)`.

## A front controller

In a project, the front controller is `Kernel::boot(dirname(__DIR__))->serve()`: the kernel
builds the application and hands it to `Server::serve()` (see [A project](projects.md)).

`Server::serve($app)` is a front controller in one call: the request PHP received (its method,
URI, headers, query, form, cookies, files and body), answered by a `Handler`, the response sent by
`Emitter::emit()` (its status, its headers, its body in chunks). It takes `Traces` and an observer
as `Handler` does, and a request read some other way (`request:`). See
[Getting started](getting-started.md#on-the-web).

## The messages

The framework uses only the PSR-7 and PSR-17 interfaces: the application installs the
implementation it likes (`nyholm/psr7`, `guzzlehttp/psr7`, Laminas Diactoros, …), and
`php-http/discovery` finds it, for `Server::serve()` reading the request and for `new Respond()`.
Given factories are used instead: `new Respond($responseFactory, $streamFactory)`, and
`Server::serve($app, request: …)` with a request made any way. The examples here make their
requests with Nyholm's `Psr17Factory`.
