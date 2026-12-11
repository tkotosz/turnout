# Responses

`Respond` makes the responses the steps and handlers answer with, with the PSR-7 implementation
installed (found by `php-http/discovery`), or the PSR-17 factories given
(`new Respond($responseFactory, $streamFactory)`). A step answering asks for it in its constructor,
and the container gives it:

```{literalinclude} example/src/Presentation/Http/CreateUser/RespondCreated.php
:language: php
:caption: src/Presentation/Http/CreateUser/RespondCreated.php
```

| Made with | Status | Content type | Body |
|---|---|---|---|
| `text(200, 'plain text')` | the one given | `text/plain; charset=utf-8` | the text |
| `html(200, '<p>a page</p>')` | the one given | `text/html; charset=utf-8` | the HTML |
| `json(201, ['name' => 'ada'])` | the one given | `application/json` | `{"name":"ada"}` |
| `empty()` | 204 No Content, or the one given | none | none |
| `redirect('/users/ada')` | 303 See Other, or the one given; `Location: /users/ada` | none | none |
| `problem(404, 'No such user', 'There is no user named bob.')` | the one given | `application/problem+json` | the problem's members |

After a 303 the client asks for the `Location` with a `GET`.

## Problem details

`problem()` answers with an `application/problem+json` object, as RFC 9457 has it: the `status`,
a `title` people read, a `detail` about this occurrence, and members of the application's own. A
domain error is answered by a handler of the application's, saying it in the client's terms:

```{literalinclude} example/src/Presentation/Http/Answer/AnswerNoSuchUser.php
:language: php
:caption: src/Presentation/Http/Answer/AnswerNoSuchUser.php
```

```json
{"title":"No such user","status":404,"detail":"There is no user named bob."}
```

Every problem of a new user at once, by field, is a member of the application's own, `errors`:

```{literalinclude} example/src/Presentation/Http/CreateUser/ReportProblems.php
:language: php
:caption: src/Presentation/Http/CreateUser/ReportProblems.php
```

```json
{"title":"Not a user","status":422,"errors":{"name":"at least 2 characters","email":"an email address, with an @"}}
```

Two more members are standard: `type`, a URI naming the kind of problem (left out for the default,
`about:blank`, and then the title is the status's own phrase), and `instance`, a URI of what it
happened to: `problem(422, 'Not a user', type: 'https://example.com/problems/invalid-user',
instance: '/users')`. A member of the application's own named like a standard one (`status`) is
refused: it would change what the standard member says.

What each domain error says stays the application's: a handler taking it answers it, so every
answer is a handler on the board.

## When something broke

An exception in a step becomes a `BrokenPipe` on the error track; the application's last handler
answers it. That handler has to be one PHPStan can tell throws nothing, or a `BrokenPipe` could
still leave the application: making a response with a factory is code that does not say it throws
nothing. `ServerError` answers with a response made in advance: a 500 problem, or the response
given (`new ServerError($respond->html(500, '<h1>Something broke</h1>'))`, in
`config/services.php`). The application lists it last (`->pipeError(ServerError::class)`, see
[A project](projects.md#the-application)). With the users' store down, every endpoint reading it
answers 500, and the exception is logged:

```{literalinclude} example/tests/EndToEnd/ServerErrorTest.php
:language: php
:caption: tests/EndToEnd/ServerErrorTest.php
```

## Questions a step asks

A step can ask a question in the middle of its work, one whose answer depends on what it found
("these users match, remove them?"). It is a step marked `#[Effects]` (the library's "Steps that
yield effects"), and it knows nothing of who answers:

```{literalinclude} example/src/Application/RemoveUsers/Component/RemoveMatching.php
:language: php
:caption: src/Application/RemoveUsers/Component/RemoveMatching.php
:start-at: '#[Effects]'
:end-before: "        foreach"
```

A request cannot stop halfway to ask, so the answer comes with the request. The endpoint reads it
with the rest of its input (here `confirm`: a malformed one is a 422, as any field is), and runs
the use case inside `Pipeline::answering()`: its first argument makes the answers from that input,
the second is the part of the endpoint they answer for:

```{literalinclude} example/src/Presentation/Http/RemoveUsers/RemoveUsersEndpoint.php
:language: php
:caption: src/Presentation/Http/RemoveUsers/RemoveUsersEndpoint.php
:start-at: 'return Pipeline::for'
:end-at: "->pipeError(BadRequest::class);"
```

The part answered is a class making its pipeline, as an endpoint or a use case is, so the endpoint
stays one chain. It starts from the request read, because the use case's command (`Prefix`) does
not carry the token; the answers are made from the request, then the use case runs on its command:

```{literalinclude} example/src/Presentation/Http/RemoveUsers/RemoveWhatTheRequestConfirms.php
:language: php
:caption: src/Presentation/Http/RemoveUsers/RemoveWhatTheRequestConfirms.php
:start-at: '/**'
```

```{literalinclude} example/src/Presentation/Http/RemoveUsers/ConfirmFromRequest.php
:language: php
:caption: src/Presentation/Http/RemoveUsers/ConfirmFromRequest.php
:start-at: '/**'
```

A question the request does not answer gives `null`, and the step gives its own error. The
endpoint answers it with `428 Precondition Required`, what was found, and a token for it (a hash
of the names, `ConfirmationToken`): the client sends the token back to confirm.

```text
POST /users/remove {"prefix": "a"}                        → 428 {"users": ["ada", "alan"], "confirm": "9834f0af…"}
POST /users/remove {"prefix": "a", "confirm": "9834f0af…"} → 200 {"removed": ["ada", "alan"]}
```

The second request finds the users again. The answer is yes only for the token of exactly what it
finds, so a set that changed in between is asked about again:

```{literalinclude} example/tests/Ports/Http/RemoveUsersEndpointTest.php
:language: php
:caption: tests/Ports/Http/RemoveUsersEndpointTest.php
:start-at: 'public function testAnotherSetThanTheOneShownIsAskedAboutAgain'
:end-before: '    public function testAConfirmationThatIsNoTokenIsAnswered422'
```

- **Ask before any change.** Everything before the question runs on both requests: a step that
  writes, then asks, writes on the request that only gets the question.
- **The answers belong to the endpoint.** Two endpoints running the same use case can answer its
  question differently, and the console answers it on the terminal ([Console commands](console.md)).
- **Progress** a step reports goes on to the run's answers: nothing answers it over HTTP.

## When no route takes the request

`choose` gives `NoneAccepted` when none of its routes takes the request. `NoSuchRoute` answers it
with a 404 problem (`{"title":"Not Found","status":404}`), or 405 with `Allow` when routes have
the path for other methods; a handler of the application's own taking `NoneAccepted` answers it
otherwise (a page, say).

## Files, downloads and streamed bodies

- **`$respond->download($content, 'users.csv', 'text/csv')`**: content to save
  (`Content-Disposition: attachment`). A name beyond ASCII is written as RFC 6266 says: an ASCII
  name, and the whole one in UTF-8 (`filename*`).
- **`$respond->file($path, 'application/pdf', 'invoice.pdf')`**: a file read as it is sent, never
  whole into memory; shown in the browser without a name, downloaded with one.
- **`$respond->stream(200, $rows, 'text/csv')`**: a body written as it comes, from any iterable
  of strings (a generator writing a row at a time): a large export starts at once and takes no
  memory. Each chunk is sent as it is made.

## Responses clients may keep

`$respond->cached($response, seconds: 60, private: false)` adds an `ETag` (the hash of the body)
and `Cache-Control` (`private` for one client, `public` for any cache; with no seconds,
`no-cache`: asked about again every time). A `GET` whose `If-None-Match` names that `ETag` is
answered 304 Not Modified, without a body: the `Handler` does it for every response with an
`ETag` (see [Around the application](edge.md)).
