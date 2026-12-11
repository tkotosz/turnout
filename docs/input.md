# Request input

A step reads a request into an object of the application's: `MapRequest::to(NewMember::class)`
gives the route's parameters, the query's and the body's fields to `NewMember`'s constructor by
name, each checked against its type, PHPDoc types included (`non-empty-string`, `int<1, 120>`,
`list<Row>`). The mapping is cuyz/valinor's. What the step gives on is a `NewMember`, or a domain
error: the body cannot be read (`UnreadableBody`, answered with 400 by `BadRequest`), or the input
is not what the class takes (`InvalidInput`, answered with 422 by `UnprocessableInput`, every
problem by the path of its field).

Joining a team, `POST /teams/{team:int}/members`, in the example application. The command says
what it takes, with the types a value has to have:

```{literalinclude} example/src/Application/JoinTeam/Data/NewMember.php
:language: php
:caption: src/Application/JoinTeam/Data/NewMember.php
```

- `team` comes from the route, `email`, `name` and `age` from the body: each parameter takes the
  value of its name, wherever it is.
- `non-empty-string` and `int<1, 120>` are checked as the declared types are: an empty email
  address, or an age of 0, is a problem of its field.

The endpoint reads the request into it, runs the use case, and answers what each of them can give:

```{literalinclude} example/src/Presentation/Http/JoinTeam/JoinTeamEndpoint.php
:language: php
:caption: src/Presentation/Http/JoinTeam/JoinTeamEndpoint.php
```

- `UnprocessableInput` answers `InvalidInput`, the request not being a `NewMember`: 422, every
  problem at once, by field.
- `BadRequest` answers `UnreadableBody`, a body that can't be read at all: 400.
- The use case's own errors, no such team and a member already, have handlers of the
  application's own (404, 409): reading the request knows nothing of teams.

The port test, with a stand-in for the use case, shows what each request becomes. JSON and a form
are read alike; in a form every value is text, read as the type asks (`'36'`, an int):

```{literalinclude} example/tests/Ports/Http/JoinTeamEndpointTest.php
:language: php
:caption: tests/Ports/Http/JoinTeamEndpointTest.php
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
whole query or body onto one parameter: a class, or a list (see [A list](#a-list)). A parameter typed as the request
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

A body that is a JSON list is read in one of two ways.

**Beside the route's parameters.** Adding rows to an order, `POST /orders/{id:int}/rows`, takes the
order's number from the route and the rows as the body. The class read from the request marks the
parameter taking the whole body, `#[FromBody(asRoot: true)]`; the other parameters are read by
name, as always:

```{literalinclude} example/src/Presentation/Http/AddRows/RowsSent.php
:language: php
:caption: src/Presentation/Http/AddRows/RowsSent.php
```

`RowsSent` is the endpoint's own, as the attribute is about reading HTTP; `ToNewRows` makes the use
case's command of it:

```{literalinclude} example/src/Presentation/Http/AddRows/AddRowsEndpoint.php
:language: php
:caption: src/Presentation/Http/AddRows/AddRowsEndpoint.php
```

A problem's path starts with its row, the first being 0:

```{literalinclude} example/tests/Ports/Http/AddRowsEndpointTest.php
:language: php
:caption: tests/Ports/Http/AddRowsEndpointTest.php
```

A JSON list is read only for a class taking the whole body on an array parameter. Any other class
reads fields by name, so a list sent to it is unreadable (400, "the body is JSON, but not an
object"), not a field missing.

**On its own.** Importing users, `POST /users/import`, takes a list and nothing else: `MapList`
reads each row into a `Row`, the route and the query left out:

```{literalinclude} example/src/Presentation/Http/ImportUsers/ImportUsersEndpoint.php
:language: php
:caption: src/Presentation/Http/ImportUsers/ImportUsersEndpoint.php
```

`ToImport` turns the `list<Row>` into the command, `Import`:

```{literalinclude} example/tests/Ports/Http/ImportUsersEndpointTest.php
:language: php
:caption: tests/Ports/Http/ImportUsersEndpointTest.php
```

## What PHPStan checks

`MapRequest::to(NewMember::class)` is a `MapRequest<NewMember>`: the step after it takes a
`NewMember`, and the endpoint's handlers have to answer `InvalidInput` and `UnreadableBody`. Leave
one unanswered and PHPStan says which:

```php
<?php

declare(strict_types=1);

use Example\Application\JoinTeam\Data\NewMember;
use Example\Application\JoinTeam\JoinTeam;
use Example\Presentation\Http\JoinTeam\AnswerAlreadyMember;
use Example\Presentation\Http\JoinTeam\AnswerNoSuchTeam;
use Example\Presentation\Http\JoinTeam\RespondJoined;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Input\MapRequest;
use Turnout\Http\Input\UnprocessableInput;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

final readonly class JoinTeamEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        // PHPStan: Turnout\Http\Input\UnreadableBody
        return Pipeline::for(ServerRequestInterface::class, 'Join a team endpoint')
            ->pipe(Route::post('/teams/{team:int}/members'))
            ->pipe(MapRequest::to(NewMember::class))
            ->pipe(JoinTeam::class)
            ->pipe(RespondJoined::class)
            ->pipeError(AnswerNoSuchTeam::class)
            ->pipeError(AnswerAlreadyMember::class)
            ->pipeError(UnprocessableInput::class);
    }
}
```

The flow's description shows what the step gives: `NewMember|InvalidInput|UnreadableBody`.
