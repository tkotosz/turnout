# Content negotiation

A resource the application can give in more than one media type picks the one the client takes
most, from the request's `Accept`. `Negotiate::from(['application/json', 'text/csv'])` (the one
the application prefers first) gives on what came in with the type chosen (`Negotiated`), or
`NoAcceptableType`, answered with 406 by `NotAcceptable`, listing the types there are.

In the example application, `GET /users` lists the users as JSON or CSV. The type is chosen
first, before any work, so a client that takes neither gets 406 at once:

```{literalinclude} example/src/Presentation/Http/ListUsers/ListUsersEndpoint.php
:language: php
:caption: src/Presentation/Http/ListUsers/ListUsersEndpoint.php
```

- `Negotiate` comes right after the route: it gives on `Negotiated`, the request and the type
  chosen, or `NoAcceptableType`, which `NotAcceptable` answers.
- `Pipeline::all` then runs two things on what came in and keeps both, by name: the type chosen
  (`ReadMediaType`), and the users the use case lists (`ToAllUsers` makes its command). The use
  case knows nothing of media types.
- The answer step gets both, and writes the users in the type chosen:

```{literalinclude} example/src/Presentation/Http/ListUsers/RespondWithUsers.php
:language: php
:caption: src/Presentation/Http/ListUsers/RespondWithUsers.php
```

The port test, with a stand-in for the use case, asks with different `Accept` headers:

```{literalinclude} example/tests/Ports/Http/ListUsersEndpointTest.php
:language: php
:caption: tests/Ports/Http/ListUsersEndpointTest.php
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
