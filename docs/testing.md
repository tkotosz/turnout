# Testing an application

A Turnout application is tested in five kinds of tests, each proving one thing. The skeleton has
one example of each (a visit counter: "Hello, ada! This is your 3rd visit."), to copy:

| Kind | Proves | Where | Tool |
|---|---|---|---|
| Application | the use cases do what the business wants | `features/`, `tests/Application/` | Behat |
| Unit | a component does its job, every edge of it | `tests/Unit/` | PHPUnit |
| Port | a way in turns its input into a use case's command, and results and errors into answers | `tests/Ports/Http/`, `tests/Ports/Cli/` | PHPUnit |
| Contract | every adapter of an interface behaves the same: the in-memory one and the real one | `tests/Contract/` | PHPUnit |
| End to end | the booted application, its real container and configuration, holds together | `tests/EndToEnd/` | PHPUnit |

A behavior is tested at one level only. A scenario shows a business rule through a few examples;
the edges of the component behind it are its unit test's. A port test checks the translation,
not the rules again.

## The application's own container

The application and port tests run the use cases as the application does, on its own container
(`config/services.php`, as the kernel boots it), with the in-memory adapters in place of the real
ones. The services given to `Kernel::boot()` go over the project's, and `container()` hands the
container out:

```{code-block} php
:caption: tests/TestContainer.php

final class TestContainer
{
    public static function create(): Container
    {
        return Kernel::boot(dirname(__DIR__), [
            Visits::class => new InMemoryVisits(),
            Traces::class => null,   // no runs kept
        ])->container();
    }
}
```

A test runs a pipeline as the kernel runs the application's, with `Pipelines`: autowired, so the
container gives it. `run()` takes a class that makes a pipeline (a use case, an endpoint, a
command), named as where a pipeline names it, and the input; `resolve()` gives the pipeline ready
to run. Both also take a pipeline built by hand. With `tkotosz/turnout-phpstan`, a class named is
typed as the pipeline it makes: `run(Visit::class, …)` gives `Greeting|InvalidName|BrokenPipe`,
and an input the pipeline doesn't take is reported. `run()` keeps its run when the container
defines `Traces`, as the kernel keeps a request's: the test container defines none, unless it keeps
[example runs](#example-runs).

```{code-block} php
$pipelines = TestContainer::create()->get(Pipelines::class);

$greeting = $pipelines->run(Visit::class, new Visitor('ada'));
$endpoint = $pipelines->resolve(VisitEndpoint::class);
```

## Application tests: the business rules, in Gherkin

Each feature says what one use case does for the people using it, in their words: no HTTP, no
console, no tables. A new use case brings a new feature file, named after it. It opens with its
rules; its scenarios show them through examples.

```{code-block} gherkin
:caption: features/visit.feature

Feature: Visit
  In order to feel welcome
  As a visitor
  I want to be greeted by my name and told how many times I have been here

  Rules:
    - Each visit is counted, per name. The greeting says which visit it is: the 1st, the 2nd, the
      3rd, the 4th, and so on.
    - A name is 1 to 50 letters. Any other name is refused, and no visit is counted.

  Scenario: Each visit is counted
    Given ada has visited 2 times
    When ada visits
    Then ada is greeted with "Hello, ada! This is your 3rd visit."
```

Behat runs them in one suite, through the use cases. The suite names the container (Behat makes it
anew for each scenario, so nothing one scenario counts is seen by the next) and gives each context,
and each step, the services they name by type. The steps are organized as the features are:

- **A context per use case** (`VisitContext`): the `When` that runs it, and the `Then`s about what
  it answered.
- **Shared contexts** for the steps more than one feature uses, named after what they set up or
  check (`VisitsContext`: the visits counted so far). A step moves there once a second feature
  needs it. No base classes: a shared context is listed like any other.
- **Small objects for what crosses contexts**, asked for by type like any service: Behat gives
  every context of a scenario the same one, from the scenario's container. `LastResult` keeps what
  the last use case gave, so a `Then` in any context can check it. What one context alone uses
  stays in that context.

Every context is listed in `behat.php`; the steps of all of them share one namespace, and Behat
refuses a step two definitions match:

```{code-block} php
:caption: behat.php

return new Config()->withProfile(
    new Profile('default')->withSuite(
        new Suite('application', [
            'services' => TestContainer::class . '::create',
            'autowire' => true,
        ])->withContexts(
            VisitsContext::class,
            VisitContext::class,
        ),
    ),
);
```

```{code-block} php
:caption: tests/Application/VisitContext.php

final class VisitContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When(':name visits')]
    public function visits(string $name): void
    {
        $this->lastResult->value = $this->pipelines->run(Visit::class, new Visitor($name));
    }

    #[Then(':name is greeted with :greeting')]
    public function isGreetedWith(string $name, string $greeting): void
    {
        Assert::isInstanceOf($this->lastResult->value, Greeting::class);
        Assert::same($this->lastResult->value->text(), $greeting);
    }
}
```

```{code-block} php
:caption: tests/Application/VisitsContext.php

final class VisitsContext implements Context
{
    public function __construct(private readonly Visits $visits)
    {
    }

    #[Given(':name has visited :times times')]
    public function hasVisited(string $name, int $times): void
    {
        for ($visit = 1; $visit <= $times; $visit++) {
            $this->visits->count($name);
        }
    }
}
```

Contexts check with `webmozart/assert`: PHPUnit's assertions fail outside its runner. Given and
Then steps share one namespace, so they are worded apart ("Given ada has signed in", "Then ada is
signed in").

## Example runs

The application tests run every use case on chosen inputs and a known state: kept, their runs are
examples, one for each example of a business rule, replayed in [the viewer](viewer.md) on the
board of the use case they ran, labeled with the scenario's title (`Visit › Each visit is
counted`). The features say what the rules are; the examples show how the pipeline carries each
case through.

They are kept on demand, never in a plain test run (CI included):

```sh
TURNOUT_EXAMPLES=1 vendor/bin/behat
vendor/bin/turnout view
```

The test container gives a `Traces` keeping them when `TURNOUT_EXAMPLES` is set, and none
otherwise: `1` keeps them in `var/examples/`, a folder (relative to the project) keeps them there,
as [a try](#trying-a-scenario) asks. `Pipelines::run()`, which the contexts run the use cases with,
keeps its runs through it:

```{code-block} php
:caption: tests/TestContainer.php

$examples = (string) getenv('TURNOUT_EXAMPLES');   // '1', or a folder of its own

return Kernel::boot(dirname(__DIR__), [
    Visits::class => new InMemoryVisits(),
    Traces::class => $examples !== ''
        ? static fn (Container $c): Traces => new Traces(
            dirname(__DIR__) . '/' . ($examples === '1' ? 'var/examples' : $examples),
            Keep::Every,
            values: true,
            most: 10_000,
            root: dirname(__DIR__),
            label: static fn (): ?string => $c->get(CurrentExample::class)->label,
        )
        : null,
])->container();
```

- **`var/examples/`**, apart from `var/traces/`: an example is not something that happened.
  `turnout view` shows the runs in it as examples, under a heading of their own in the list of
  runs.
- **Every run, with values**: test data, no personal data, and the values are what make an
  example worth looking at. `most` high enough never to remove one within a run of the suite.
- **The label**: the `Traces`' default label (see [Tracing](tracing.md#a-default-label)), asked
  once each run has ended, reads the scenario running from a small object of the scenario's, as
  `LastResult` is shared. A context's hooks write it before each scenario, `<Feature> ›
  <Scenario>`, a scenario outline's row with its values (`Visit › A name is refused (name:
  "r2d2")`), and empty `var/examples/` before the suite, so it holds the examples of the last run
  only (a folder given is a try's, new, and holds the try's own feature file: it is left as it is):

```{code-block} php
:caption: tests/Application/ExampleContext.php

final class ExampleContext implements Context
{
    public function __construct(private readonly CurrentExample $current)
    {
    }

    #[BeforeSuite]
    public static function emptyTheFolder(): void
    {
        // var/examples/ removed, when TURNOUT_EXAMPLES=1 (never a folder given)
    }

    #[BeforeScenario]
    public function name(BeforeScenarioScope $scope): void
    {
        $scenario = $scope->getScenario();
        $title = $scenario->getTitle();
        if ($scenario instanceof ExampleNode) {
            // a row of a scenario outline: its title, and the row's values
            $values = [];
            foreach ($scenario->getTokens() as $name => $value) {
                $values[] = "$name: \"$value\"";
            }
            $title = $scenario->getOutlineTitle() . ' (' . implode(', ', $values) . ')';
        }
        $this->current->label = $scope->getFeature()->getTitle() . ' › ' . $title;
    }
}
```

A scenario running two use cases gives two runs with the same label, each under its own pipeline.
A failing scenario's run is kept as it ran: the trace says what the pipeline did, not what the test
expected. Port tests and end-to-end tests keep no examples: a port test runs a way in with a
stand-in inside, a version of the pipeline the application never runs.

## Trying a scenario

The application tests are a simulation of the application already: the `Given` steps set a known
state on the in-memory adapters, a `When` runs a use case on an input. [The viewer](viewer.md#trying-a-scenario)
runs them on demand: a scenario put together from the steps the contexts define, run by Behat as
the suite runs, its runs replayed at once. No HTTP, no network, no database.

```gherkin
Given ada has visited 2 times
When ada visits
```

`turnout view` offers it when the project has:

- **Behat**: `vendor/bin/behat`, and its configuration, `behat.php` (or `behat.dist.php`);
- **a test container honoring `TURNOUT_EXAMPLES`**: a folder given keeps the runs there, as
  [above](#example-runs) (`TURNOUT_EXAMPLES=var/tries/<id>`), and the label is the scenario's;
- **`APP_ENV` not `prod`**: a project in production never runs its tests from the viewer.

What a try does:

- **The steps**: what `behat --definitions i` lists, each pattern split into its text and its
  placeholders (`:name`, or a regex's groups), and a table or a text block when its method takes a
  `TableNode` or a `PyStringNode`.
- **"Try from here"** on an example: its scenario, found in `features/` by the run's label
  (`<Feature> › <Scenario>`; a scenario outline's row by its values), its Background's steps
  first, each line matched to its step and its values put in the fields.
- **A run**: the try written as a scenario of its own, `Try <id>` in the feature `Tries`, into
  `var/tries/<id>/try.feature`, and run by `vendor/bin/behat --strict` in a new process (a change
  to the code is in the next try), with `TURNOUT_EXAMPLES=var/tries/<id>`: the runs it keeps, and
  Behat's output (`output.txt`), are kept beside it. An undefined step fails it; with no `Then`, it
  passes when its steps ran. A run longer than two minutes is stopped.
- **What is kept**: the newest 20 tries, the older ones removed. `turnout view` shows their runs
  as examples (`Tries › Try <id>`): made by the tests on test data, never something that
  happened; `turnout runs` marks them `[try]`. `var/` is git-ignored.

Behat runs a try in the suite defining all its steps, its `paths` set to the try's folder (with
`BEHAT_PARAMS`). A suite whose `paths` `behat.php` sets itself keeps them: leave them to Behat
(`features/`), or the try is not found. The framework only runs Behat's command: it has no Behat
dependency. The scenarios are read as Gherkin is written in English.

## Unit tests

A component is made with `new` and called: a step, a value, a check. Its unit test covers what the
feature only shows through a few examples, every edge (the ordinals 11th, 12th, 13th, 111th; a
name of 50 letters, and of 51).

```{code-block} php
self::assertSame('Hello, ada! This is your 11th visit.', new Greeting('ada', 11)->text());
```

## Port tests

Each endpoint and each console command is run on its own: on requests, or on its input object.
The use case behind it is replaced by a stand-in, so the test checks the translation only: the
input read into the command, each result and each error answered. No data to set up, no rules run
again; what the use case really gives is the features' to say.

`Testing\StandIn::giving($result)` is a pipeline that gives what the test says, whatever it is
given, and keeps the command it got. `Pipelines::with()` puts it in place of the use case,
wherever the way in names it:

```{code-block} php
:caption: tests/Ports/Http/VisitEndpointTest.php

$visit = StandIn::giving(new Greeting('ada', 1));

$answer = TestContainer::create()->get(Pipelines::class)
    ->with([Visit::class => $visit])
    ->run(VisitEndpoint::class, Requests::form('/visits', ['name' => 'ada']));

self::assertEquals(new Visitor('ada'), $visit->received());
self::assertSame(201, Responses::status($answer));
```

Each answer is reached by what the stand-in gives: `StandIn::giving(new InvalidName('r2d2'))` for
the 422. `received()` fails the test when the stand-in never ran ("the way in didn't reach the use
case"), so a request refused before it is checked by asserting the answer alone.

A request no route of the endpoint takes is `NotAccepted`, not an answer: the next endpoint is
tried. A console command's pipeline ends with an `Outcome`, compared as a whole:
`self::assertEquals(Outcome::invalid(['name' => '1 to 50 letters']), $output)`.

`Turnout\Testing` has the requests and the readings a test needs, made with the PSR-7
implementation installed and with nothing of PHPUnit's: a test asserts with its own tools.
- **`Requests`**: `get($path)`, `to($method, $path)`, `form($path, $fields)`,
  `json($path, $data)`, and on any request `withToken()` (`Authorization: Bearer …`),
  `withCookie()`, `withUpload($request, $field, $contents, $filename, $type)`; `matched()` for
  a step that takes what a route gives, tested on its own.
- **`Responses`**: `status($answer)`, `json($answer)`, `problem($answer)` (its members),
  `cookie($answer, $name)`. Each first checks the answer is a response: an error left
  unanswered fails the test saying so (`Not a response: UserAlreadyExists`).

## Contract tests

The application and port tests run on in-memory adapters. A contract test keeps them honest: the
same cases, through a data provider, for every adapter of an interface. If the in-memory one ever
behaves unlike the real one, the contract test fails before an application test passes on it.

```{code-block} php
:caption: tests/Contract/VisitsTest.php

/** @return iterable<string, array{\Closure(): Visits}> */
public static function adapters(): iterable
{
    yield 'in memory' => [static fn (): Visits => new InMemoryVisits()];
    yield 'a JSON file' => [static fn (): Visits => new FileVisits(self::file())];
}

/** @param \Closure(): Visits $adapter */
#[DataProvider('adapters')]
public function testEachVisitIsTheNextNumber(\Closure $adapter): void
{
    $visits = $adapter();

    self::assertSame([1, 2, 3], [$visits->count('ada'), $visits->count('ada'), $visits->count('ada')]);
}
```

## End to end

A few, on purpose: the project booted as `public/index.php` and `vendor/bin/turnout` boot it, its
real container and `config/services.php`, one request and one command. The kernel is a PSR-15
request handler, so no server is needed. A setting the project reads from the environment points
the real adapter somewhere of the test's own (the real definition is what is tested):

```{code-block} php
:caption: tests/EndToEnd/ApplicationTest.php

$_SERVER['VISITS_FILE'] = $this->file;   // a temporary file

$answer = Kernel::boot(dirname(__DIR__, 2), [Traces::class => null])
    ->handle(Requests::form('/visits', ['name' => 'ada']));

self::assertSame(201, Responses::status($answer));
```

A command line is run with `CommandLines::run()` on a console with the commands the kernel gives,
the output and the error output apart (see [Console commands](console.md#testing-it)), or as a real
process with `CommandLines::process()`, the binary or the phar of a command-line application.
