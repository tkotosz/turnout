# Routes

A route is the first step of an endpoint's pipeline: it answers one method and path. It takes the
request when both match, and gives it on with the parameters read from the path (`Matched`);
otherwise it gives `NotAccepted`, saying why. The application lists its endpoints in a `choose`
(see [A project](projects.md#the-application)): it tries each in turn, and gives `NoneAccepted`
when none took the request.

An order of a user, `GET /users/{name}/orders/{id:int}`, in the example application. The route
is the endpoint's first step; what it read from the path goes on to `MapRequest`, which makes the
use case's command of it:

```{literalinclude} example/src/Presentation/Http/Orders/GetOrderEndpoint.php
:language: php
:caption: src/Presentation/Http/Orders/GetOrderEndpoint.php
```

- `{name}` is a string, `{id:int}` an integer: the pattern says the type, and the route reads it.
  `/users/ada/orders/7` gives `['name' => 'ada', 'id' => 7]`; `/users/ada/orders/seven` is not
  this route's at all.
- The command takes them by name, typed as the route gives them:

```{literalinclude} example/src/Application/GetOrder/Data/OrderOfUser.php
:language: php
:caption: src/Application/GetOrder/Data/OrderOfUser.php
```

The endpoint's port test, with a stand-in for the use case, shows what the route takes and what
it leaves to the next endpoint (`NotAccepted`, with the reason; `choose` tries the next one). The
whole file, `send()` included:

```{literalinclude} example/tests/Ports/Http/GetOrderEndpointTest.php
:language: php
:caption: tests/Ports/Http/GetOrderEndpointTest.php
```

## Methods

`Route::get()`, `post()`, `put()`, `patch()`, `delete()`, and `Route::of('OPTIONS', '/')` for any
other method. A `GET` route takes `HEAD` too. A path that matches with another method is not
accepted: the next route is tried. It says why (`OtherMethod`, in `NotAccepted::$because`): when
no route takes the request, `NoSuchRoute` answers 405 Method Not Allowed with the methods the path
has (`Allow: GET, HEAD, POST`), not 404.

## Patterns

A pattern starts with `/` and is made of segments, each a literal or a parameter:

- `{name}`: a string, one segment, URL-decoded (`/users/ada%20lovelace` gives `ada lovelace`). An
  empty segment is no value: `/users/` does not match `/users/{name}`.
- `{id:int}`: an integer: digits, a `-` before them for a negative one, no leading zeros, within
  PHP's range. A segment that is not one does not match, as a path that is not the route's.
- `{name:string}`: a string, said.

A parameter is a whole segment (`/files/{name}.json` is not a pattern), and its name is a PHP
identifier, given once. A pattern that is not one is an `InvalidArgumentException` when the route
is made, never when a request comes; PHPStan reports it where it is written (below).

A trailing slash is part of the path: `/users/` is not `/users`.

## Matched

What a route gives on:

- `request`: the request as it came (PSR-7): its body, headers, query and cookies are the
  application's to read, in the steps after the route.
- `route`: the method and pattern, `GET /users/{name}`. It holds no value from the path: a label
  for a log or a trace can show it without personal data.
- `params`: the parameters, typed as the pattern says.

## What PHPStan checks

With `tkotosz/turnout-phpstan`, PHPStan reads a constant pattern:
`Route::get('/users/{name}/orders/{id:int}')` is a `Route<array{name: non-empty-string, id: int}>`,
so the step after it gets `Matched<array{name: non-empty-string, id: int}>`. A step taking other
parameters is refused:

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

final readonly class ShowOrder
{
    public function __construct(private Respond $respond)
    {
    }

    /** @param Matched<array{id: string}> $matched */
    public function __invoke(Matched $matched): ResponseInterface
    {
        return $this->respond->text(200, "order {$matched->params['id']}");
    }
}

final readonly class ShowOrderEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Show an order endpoint')
            ->pipe(Route::get('/orders/{id:int}'))
            // PHPStan: ShowOrder given
            ->pipe(ShowOrder::class);
    }
}
```

A pattern that is not one is reported where it is written, with the reason:

```php
<?php

declare(strict_types=1);

use Turnout\Http\Routing\Route;

require 'vendor/autoload.php';

try {
    // PHPStan: Route pattern '/files/{name}.json' is not one: A parameter is a whole segment
    Route::get('/files/{name}.json');
} catch (\InvalidArgumentException $wrong) {
    echo $wrong->getMessage(), "\n";
}
```

```text
A parameter is a whole segment, {name} or {name:type}: "{name}.json" in "/files/{name}.json"
```

A pattern that is not a constant (built at run time) is read at run time only: its route is a
`Route<array<string, string|int>>`.

## On the board

A route is titled by its method and pattern (`GET /users/{name}`) when the viewer draws the
application: the library titles an object step given no name by its `__toString()`.

## Many routes

The application's `choose` tries its endpoints in turn: about a microsecond for each route tried,
measured. A hundred routes cost a tenth of a millisecond at worst.
