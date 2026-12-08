# Getting started

A small application: showing a user, and creating one from a JSON body. Every step is a small
class; every domain error it can give is answered by a handler; the last handler answers an
exception. PHPStan checks the whole: `Handler` takes only an application with no error left.

The application is built by hand here, all in one file, to show its parts. A project made from the
skeleton holds the same parts in classes, built by a container (see [A project](projects.md)).

## The application

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Handler;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Http\ServerError;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\NoneAccepted;
use Turnout\Pipeline\Pipeline;

require 'vendor/autoload.php';

final readonly class User
{
    public function __construct(public string $name, public string $email)
    {
    }
}

final readonly class UserNotFound implements DomainError
{
    public function __construct(public string $name)
    {
    }
}

final readonly class NotAUser implements DomainError
{
    public function __construct(public string $why)
    {
    }
}

final readonly class NameTaken implements DomainError
{
    public function __construct(public string $name)
    {
    }
}

final class Users
{
    /** @var array<string, User> */
    private array $users = [];

    public function find(string $name): User|UserNotFound
    {
        return $this->users[$name] ?? new UserNotFound($name);
    }

    public function add(User $user): User|NameTaken
    {
        if (isset($this->users[$user->name])) {
            return new NameTaken($user->name);
        }

        return $this->users[$user->name] = $user;
    }
}

/** GET /users/{name}: the user, or UserNotFound. */
final readonly class ShowUser
{
    public function __construct(private Users $users, private Respond $respond)
    {
    }

    /** @param Matched<array{name: non-empty-string}> $matched */
    public function __invoke(Matched $matched): ResponseInterface|UserNotFound
    {
        $user = $this->users->find($matched->params['name']);

        return $user instanceof User ? $this->respond->json(200, $user) : $user;
    }
}

/** The body of POST /users, read into a User: the application's own way of reading a request. */
final readonly class ReadUser
{
    /** @param Matched<array{}> $matched */
    public function __invoke(Matched $matched): User|NotAUser
    {
        $body = json_decode((string) $matched->request->getBody(), true);
        $name = is_array($body) ? ($body['name'] ?? null) : null;
        $email = is_array($body) ? ($body['email'] ?? null) : null;
        if (!is_string($name) || $name === '' || !is_string($email) || !str_contains($email, '@')) {
            return new NotAUser('a user is a JSON object with a name and an email address');
        }

        return new User($name, $email);
    }
}

$factory = new Psr17Factory();
$respond = new Respond();
$users = new Users();

$app = Pipeline::for(ServerRequestInterface::class, 'Users')
    ->pipe(Pipeline::choose(
        Pipeline::for(ServerRequestInterface::class, 'Show a user')
            ->pipe(Route::get('/users/{name}'))
            ->pipe(new ShowUser($users, $respond)),
        Pipeline::for(ServerRequestInterface::class, 'Create a user')
            ->pipe(Route::post('/users'))
            ->pipe(new ReadUser())
            ->pipe(static fn (User $user): User|NameTaken => $users->add($user))
            ->pipe(static fn (User $user): ResponseInterface => $respond->json(201, $user)),
    ))
    ->pipeError(static fn (UserNotFound $e): ResponseInterface => $respond->problem(404, 'No such user', "There is no user named $e->name."))
    ->pipeError(static fn (NotAUser $e): ResponseInterface => $respond->problem(422, 'Not a user', $e->why))
    ->pipeError(static fn (NameTaken $e): ResponseInterface => $respond->problem(409, 'Name taken', "$e->name is taken."))
    ->pipeError(static fn (NoneAccepted $e): ResponseInterface => $respond->problem(404, 'Not Found'))
    ->pipeError(new ServerError($respond->text(500, 'Something broke.')));

$handler = new Handler($app);

$requests = [
    $factory->createServerRequest('POST', '/users')->withBody($factory->createStream('{"name": "ada", "email": "ada@example.com"}')),
    $factory->createServerRequest('POST', '/users')->withBody($factory->createStream('{"name": "ada", "email": "ada@example.com"}')),
    $factory->createServerRequest('POST', '/users')->withBody($factory->createStream('{"name": "bob"}')),
    $factory->createServerRequest('GET', '/users/ada'),
    $factory->createServerRequest('GET', '/users/bob'),
    $factory->createServerRequest('DELETE', '/users/ada'),
];
foreach ($requests as $request) {
    $response = $handler->handle($request);
    echo $request->getMethod(), ' ', $request->getUri(), ' → ', $response->getStatusCode(), ' ', $response->getBody(), "\n";
}
```

```text
POST /users → 201 {"name":"ada","email":"ada@example.com"}
POST /users → 409 {"title":"Name taken","status":409,"detail":"ada is taken."}
POST /users → 422 {"title":"Not a user","status":422,"detail":"a user is a JSON object with a name and an email address"}
GET /users/ada → 200 {"name":"ada","email":"ada@example.com"}
GET /users/bob → 404 {"title":"No such user","status":404,"detail":"There is no user named bob."}
DELETE /users/ada → 404 {"title":"Not Found","status":404}
```

- Each route is a pipeline of its own in a `choose`: its first step, the route, takes the request
  or gives `NotAccepted`, and `choose` tries the next. None took it: `NoneAccepted`, a 404.
- The steps after a route take `Matched`: the request, and the parameters of its path, typed
  (`name` is a `non-empty-string`). See [Routes](routes.md).
- Reading the body is the application's: `ReadUser` reads it into a `User`, or gives `NotAUser`.
- Each domain error is answered by a handler taking it: a problem (RFC 9457), here. See
  [Responses](responses.md).
- The last handler answers an exception in any step (`BrokenPipe`) with a response prepared in
  advance: `ServerError`. Then nothing is left, and `Handler` takes the application.

Take a handler away and PHPStan says which error is left:

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Handler;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

require 'vendor/autoload.php';

$respond = new Respond();

$app = Pipeline::for(ServerRequestInterface::class, 'Hello')
    ->pipe(Pipeline::choose(
        Pipeline::for(ServerRequestInterface::class, 'Greet')
            ->pipe(Route::get('/hello/{name}'))
            ->pipe(static fn (Matched $m): ResponseInterface => $respond->text(200, "Hello, {$m->params['name']}!")),
    ))
    ->pipeError(new ServerError($respond->text(500, 'Something broke.')));

// PHPStan: Turnout\Pipeline\NoneAccepted
$handler = new Handler($app);
```

## On the web

In a project, the front controller boots the kernel: `Kernel::boot(dirname(__DIR__))->serve()`
(see [A project](projects.md)). Built by hand, the application goes to `Server::serve()`: it reads
the request PHP received, has the application answer it (a `Handler`), and sends the response (the
`Emitter`):

```php
<?php

declare(strict_types=1);

// public/index.php
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Route;
use Turnout\Http\Server;
use Turnout\Http\ServerError;
use Turnout\Pipeline\NoneAccepted;
use Turnout\Pipeline\Pipeline;

require 'vendor/autoload.php';

$respond = new Respond();

$app = Pipeline::for(ServerRequestInterface::class, 'Site')
    ->pipe(Pipeline::choose(
        Pipeline::for(ServerRequestInterface::class, 'Home')
            ->pipe(Route::get('/'))
            ->pipe(static fn (): ResponseInterface => $respond->html(200, '<h1>Welcome</h1>')),
    ))
    ->pipeError(static fn (NoneAccepted $e): ResponseInterface => $respond->html(404, '<h1>Not found</h1>'))
    ->pipeError(new ServerError($respond->html(500, '<h1>Something broke</h1>')));

Server::serve($app);
```

```sh
php -S 127.0.0.1:8080 -t public
```

The request and the responses are made with the PSR-7 implementation installed, found by
`php-http/discovery`; see [PSR-15, PSR-7 and PSR-17](psr-15.md#the-messages) for giving factories
explicitly. The application is built once per request here. A long-running worker (FrankenPHP's
worker mode, RoadRunner) builds it once, and has the same `Handler` answer every request.

## Testing it

No server is needed: a test makes a request, has the `Handler` answer it, and reads the response,
as the first example does. The steps are classes too, tested on their own: `ReadUser` with a
`Matched`, `ShowUser` with a `Users` of its own.
