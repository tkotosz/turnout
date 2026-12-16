# Turnout

`tkotosz/turnout`: a web framework on Turnout's typed two-track pipelines (`tkotosz/turnout-pipeline`,
with its own documentation). An application is one pipeline from a PSR-7
request to a response: routes are steps, every domain error on the way is answered by a handler,
and PHPStan checks that none is left unanswered. It runs on any server speaking PSR-15,
with the PSR-7/17 implementation the application chooses.

The two tracks are railway-oriented programming, from Scott Wlaschin's talk and article
[Railway Oriented Programming](https://fsharpforfunandprofit.com/rop/) (F# for Fun and Profit):
functions with two tracks, composed so that the error track runs past the steps to where errors
are handled. The library's [Where it comes from](https://turnout-pipeline.readthedocs.io/en/latest/fsharp.html)
maps its names to the F# ones.

A new application starts from the skeleton, a project ready to serve (see [A project](projects.md)):

```sh
composer create-project tkotosz/turnout-skeleton my-api
```

A larger application to read and run: [the demo](https://github.com/tkotosz/turnout-demo), a users API
with eight use cases, four of them console commands too (`composer create-project
tkotosz/turnout-demo`).

An endpoint is a class giving its pipeline: its route, then the steps it runs, named by class and
built by the container:

```{literalinclude} example/src/Presentation/Http/Hello/HelloEndpoint.php
:language: php
:caption: src/Presentation/Http/Hello/HelloEndpoint.php
```

```{literalinclude} example/src/Presentation/Http/Hello/SayHello.php
:language: php
:caption: src/Presentation/Http/Hello/SayHello.php
```

The application lists its endpoints, and answers what none of them takes (404) and an exception in
any step (500). PHPStan refuses it while an error is left unanswered:

```{literalinclude} example/src/Presentation/Http/Api.php
:language: php
:caption: src/Presentation/Http/Api.php
```

A test runs the endpoint on a request, on the application's own container:

```{literalinclude} example/tests/Ports/Http/HelloEndpointTest.php
:language: php
:caption: tests/Ports/Http/HelloEndpointTest.php
```

The examples in this documentation are files of one example application, `docs/example/` in the
framework's repository, laid out as the skeleton is and tested with the framework.

## Installing

In an existing project:

```sh
composer require tkotosz/turnout
composer require nyholm/psr7
composer require --dev tkotosz/turnout-phpstan
composer require --dev tkotosz/turnout-viewer
```

The framework uses only the PSR-7/17 interfaces: the application installs an implementation
(Nyholm's, Guzzle's, Laminas Diactoros), and `php-http/discovery` finds it. See
[PSR-15, PSR-7 and PSR-17](psr-15.md#the-messages).

`tkotosz/turnout-phpstan` is Turnout's PHPStan support: it works out the errors a pipeline can
end with, and reads a route's pattern into the types of its parameters. With
[phpstan/extension-installer](https://github.com/phpstan/extension-installer) it is picked up by
itself.

Console commands are pipelines too, run by `vendor/bin/turnout` on Symfony Console (see
[Console commands](console.md)), or by an application's own binary, shipped as a phar (see
[Command-line applications](command-line-apps.md)).

A coding agent finds its way with `vendor/bin/turnout map` (the routes and console commands as
compact text) and reads what happened with `turnout runs` and `turnout run <id>` (see
[Working with a coding agent](coding-agent.md)).

`vendor/bin/turnout shell` opens a PHP prompt in the project (PsySH), its container and pipelines at
hand: `run(Visit::class, new Visitor('ada'))` runs a use case and sums the run up (see
[The shell](shell.md)).

`vendor/bin/turnout plan` opens the planner: a new pipeline planned on a board, its steps picked
from the project's components, then its code written once (see [Planning a pipeline](planning.md)).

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
viewer
planning
coding-agent
shell
console
command-line-apps
database
testing
```
