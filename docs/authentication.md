# Authentication

Who makes a request is the work of a step of the application's: it reads the credential, finds
the user, and gives on `Authenticated` (the request, the route's parameters and the user), or
`Unauthenticated`, answered with 401 by `Unauthorized`. Turnout gives the pieces: where a
credential is read from (`Credentials`), the values, the answers, sessions and their cookie. The
step is the application's because only it knows its users; the container makes it, with what it
needs.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Auth\Authenticated;
use Turnout\Http\Auth\Credentials;
use Turnout\Http\Auth\Forbidden;
use Turnout\Http\Auth\NotAllowed;
use Turnout\Http\Auth\Unauthenticated;
use Turnout\Http\Auth\Unauthorized;
use Turnout\Http\Handler;
use Turnout\Http\NoSuchRoute;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

require 'vendor/autoload.php';

final readonly class Member
{
    /** @param list<int> $orders */
    public function __construct(public string $name, public array $orders)
    {
    }
}

/** The application's step: the member a bearer token is of. */
final readonly class MemberByToken
{
    /** @param array<string, Member> $tokens */
    public function __construct(private array $tokens)
    {
    }

    /**
     * @param Matched<array{id: int}> $matched
     * @return Authenticated<Member, array{id: int}>|Unauthenticated
     */
    public function __invoke(Matched $matched): Authenticated|Unauthenticated
    {
        $token = Credentials::bearer($matched->request);
        $member = $token === null ? null : $this->tokens[$token] ?? null;

        return $member === null ? new Unauthenticated($token === null ? 'Send a bearer token.' : 'The token is not valid.') : Authenticated::as($member, $matched);
    }
}

/**
 * Authorization: a step of the application's too.
 *
 * @param Authenticated<Member, array{id: int}> $request
 * @return Authenticated<Member, array{id: int}>|NotAllowed
 */
function ownOrder(Authenticated $request): Authenticated|NotAllowed
{
    return in_array($request->params['id'], $request->user->orders, true) ? $request : new NotAllowed('This order is not yours.');
}

$respond = new Respond();

$app = Pipeline::for(ServerRequestInterface::class, 'Shop')
    ->pipe(Pipeline::choose(
        Pipeline::for(ServerRequestInterface::class, 'Show an order')
            ->pipe(Route::get('/orders/{id:int}'))
            ->pipe(new MemberByToken(['t-ada' => new Member('ada', [7])]))
            ->pipe(ownOrder(...))
            ->pipe(static fn (Authenticated $order): ResponseInterface => $respond->text(200, "Order {$order->params['id']}, {$order->user->name}'s.")),
    ))
    ->pipeError(new NoSuchRoute())
    ->pipeError(new Unauthorized())
    ->pipeError(new Forbidden())
    ->pipeError(new ServerError());

$factory = new Psr17Factory();
$handler = new Handler($app);
foreach (['/orders/7' => '', '/orders/7 ' => 'Bearer t-ada', '/orders/8' => 'Bearer t-ada'] as $path => $authorization) {
    $request = $factory->createServerRequest('GET', trim($path));
    $response = $handler->handle($authorization === '' ? $request : $request->withHeader('Authorization', $authorization));
    echo $response->getStatusCode(), ' ', $response->getHeaderLine('WWW-Authenticate'), ' ', $response->getBody(), "\n";
}
```

```text
401 Bearer {"title":"Unauthorized","status":401,"detail":"Send a bearer token."}
200  Order 7, ada's.
403  {"title":"Forbidden","status":403,"detail":"This order is not yours."}
```

## Credentials

- `Credentials::bearer($request)`: the token of `Authorization: Bearer <token>`.
- `Credentials::header($request, 'X-Api-Key')`: a header of the application's (an API key). A
  header given twice is none.
- `Credentials::cookie($request, 'session')`: a cookie, from what the server parsed or the
  `Cookie` header.

Each gives null when there is none, or an empty one. Checking it (comparing a token, a key) is the
application's: compare secrets with `hash_equals()`, and keep a hash of a token or key, not the
token.

## Authenticated

`Authenticated::as($user, $matched)` keeps what the route read: `request`, `route`, `params`, and
`user`, of the application's own type. `Authenticated<Member, array{id: int}>` is what PHPStan
sees, so the steps after it read `$request->user->name` and `$request->params['id']` typed.

PHPStan keeps the parameters' types, but generalizes what it infers for a template type inside a
generic type: `non-empty-string` becomes `string`, as a literal `1` becomes `int`. A route
`/users/{name}` gives `Matched<array{name: non-empty-string}>`, and after `Authenticated::as()`
(or the application's authenticating step, a generic one) the step that follows takes
`Authenticated<User, array{name: string}>`. Write that in the step's PHPDoc. Where a non-empty name
matters, map the request onto a class that says so (see [Request input](input.md)).

`Unauthenticated` says why (`detail`) and how to authenticate: its challenge goes in
`WWW-Authenticate` (`Bearer` by default, `Bearer realm="api"`, or none: an empty string, for a
session cookie).

## Authorization

Whether the user may make the request is a step of the application's, after the one
authenticating: it gives on what came in, or `NotAllowed`, answered with 403 by `Forbidden`.

## Sessions

A browser signs in once and carries a session's id in a cookie. `Sessions` keeps them:
`start($userId)` gives a `Session` with an id no one can guess (32 random bytes), `find($id)` the
one of that id while it lasts (14 days by default), `end($id)` ends it. `InMemorySessions` is for
tests and a process serving many requests; `FileSessions` keeps one file per session in a folder,
named by a hash of the id (`prune()` removes ended ones). A database's is the application's own,
implementing `Sessions`.

`SessionCookie::named('session')` reads the id from a request, sets it on the response to a
sign-in (until the session ends) and clears it on the response to a sign-out: `HttpOnly`,
`Secure` (browsers count `http://localhost` as secure), `SameSite=Lax`, `Path=/`.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Auth\Authenticated;
use Turnout\Http\Auth\InMemorySessions;
use Turnout\Http\Auth\SameOrigin;
use Turnout\Http\Auth\SessionCookie;
use Turnout\Http\Auth\Sessions;
use Turnout\Http\Auth\Unauthenticated;
use Turnout\Http\Auth\Unauthorized;
use Turnout\Http\Auth\Forbidden;
use Turnout\Http\Handler;
use Turnout\Http\NoSuchRoute;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

require 'vendor/autoload.php';

/** The application's step: the user a session cookie is of. */
final readonly class SessionUser
{
    public function __construct(private Sessions $sessions, private SessionCookie $cookie)
    {
    }

    /**
     * @param Matched<array{}> $matched
     * @return Authenticated<string, array{}>|Unauthenticated
     */
    public function __invoke(Matched $matched): Authenticated|Unauthenticated
    {
        $id = $this->cookie->read($matched->request);
        $session = $id === null ? null : $this->sessions->find($id);

        return $session === null ? new Unauthenticated('Sign in first.', challenge: '') : Authenticated::as($session->user, $matched);
    }
}

$respond = new Respond();
$sessions = new InMemorySessions();
$cookie = SessionCookie::named('session');

$app = Pipeline::for(ServerRequestInterface::class, 'Account')
    ->pipe(new SameOrigin())
    ->pipe(Pipeline::choose(
        Pipeline::for(ServerRequestInterface::class, 'Sign in')
            ->pipe(Route::post('/session'))
            // a real one checks a password first (password_verify)
            ->pipe(static fn (Matched $in): ResponseInterface => $cookie->set($respond->empty(204), $sessions->start('ada'))),
        Pipeline::for(ServerRequestInterface::class, 'Who am I')
            ->pipe(Route::get('/me'))
            ->pipe(new SessionUser($sessions, $cookie))
            ->pipe(static fn (Authenticated $me): ResponseInterface => $respond->text(200, "You are {$me->user}.")),
        Pipeline::for(ServerRequestInterface::class, 'Sign out')
            ->pipe(Route::delete('/session'))
            ->pipe(new SessionUser($sessions, $cookie))
            ->pipe(static function (Authenticated $me) use ($sessions, $cookie, $respond): ResponseInterface {
                $sessions->end((string) $cookie->read($me->request));

                return $cookie->clear($respond->empty(204));
            }),
    ))
    ->pipeError(new NoSuchRoute())
    ->pipeError(new Unauthorized())
    ->pipeError(new Forbidden())
    ->pipeError(new ServerError());

$factory = new Psr17Factory();
$handler = new Handler($app);

$signIn = $handler->handle($factory->createServerRequest('POST', 'https://app.example/session')->withHeader('Origin', 'https://app.example'));
$sent = explode(';', $signIn->getHeaderLine('Set-Cookie'))[0];
echo 'sign in: ', $signIn->getStatusCode(), ', cookie set: ', str_starts_with($sent, 'session=') ? 'yes' : 'no', "\n";

$me = $factory->createServerRequest('GET', 'https://app.example/me')->withHeader('Cookie', $sent);
echo 'me: ', $handler->handle($me)->getBody(), "\n";

$forged = $factory->createServerRequest('DELETE', 'https://app.example/session')->withHeader('Cookie', $sent)->withHeader('Sec-Fetch-Site', 'cross-site');
echo 'another site signs out: ', $handler->handle($forged)->getStatusCode(), "\n";

$signOut = $handler->handle($forged->withHeader('Sec-Fetch-Site', 'same-origin'));
echo 'sign out: ', $signOut->getStatusCode(), ' ', $signOut->getHeaderLine('Set-Cookie'), "\n";
echo 'me: ', $handler->handle($me)->getStatusCode(), "\n";
```

```text
sign in: 204, cookie set: yes
me: You are ada.
another site signs out: 403
sign out: 204 session=; Max-Age=0; Path=/; HttpOnly; Secure; SameSite=Lax
me: 401
```

## Cross-site requests

A cookie is sent with every request to its site, including one a page of another site makes (a
form posting to `/session`): a request a user did not mean to make, made with their session
(cross-site request forgery). `SameSite=Lax` stops most of it; `SameOrigin` stops the rest. As
a step before the routes, it lets through a request with a safe method (`GET`, `HEAD`,
`OPTIONS`), one the browser says is of this site (`Sec-Fetch-Site: same-origin`, or `none`), or,
from an older browser, one whose `Origin` is this host; and one with neither header, which is not
a browser's and carries no browser's cookie. Anything else is `NotAllowed` (403). Safe methods
have to change nothing for this to hold.
