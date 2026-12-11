# Around the application

Some things are about every response, a 404 included, rather than one route's flow. The `Handler`
does them around the application's pipeline, and the project names them in
`config/services.php`, so nothing is hidden.

## A response the client has already

A `GET` or `HEAD` answered 200 with an `ETag` (`$respond->cached(...)`, see
[Responses](responses.md)) becomes 304 Not Modified, with no body, when the request's
`If-None-Match` names that `ETag` (compared weakly: `W/"x"` and `"x"` are the same). The
application runs as always; only the bytes sent are saved. A response without an `ETag` is left
as it is. `NotModified` is also a PSR-15 middleware, for a PSR-15 stack of another framework.

### Answering before the work

The 304 above saves the bytes; the route still does its work. A route whose work is expensive
(several queries, rendering) can answer 304 before doing it, from something cheap that changes
whenever its answer would (a row's version, its `updated_at`). `IfChanged`, a step right after
the route, compares the client's `If-None-Match` with that version's `ETag`: when the client has
it, it gives `Unchanged`, which `AnswerUnchanged` answers 304; otherwise the request goes on as it
came, and the full answer gives the same `ETag` with `cached(..., version: ...)`. It is a step of
the flow, so the viewer shows it.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\AnswerUnchanged;
use Turnout\Http\Handler;
use Turnout\Http\IfChanged;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Http\ServerError;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

require 'vendor/autoload.php';

$versions = [7 => '2026-12-11 10:00:00'];   // each note's updated_at: cheap to read
$respond = new Respond();

$app = Pipeline::for(ServerRequestInterface::class, 'Notes')
    ->pipe(Route::get('/notes/{id:int}'))
    ->pipe(IfChanged::by(static fn (Matched $m): ?string => $versions[(int) $m->params['id']] ?? null))
    ->pipe(
        /** @param Matched<array{id: int}> $m */
        static function (Matched $m) use ($versions, $respond): ResponseInterface {
            echo "the expensive work\n";

            return $respond->cached($respond->json(200, ['id' => $m->params['id']]), version: $versions[$m->params['id']] ?? '');
        },
    )
    ->pipeError(new AnswerUnchanged())
    ->pipeError(static fn (NotAccepted $e): ResponseInterface => $respond->problem(404, 'Not Found'))
    ->pipeError(new ServerError());

$handler = new Handler($app);
$request = new Psr17Factory()->createServerRequest('GET', '/notes/7');
$first = $handler->handle($request);
echo $first->getStatusCode(), "\n";
echo $handler->handle($request->withHeader('If-None-Match', $first->getHeaderLine('ETag')))->getStatusCode(), "\n";
```

```text
the expensive work
200
304
```

A version read with what the container makes (a repository) is a step of the application's own,
calling `IfChanged::check($matched, $this->notes->versionOf($matched->params['id']))`. Give
`AnswerUnchanged` the same `seconds` and `private` as the full answer's `cached()`.

## Cross-origin requests (CORS)

A browser lets a page call an API of another origin only when the API says it may. `Cors` says
which origins, methods and headers:

```{code-block} php
// config/services.php
Cors::class => static fn (): Cors => new Cors(
    ['https://app.example.com'],     // or '*': any origin
    credentials: true,               // cookies sent and read: the origin is then named, never *
    exposed: ['ETag'],               // response headers a page may read
),
```

- **A preflight** (`OPTIONS` with `Origin` and `Access-Control-Request-Method`) is answered 204
  with the methods and headers allowed, without running the application (and without a trace).
- **Every other response** to an allowed origin gets `Access-Control-Allow-Origin`, and
  `Vary: Origin`. An origin not allowed gets no CORS header: the browser keeps the response from
  the page.
- `Cors` is also a PSR-15 middleware, for a PSR-15 stack of another framework.

CORS is not a security boundary for the API: it protects users' browsers. A request that changes
something from another site is refused by `SameOrigin` (see [Authentication](authentication.md)).

## The client's address

Behind a proxy (a load balancer, a CDN) the connection comes from the proxy, which names the
client in `X-Forwarded-For`. `ClientIp` believes that header only from a proxy the application
trusts, so a client cannot name itself someone else:

```{code-block} php
// config/services.php
ClientIp::class => static fn (): ClientIp => new ClientIp(['10.0.0.0/8', '2001:db8::/32']),
```

A step that needs the address (to limit attempts, to log) takes `ClientIp` in its constructor:
`$this->clientIp->of($request)`. It gives the connection's address, or, behind trusted proxies,
the last address of `X-Forwarded-For` that is not one of them.
