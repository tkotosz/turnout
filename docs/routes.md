# Routes

A route is the first step of a pipeline answering one method and path. It takes the request when
both match, and gives it on with the parameters read from the path (`Matched`); otherwise it gives
`NotAccepted`. Routes go in a `choose`: it tries each pipeline in turn, and gives `NoneAccepted`
when none took the request.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;

require 'vendor/autoload.php';

$route = Route::get('/users/{name}/orders/{id:int}');
$factory = new Psr17Factory();

foreach (['/users/ada/orders/7', '/users/ada/orders/seven', '/users/ada'] as $path) {
    $given = $route($factory->createServerRequest('GET', $path));
    echo $path, ': ', $given instanceof Matched ? json_encode($given->params) : $given->reason, "\n";
}
echo $route, "\n";
```

```text
/users/ada/orders/7: {"name":"ada","id":7}
/users/ada/orders/seven: not GET /users/{name}/orders/{id:int}
/users/ada: not GET /users/{name}/orders/{id:int}
GET /users/{name}/orders/{id:int}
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

With `turnout/phpstan-extension`, PHPStan reads a constant pattern:
`Route::get('/users/{name}/orders/{id:int}')` is a `Route<array{name: non-empty-string, id: int}>`,
so the step after it gets `Matched<array{name: non-empty-string, id: int}>`. A step taking other
parameters is refused:

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\Pipeline;

require 'vendor/autoload.php';

/** @param Matched<array{id: string}> $matched */
function showOrder(Matched $matched): string
{
    return "order {$matched->params['id']}";
}

$orders = Pipeline::for(ServerRequestInterface::class, 'Orders')
    ->pipe(Route::get('/orders/{id:int}'))
    // PHPStan: Closure(Turnout\Http\Routing\Matched<array{id: string}>): string given
    ->pipe(showOrder(...));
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

`choose` tries its pipelines in turn: about a microsecond for each route tried, measured. A
hundred routes cost a tenth of a millisecond at worst.
