# Request input

A step reads a request into an object of the application's: `MapRequest::to(SignUp::class)` gives
the route's parameters, the query's and the body's fields to `SignUp`'s constructor by name, each
checked against its type, PHPDoc types included (`non-empty-string`, `int<1, 120>`, `list<Row>`).
The mapping is cuyz/valinor's. What the step gives on is a `SignUp`, or a domain error: the body
cannot be read (`UnreadableBody`, answered with 400 by `BadRequest`), or the input is not what the
class takes (`InvalidInput`, answered with 422 by `UnprocessableInput`, every problem by the path
of its field).

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Handler;
use Turnout\Http\Input\BadRequest;
use Turnout\Http\Input\MapRequest;
use Turnout\Http\Input\UnprocessableInput;
use Turnout\Http\NoSuchRoute;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Route;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

require 'vendor/autoload.php';

final readonly class JoinTeam
{
    /**
     * @param non-empty-string $email
     * @param int<1, 120> $age
     */
    public function __construct(public int $team, public string $email, public string $password, public int $age)
    {
    }
}

$respond = new Respond();

$app = Pipeline::for(ServerRequestInterface::class, 'Teams')
    ->pipe(Pipeline::choose(
        Pipeline::for(ServerRequestInterface::class, 'Join a team')
            ->pipe(Route::post('/teams/{team:int}/members'))
            ->pipe(MapRequest::to(JoinTeam::class))
            ->pipe(static fn (JoinTeam $join): ResponseInterface => $respond->json(201, ['team' => $join->team, 'email' => $join->email])),
    ))
    ->pipeError(new NoSuchRoute())
    ->pipeError(new UnprocessableInput())
    ->pipeError(new BadRequest())
    ->pipeError(new ServerError());

$factory = new Psr17Factory();
$handler = new Handler($app);
foreach (['{"email": "ada@example.com", "password": "s3cret", "age": 36}', '{"email": "", "password": 12345}', '{"email": '] as $body) {
    $request = $factory->createServerRequest('POST', '/teams/7/members')
        ->withHeader('Content-Type', 'application/json')
        ->withBody($factory->createStream($body));
    $response = $handler->handle($request);
    echo $response->getStatusCode(), ' ', $response->getBody(), "\n";
}
```

```text
201 {"team":7,"email":"ada@example.com"}
422 {"title":"Unprocessable Content","status":422,"detail":"The request is not what it should be: see errors, by field.","errors":{"email":"The value given is not a valid non-empty string.","password":"The value given is not a valid string.","age":"Value *missing* is not a valid integer between 1 and 120."}}
400 {"title":"Bad Request","status":400,"detail":"the body is not JSON: Syntax error"}
```

## Where each value comes from

- The route's parameters (`Matched`, when the step comes after a route, or `Authenticated`, after
  an authenticating step: the user is left out), typed as the pattern says.
- The query, and the body: JSON (`Content-Type: application/json`, or a type ending in `+json`),
  or a form (`application/x-www-form-urlencoded`, or what the server parsed already). Another type
  of body is unreadable; so is JSON that is not an object, and a body longer than 1 MiB.

A constructor parameter takes the value of its name, wherever it is. A name found in two places
(a route parameter sent in the body too) is a problem. A parameter may say where it comes from
with Valinor's attributes, `#[FromRoute]`, `#[FromQuery]`, `#[FromBody]`; `asRoot: true` maps the
whole query or body onto one parameter's class. A parameter typed as the request
(`ServerRequestInterface`) is given the request.

A form's fields and the route's and query's values are text: they are read as the type asks (`"3"`
an int). JSON's values are taken as they are: `"3"` is not an int. Fields the class does not take
are left out. A parameter with a default may be left out.

## Problems

`InvalidInput::$errors` lists one problem per field, by its path: `email`, `rows.2.name`; `*` for
the whole input. A problem never repeats the value given (`The value given is not a valid integer.`):
it may be a password, and an answer is logged and shown in places a secret should not be. A
missing value says so: `Value *missing* is not a valid string.`

Mapping checks the shape and the types only. What the application decides (an email address taken,
a date in the past) is the work of its own steps, after this one, each with its own domain error.

## Files uploaded

The files of a multipart form go with its fields: a parameter typed `UploadedFileInterface` (or
`list<UploadedFileInterface>`) takes the file sent under its name. A file not chosen is not sent
(a problem of its field when the parameter needs it); one whose upload failed is a problem of its
field: `the file is too large`, `the file came only in part: send it again`. What a file holds
(its type, its size) is for the application's steps to check.

## A list

A body that is a JSON list is read with `MapList::of(Row::class)`: a `list<Row>`, each row mapped
as `MapRequest` maps one, the route and the query left out. A problem's path starts with its row:
`2.name`; a row that is not an object at all is its index alone (`2`, an int key).

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Turnout\Http\Input\InvalidInput;
use Turnout\Http\Input\MapList;
use Turnout\Http\Input\UnreadableBody;

require 'vendor/autoload.php';

final readonly class OrderRow
{
    /**
     * @param non-empty-string $product
     * @param positive-int $quantity
     */
    public function __construct(public string $product, public int $quantity = 1)
    {
    }
}

$factory = new Psr17Factory();
$request = $factory->createServerRequest('POST', '/orders/7/rows')
    ->withHeader('Content-Type', 'application/json')
    ->withBody($factory->createStream('[{"product": "tea", "quantity": 2}, {"product": "milk", "quantity": 0}]'));

$rows = MapList::of(OrderRow::class)($request);
echo match (true) {
    $rows instanceof InvalidInput => json_encode($rows->errors),
    $rows instanceof UnreadableBody => $rows->reason,
    default => count($rows) . ' rows',
}, "\n";
```

```text
{"1.quantity":"The value given is not a valid positive integer."}
```

## What PHPStan checks

`MapRequest::to(JoinTeam::class)` is a `MapRequest<JoinTeam>`: the step after it takes a
`JoinTeam`, and the pipeline's handlers have to answer `InvalidInput` and `UnreadableBody`. Leave
one unanswered and PHPStan says which:

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Handler;
use Turnout\Http\Input\MapRequest;
use Turnout\Http\Input\UnprocessableInput;
use Turnout\Http\NoSuchRoute;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Route;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

require 'vendor/autoload.php';

final readonly class Rename
{
    /** @param non-empty-string $name */
    public function __construct(public string $name)
    {
    }
}

$respond = new Respond();

$app = Pipeline::for(ServerRequestInterface::class, 'Profile')
    ->pipe(Pipeline::choose(
        Pipeline::for(ServerRequestInterface::class, 'Rename')
            ->pipe(Route::put('/name'))
            ->pipe(MapRequest::to(Rename::class))
            ->pipe(static fn (Rename $rename): ResponseInterface => $respond->text(200, $rename->name)),
    ))
    ->pipeError(new NoSuchRoute())
    ->pipeError(new UnprocessableInput())
    ->pipeError(new ServerError());

// PHPStan: Turnout\Http\Input\UnreadableBody
$handler = new Handler($app);
```

The flow's description shows what the step gives: `JoinTeam|InvalidInput|UnreadableBody`.
