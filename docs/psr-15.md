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
$respond = new Respond($factory, $factory);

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

## A front controller

A front controller reads the request PHP received into a PSR-7 server request (with Nyholm's,
`nyholm/psr7-server`'s `ServerRequestCreator`; Guzzle's `ServerRequest::fromGlobals()`; Laminas
Diactoros' `ServerRequestFactory::fromGlobals()`), has the `Handler` answer it, and sends the
response with `Emitter::emit()`: its status, its headers, its body in chunks. See
[Getting started](getting-started.md#on-the-web).

## The messages

The framework uses only the PSR-7 and PSR-17 interfaces: the application installs the
implementation it likes, and gives its factories to `Respond`. The examples here use Nyholm's
(`nyholm/psr7`, one `Psr17Factory` for every factory); Guzzle's (`guzzlehttp/psr7`) and Laminas
Diactoros work the same.
