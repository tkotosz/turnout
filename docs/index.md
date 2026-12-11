# Turnout

`tkotosz/turnout`: a web framework on Turnout's typed two-track pipelines (`tkotosz/turnout-pipeline`,
with its own documentation). An application is one pipeline from a PSR-7
request to a response: routes are steps, every domain error on the way is answered by a handler,
and PHPStan checks that none is left unanswered. It runs on any server speaking PSR-15,
with the PSR-7/17 implementation the application chooses.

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
use Turnout\Pipeline\NoneAccepted;
use Turnout\Pipeline\Pipeline;

require 'vendor/autoload.php';

$factory = new Psr17Factory();
$respond = new Respond();

$app = Pipeline::for(ServerRequestInterface::class, 'Hello')
    ->pipe(Pipeline::choose(
        Pipeline::for(ServerRequestInterface::class, 'Greet')
            ->pipe(Route::get('/hello/{name}'))
            ->pipe(static fn (Matched $m): ResponseInterface => $respond->text(200, "Hello, {$m->params['name']}!")),
    ))
    ->pipeError(static fn (NoneAccepted $e): ResponseInterface => $respond->text(404, 'Not found.'))
    ->pipeError(new ServerError($respond->text(500, 'Something broke.')));

$handler = new Handler($app);   // refused by PHPStan if an error were left unanswered

foreach (['/hello/ada', '/goodbye'] as $path) {
    $response = $handler->handle($factory->createServerRequest('GET', $path));
    echo $response->getStatusCode(), ' ', $response->getBody(), "\n";
}
```

```text
200 Hello, ada!
404 Not found.
```

## Installing

A new application starts from the skeleton, a project ready to serve (see [A project](projects.md)):

```sh
composer create-project tkotosz/turnout-skeleton my-api
```

In an existing project:

```sh
composer require tkotosz/turnout
composer require nyholm/psr7
composer require --dev tkotosz/turnout-phpstan
```

The framework uses only the PSR-7/17 interfaces: the application installs an implementation
(Nyholm's, Guzzle's, Laminas Diactoros), and `php-http/discovery` finds it. See
[PSR-15, PSR-7 and PSR-17](psr-15.md#the-messages).

`tkotosz/turnout-phpstan` is Turnout's PHPStan support: it works out the errors a pipeline can
end with, and reads a route's pattern into the types of its parameters. With
[phpstan/extension-installer](https://github.com/phpstan/extension-installer) it is picked up by
itself.

Console commands are pipelines too, run by `vendor/bin/turnout` on Symfony Console (see
[Console commands](console.md)).

The framework hands the application the request as PSR-7 has it. What the application reads from
it (a body into a typed value, a header), and how, is its own: a step like any other.

```{toctree}
:maxdepth: 2

getting-started
projects
routes
input
authentication
negotiation
responses
edge
psr-15
tracing
console
testing
```
