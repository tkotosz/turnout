# Getting started

A small users API, in a project: `GET /users/{name}` shows a user, `POST /users` creates one
from a JSON body or a form. Each part is a class of its own, built by the container; every domain
error is answered; PHPStan checks that none is left. The files are those of the example
application in the framework's repository (`docs/example/`), tested with it.

## A project

```sh
composer create-project tkotosz/turnout-skeleton my-api
cd my-api
vendor/bin/turnout serve      # then: curl http://127.0.0.1:8000/...
```

The skeleton is laid out in layers: the domain (`src/Domain/`), the use cases
(`src/Application/`), the adapters (`src/Infrastructure/`), and the ways in
(`src/Presentation/`). See [A project](projects.md) for each part.

## The domain

What the application is about, with nothing of HTTP. Users are kept somewhere, behind an interface;
what can go wrong for a reason of the domain is a value, a `DomainError`, given back rather than
thrown:

```{literalinclude} example/src/Domain/Users.php
:language: php
:caption: src/Domain/Users.php
```

```{literalinclude} example/src/Domain/UserNotFound.php
:language: php
:caption: src/Domain/UserNotFound.php
```

## A use case

A use case is a class whose `__invoke()` gives its pipeline: what it takes (its command), the
steps, and what it gives. Here, a user by name, or `UserNotFound`:

```{literalinclude} example/src/Application/GetUser/GetUser.php
:language: php
:caption: src/Application/GetUser/GetUser.php
```

```{literalinclude} example/src/Application/GetUser/Component/FindUser.php
:language: php
:caption: src/Application/GetUser/Component/FindUser.php
```

A step is a small class taking a value and giving the next one, or a domain error. Its
constructor asks for what it needs (`Users`); the container gives it.

## Its endpoint

An endpoint is the use case over HTTP: its route, the request read into the command, the use case,
and an answer for its value and for each of its errors:

```{literalinclude} example/src/Presentation/Http/GetUser/GetUserEndpoint.php
:language: php
:caption: src/Presentation/Http/GetUser/GetUserEndpoint.php
```

```{literalinclude} example/src/Presentation/Http/Answer/AnswerNoSuchUser.php
:language: php
:caption: src/Presentation/Http/Answer/AnswerNoSuchUser.php
```

- The route takes a `GET` of `/users/{name}` and gives the request on with the parameters of
  its path (`Matched`); any other request is `NotAccepted`. See [Routes](routes.md).
- `MapRequest` reads the parameters (the path's, the query's, the body's) into the command,
  `UserName`. What can't be read is answered by the framework's handlers, 422 and 400. See
  [Request input](input.md).
- The use case is named by class, as are the steps and handlers: the container makes them.
- Each domain error is answered by a handler taking it (`AnswerNoSuchUser`, a 404 problem). See
  [Responses](responses.md).

The application lists its endpoints. The first whose route takes a request answers it; what none
takes is a 404 (`NoSuchRoute`), and an exception in any step a 500 (`ServerError`):

```{literalinclude} example/src/Presentation/Http/Api.php
:language: php
:caption: src/Presentation/Http/Api.php
```

`config/services.php` says what the container can't work out on its own: which class is the
application, and which class keeps the users:

```{literalinclude} example/config/services.php
:language: php
:caption: config/services.php
```

## Reading a body

`POST /users` reads the body (JSON or a form) into a `NewUser`, checks every field at once, and
keeps the user:

```{literalinclude} example/src/Application/CreateUser/CreateUser.php
:language: php
:caption: src/Application/CreateUser/CreateUser.php
```

```{literalinclude} example/src/Application/CreateUser/Component/CheckName.php
:language: php
:caption: src/Application/CreateUser/Component/CheckName.php
```

`validateAll` runs every check. When all passed, it makes a `User` of what they gave, each value to
the constructor's parameter of its name (`into: User::class`); otherwise it gives `Invalid` with every
problem by field. The endpoint answers each outcome:

```{literalinclude} example/src/Presentation/Http/CreateUser/CreateUserEndpoint.php
:language: php
:caption: src/Presentation/Http/CreateUser/CreateUserEndpoint.php
```

```{literalinclude} example/src/Presentation/Http/CreateUser/ReportProblems.php
:language: php
:caption: src/Presentation/Http/CreateUser/ReportProblems.php
```

## What PHPStan checks

An endpoint's type says what may leave it: `NotAccepted` (not its route) and `BrokenPipe` (an
exception). Take a handler away, and PHPStan names the error left unanswered:

```php
<?php

declare(strict_types=1);

use Example\Application\GetUser\Data\UserName;
use Example\Application\GetUser\GetUser;
use Example\Presentation\Http\GetUser\RespondWithUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Input\BadRequest;
use Turnout\Http\Input\MapRequest;
use Turnout\Http\Input\UnprocessableInput;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

final readonly class GetUserEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        // PHPStan: Example\Domain\UserNotFound
        return Pipeline::for(ServerRequestInterface::class, 'Get a user endpoint')
            ->pipe(Route::get('/users/{name}'))
            ->pipe(MapRequest::to(UserName::class))
            ->pipe(GetUser::class)
            ->pipe(RespondWithUser::class)
            ->pipeError(UnprocessableInput::class)
            ->pipeError(BadRequest::class);
    }
}
```

The application's type leaves no error at all, so one left in an endpoint can't reach a client
unanswered.

## On the web

The skeleton's front controller boots the kernel, which builds the application with the container
and answers the request (see [A project](projects.md#the-front-controller)):

```sh
vendor/bin/turnout serve
curl -d '{"name": "ada", "email": "ada@example.com"}' -H 'Content-Type: application/json' http://127.0.0.1:8000/users
curl http://127.0.0.1:8000/users/ada
```

## Testing it

No server is needed. An endpoint is tested on its own, on requests, with a stand-in in place of its
use case: the test checks the command the request became, and each answer, reached by what the
stand-in gives:

```{literalinclude} example/tests/Ports/Http/GetUserEndpointTest.php
:language: php
:caption: tests/Ports/Http/GetUserEndpointTest.php
```

A step is tested with `new`, and the booted application end to end, one request after another:

```{literalinclude} example/tests/Unit/Application/CreateUser/CheckNameTest.php
:language: php
:caption: tests/Unit/Application/CreateUser/CheckNameTest.php
```

```{literalinclude} example/tests/EndToEnd/UsersTest.php
:language: php
:caption: tests/EndToEnd/UsersTest.php
```

See [Testing an application](testing.md) for the five kinds of tests, and the business rules as
scenarios.
