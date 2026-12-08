# Content negotiation

A resource the application can give in more than one media type picks the one the client takes
most, from the request's `Accept`. `Negotiate::from(['application/json', 'text/csv'])` (the one
the application prefers first) gives on what came in with the type chosen (`Negotiated`), or
`NoAcceptableType`, answered with 406 by `NotAcceptable`, listing the types there are.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Handler;
use Turnout\Http\Negotiation\Negotiate;
use Turnout\Http\Negotiation\Negotiated;
use Turnout\Http\Negotiation\NotAcceptable;
use Turnout\Http\NoSuchRoute;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

require 'vendor/autoload.php';

const PEOPLE = [['name' => 'Ada', 'born' => 1815], ['name' => 'Grace', 'born' => 1906]];

/** @param Negotiated<Matched<array{}>> $people */
function listPeople(Negotiated $people): ResponseInterface
{
    $respond = new Respond();
    if ($people->type === 'text/csv') {
        $rows = array_map(static fn (array $person): string => "{$person['name']},{$person['born']}", PEOPLE);

        return $respond->text(200, "name,born\n" . implode("\n", $rows))->withHeader('Content-Type', 'text/csv')->withHeader('Vary', 'Accept');
    }

    return $respond->json(200, PEOPLE)->withHeader('Vary', 'Accept');
}

$app = Pipeline::for(ServerRequestInterface::class, 'People')
    ->pipe(Pipeline::choose(
        Pipeline::for(ServerRequestInterface::class, 'List people')
            ->pipe(Route::get('/people'))
            ->pipe(Negotiate::from(['application/json', 'text/csv']))
            ->pipe(listPeople(...)),
    ))
    ->pipeError(new NoSuchRoute())
    ->pipeError(new NotAcceptable())
    ->pipeError(new ServerError());

$factory = new Psr17Factory();
$handler = new Handler($app);
foreach (['text/csv', 'text/*;q=0.5, application/json', 'image/png'] as $accept) {
    $response = $handler->handle($factory->createServerRequest('GET', '/people')->withHeader('Accept', $accept));
    echo "$accept: ", $response->getStatusCode(), ' ', $response->getHeaderLine('Content-Type'), "\n", $response->getBody(), "\n\n";
}
```

```text
text/csv: 200 text/csv
name,born
Ada,1815
Grace,1906

text/*;q=0.5, application/json: 200 application/json
[{"name":"Ada","born":1815},{"name":"Grace","born":1906}]

image/png: 406 application/problem+json
{"title":"Not Acceptable","status":406,"detail":"This can be answered in: application/json, text/csv.","available":["application/json","text/csv"]}
```

## How the type is chosen

Each type the application gives is weighed by the most specific range of `Accept` matching it:
`text/csv` over `text/*` over `*/*`, each with its `q` (0 to 1, 1 when not given; 0: not at all).
The heaviest wins; on a tie, the application's order. No `Accept` takes anything: the
application's first. A range that is not one is left out. `Accept::of($header)->best([...])` does
the same outside a pipeline.

`Negotiate` goes after a route (`Negotiated<Matched<…>>`), or after an authenticating step
(`Negotiated<Authenticated<…>>`): what came in is `$negotiated->value`, typed.

A response whose type depends on `Accept` says so to caches: `Vary: Accept`.
