# Responses

`Respond` makes the responses the steps and handlers answer with, with the PSR-7 implementation
installed (found by `php-http/discovery`), or the PSR-17 factories given
(`new Respond($responseFactory, $streamFactory)`):

```php
<?php

declare(strict_types=1);

use Turnout\Http\Respond;

require 'vendor/autoload.php';

$respond = new Respond();

$responses = [
    $respond->text(200, 'plain text'),
    $respond->html(200, '<p>a page</p>'),
    $respond->json(201, ['name' => 'ada']),
    $respond->empty(),
    $respond->redirect('/users/ada'),
    $respond->problem(404, 'No such user', 'There is no user named bob.'),
];
foreach ($responses as $response) {
    $type = $response->getHeaderLine('Content-Type') ?: $response->getHeaderLine('Location');
    echo implode(' ', array_filter([(string) $response->getStatusCode(), $type, (string) $response->getBody()])), "\n";
}
```

```text
200 text/plain; charset=utf-8 plain text
200 text/html; charset=utf-8 <p>a page</p>
201 application/json {"name":"ada"}
204
303 /users/ada
404 application/problem+json {"title":"No such user","status":404,"detail":"There is no user named bob."}
```

- `text()`, `html()`, `json()`: a status and a body, with its content type.
- `empty()`: no body; 204 No Content unless another status is given.
- `redirect()`: a `Location`; 303 See Other unless another status is given (the client then
  asks for that address with a `GET`).
- `problem()`: problem details, as RFC 9457 has them.

## Problem details

`problem()` answers with an `application/problem+json` object: the `status`, a `title` people
read, a `detail` about this occurrence, a `type` (a URI naming the kind of problem; left out for
the default, `about:blank`, and then the title is the status's own phrase), the `instance` it
happened to (a URI), and members of the application's own:

```php
<?php

declare(strict_types=1);

use Turnout\Http\Respond;

require 'vendor/autoload.php';

$respond = new Respond();

echo $respond->problem(
    422,
    'Your request is not valid',
    'Two fields are wrong.',
    type: 'https://example.com/problems/invalid',
    instance: '/users',
    extensions: ['errors' => ['name' => 'too short', 'email' => 'not an address']],
)->getBody(), "\n";
```

```text
{"type":"https://example.com/problems/invalid","title":"Your request is not valid","status":422,"detail":"Two fields are wrong.","instance":"/users","errors":{"name":"too short","email":"not an address"}}
```

A member of the application's own named like a standard one (`status`) is refused: it would
change what the standard member says.

What each domain error says stays the application's: a handler taking it answers it, so every
answer is a handler on the board.

## When something broke

An exception in a step becomes a `BrokenPipe` on the error track; the application's last handler
answers it. That handler has to be one PHPStan can tell throws nothing, or a `BrokenPipe` could
still leave the application: making a response with a factory is code that does not say it throws
nothing. `ServerError` answers with a response made in advance: a 500 problem
(`new ServerError()`), or the response given:

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Handler;
use Turnout\Http\Respond;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

require 'vendor/autoload.php';

$factory = new Psr17Factory();
$respond = new Respond();

$app = Pipeline::for(ServerRequestInterface::class, 'Fragile')
    ->pipe(static fn (ServerRequestInterface $r): ResponseInterface => throw new \RuntimeException('the database is down'))
    ->pipeError(new ServerError($respond->text(500, 'Something broke.')));

$response = new Handler($app)->handle($factory->createServerRequest('GET', '/'));
echo $response->getStatusCode(), ' ', $response->getBody(), "\n";
```

```text
500 Something broke.
```

## Questions a step asks

A step can ask a question in the middle of its work, one whose answer depends on what it found
("300 users match, delete them?"). It is a step marked `#[Effects]` (the library's "Steps that
yield effects"). A request cannot stop halfway to ask, so the answer comes with the request. The
application implements `AnswersQuestions` and reads each answer from the request:

```{code-block} php
final readonly class Api implements Application, AnswersQuestions
{
    public function answers(ServerRequestInterface $request): array
    {
        $confirm = Confirmation::in($request);    // the names the client sends back, or null

        return [
            Answer::to(ConfirmDeletion::class, static fn (ConfirmDeletion $q): ?bool => $confirm === null ? null : $confirm === $q->names),
        ];
    }

    // pipeline() …
}
```

A question the request does not answer gives `null`, and the step gives its own error. The
endpoint answers it, for example with `428 Precondition Required` and what was found:

```text
POST /users/delete-matching {"prefix": "a"}                              → 428 {"confirm": ["ada", "alan"]}
POST /users/delete-matching {"prefix": "a", "confirm": ["ada", "alan"]}  → 200 {"deleted": ["ada", "alan"]}
```

The second request finds the users again. The question carries what was found and the answer is
yes only for exactly that, so a set that changed in between is asked about again. Progress is not
answered over HTTP.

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
