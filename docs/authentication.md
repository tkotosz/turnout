# Authentication

Who makes a request is the work of a step of the application's: it reads the credential, finds
the user, and gives on `Authenticated` (the request, the route's parameters and the user), or
`Unauthenticated`, answered with 401 by `Unauthorized`. Turnout gives the pieces: where a
credential is read from (`Credentials`), the values, the answers, sessions and their cookie. The
step is the application's because only it knows its users; the container makes it, with what it
needs.

In the example application, `GET /orders/{id:int}` gives the order of the user an API token is of.
The tokens are the application's, behind an interface of its domain:

```{literalinclude} example/src/Domain/ApiTokens.php
:language: php
:caption: src/Domain/ApiTokens.php
```

The in-memory adapter keeps a hash of each token, never the token, and compares in constant time
(`hash_equals`), as a database's adapter would:

```{literalinclude} example/src/Infrastructure/InMemoryApiTokens.php
:language: php
:caption: src/Infrastructure/InMemoryApiTokens.php
```

The authenticating step reads the bearer token, asks `ApiTokens` whose it is, and gives on
`Authenticated` with the user's name, or `Unauthenticated` saying why:

```{literalinclude} example/src/Presentation/Http/Auth/TokenUser.php
:language: php
:caption: src/Presentation/Http/Auth/TokenUser.php
```

In the endpoint, it comes right after the route. `Unauthorized` answers `Unauthenticated` with
401 and a `WWW-Authenticate` challenge; the use case never runs:

```{literalinclude} example/src/Presentation/Http/Auth/MyOrderEndpoint.php
:language: php
:caption: src/Presentation/Http/Auth/MyOrderEndpoint.php
```

- `ToMyOrder` makes the use case's command of who is asking (`$request->user`) and what for
  (`$request->params['id']`).
- `AnswerNotYours` and `AnswerNoSuchOrder` answer the use case's own errors (403, 404).

The port test, with a stand-in for the use case:

```{literalinclude} example/tests/Ports/Http/MyOrderEndpointTest.php
:language: php
:caption: tests/Ports/Http/MyOrderEndpointTest.php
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
`user`, of the application's own type (a name, in the example; an object of its own elsewhere).
`Authenticated<string, array{id: int}>` is what PHPStan sees, so the steps after it read
`$request->user` and `$request->params['id']` typed.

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

Who may do what is a rule of the application, so it is in the use case: someone else's order is
a domain error, `NotYourOrder`, which the endpoint answers with 403.

```{literalinclude} example/src/Application/GetMyOrder/Component/FindMyOrder.php
:language: php
:caption: src/Application/GetMyOrder/Component/FindMyOrder.php
```

A check of the request itself, before any use case (`SameOrigin`, below), gives `NotAllowed`
instead, which `Forbidden` answers with a 403 problem.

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
:end-before: // the runs kept
```

Signing in is a use case: the name and the password checked against `Passwords` (kept as hashes,
`password_hash`), the user's name given, or `WrongCredentials`, not saying which of the two was
wrong:

```{literalinclude} example/src/Application/SignIn/Component/CheckPassword.php
:language: php
:caption: src/Application/SignIn/Component/CheckPassword.php
```

The sign-in endpoint reads the name and the password, runs the use case, and starts a session for
the user it gives, setting its cookie; wrong credentials are 401, and no session:

```{literalinclude} example/src/Presentation/Http/Session/SignInEndpoint.php
:language: php
:caption: src/Presentation/Http/Session/SignInEndpoint.php
```

```{literalinclude} example/src/Presentation/Http/Session/StartSession.php
:language: php
:caption: src/Presentation/Http/Session/StartSession.php
```

The other endpoints find the session by its cookie. `SessionUser` is their authenticating step,
as `TokenUser` is for tokens; signing out ends the session and clears the cookie:

```{literalinclude} example/src/Presentation/Http/Session/SessionUser.php
:language: php
:caption: src/Presentation/Http/Session/SessionUser.php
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
