# Authentication

Who makes a request is the work of a step of the application's: it reads the credential, finds
the user, and gives on `Authenticated` (the request, the route's parameters and the user), or
`Unauthenticated`, answered with 401 by `Unauthorized`. Turnout gives the pieces: where a
credential is read from (`Credentials`), the values, the answers, sessions and their cookie. The
step is the application's because only it knows its users; the container makes it, with what it
needs.

```{literalinclude} example/src/Presentation/Http/Auth/MemberByToken.php
:language: php
:caption: src/Presentation/Http/Auth/MemberByToken.php
```

```{literalinclude} example/src/Presentation/Http/Auth/MyOrderEndpoint.php
:language: php
:caption: src/Presentation/Http/Auth/MyOrderEndpoint.php
```

The tokens are given to the step in `config/services.php`; what it answers:

```{literalinclude} example/tests/Ports/Http/MyOrderEndpointTest.php
:language: php
:caption: tests/Ports/Http/MyOrderEndpointTest.php
:start-at: public function testWithoutATokenItIs401
:end-before: private static function send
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

```{literalinclude} example/src/Presentation/Http/Auth/OwnOrder.php
:language: php
:caption: src/Presentation/Http/Auth/OwnOrder.php
```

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

In `config/services.php`, which `Sessions` keeps them and which cookie carries their id:

```{literalinclude} example/config/services.php
:language: php
:caption: config/services.php
:start-at: // the sessions of signed-in browsers
:end-before: ];
```

The application's step reads the cookie and finds the session; signing in starts one and sets the
cookie, signing out ends it and clears it:

```{literalinclude} example/src/Presentation/Http/Session/SessionUser.php
:language: php
:caption: src/Presentation/Http/Session/SessionUser.php
```

```{literalinclude} example/src/Presentation/Http/Session/StartSession.php
:language: php
:caption: src/Presentation/Http/Session/StartSession.php
```

```{literalinclude} example/src/Presentation/Http/Session/EndSession.php
:language: php
:caption: src/Presentation/Http/Session/EndSession.php
```

A session lasts from one request to the next, so it is tested through the booted application:

```{literalinclude} example/tests/EndToEnd/SessionTest.php
:language: php
:caption: tests/EndToEnd/SessionTest.php
```

## Cross-site requests

A cookie is sent with every request to its site, including one a page of another site makes (a
form posting to `/session`): a request a user did not mean to make, made with their session
(cross-site request forgery). `SameSite=Lax` stops most of it; `SameOrigin` stops the rest. As
a step before the routes, it lets through a request with a safe method (`GET`, `HEAD`,
`OPTIONS`), one the browser says is of this site (`Sec-Fetch-Site: same-origin`, or `none`), or,
from an older browser, one whose `Origin` is this host; and one with neither header, which is not
a browser's and carries no browser's cookie. Anything else is `NotAllowed` (403). Safe methods
have to change nothing for this to hold. The example application lists it before its endpoints
(`->pipe(SameOrigin::class)`), and `Forbidden` among its handlers.
