# PSR-15, PSR-7 and PSR-17

The framework speaks the PHP standards for HTTP: an application is answered by a PSR-15 request
handler, on PSR-7 messages made by PSR-17 factories. Any implementation of them works; the
framework has one of its own.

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

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Turnout\Http\Message\HttpFactory;
use Turnout\Http\Middleware;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

require 'vendor/autoload.php';

$factory = new HttpFactory();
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

`HttpFactory::fromGlobals()` reads the request PHP received: its method, URI, headers and
protocol, the cookies, the query's parameters, a form posted, the files uploaded (in the shape of
the form), and the body to read. `Emitter::emit()` sends a response: its status, its headers, its
body in chunks. See [Getting started](getting-started.md#on-the-web).

## The framework's messages

`Turnout\Http\Message\` implements PSR-7 and PSR-17: `Request`, `ServerRequest`, `Response`,
`Stream`, `Uri`, `UploadedFile`, and `HttpFactory`, every PSR-17 factory in one. The PSR-7
conformance tests (`php-http/psr7-integration-tests`) run on them. Another implementation
(`nyholm/psr7`, `guzzlehttp/psr7`, Laminas Diactoros) works the same: the framework uses only the
interfaces.
