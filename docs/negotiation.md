# Content negotiation

A resource the application can give in more than one media type picks the one the client takes
most, from the request's `Accept`. `Negotiate::from(['application/json', 'text/csv'])` (the one
the application prefers first) gives on what came in with the type chosen (`Negotiated`), or
`NoAcceptableType`, answered with 406 by `NotAcceptable`, listing the types there are.

```{literalinclude} example/src/Presentation/Http/People/ListPeopleEndpoint.php
:language: php
:caption: src/Presentation/Http/People/ListPeopleEndpoint.php
```

```{literalinclude} example/src/Presentation/Http/People/RespondWithPeople.php
:language: php
:caption: src/Presentation/Http/People/RespondWithPeople.php
```

```{literalinclude} example/tests/Ports/Http/ListPeopleEndpointTest.php
:language: php
:caption: tests/Ports/Http/ListPeopleEndpointTest.php
:start-at: public function testTheTypeTheClientAcceptsMostIsGiven
:end-before: private static function accepting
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
