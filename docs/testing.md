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
and an input the pipeline doesn't take is reported.

```{code-block} php
$pipelines = TestContainer::create()->get(Pipelines::class);

$greeting = $pipelines->run(Visit::class, new Visitor('ada'));
$endpoint = $pipelines->resolve(VisitEndpoint::class);
```

## Application tests: the business rules, in Gherkin

Each feature says what the application does for the people using it, in their words: no HTTP, no
console, no tables. It opens with its rules; its scenarios show them through examples.

```{code-block} gherkin
:caption: features/visits.feature

Feature: Visits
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
anew for each scenario, so nothing one scenario counts is seen by the next) and gives the context,
and each step, the services they name by type:

```{code-block} php
:caption: behat.php

return new Config()->withProfile(
    new Profile('default')
        ->withSuite(
            new Suite('application', [
                'services' => TestContainer::class . '::create',
                'autowire' => true,
            ])
                ->withContexts(ApplicationContext::class),
        ),
);
```

```{code-block} php
:caption: tests/Application/ApplicationContext.php

final class ApplicationContext implements Context
{
    private mixed $result = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    #[Given(':name has visited :times times')]
    public function hasVisited(string $name, int $times, Visits $visits): void
    {
        for ($visit = 1; $visit <= $times; $visit++) {
            $visits->count($name);
        }
    }

    #[When(':name visits')]
    public function visits(string $name): void
    {
        $this->result = $this->pipelines->run(Visit::class, new Visitor($name));
    }

    #[Then(':name is greeted with :greeting')]
    public function isGreetedWith(string $name, string $greeting): void
    {
        Assert::isInstanceOf($this->result, Greeting::class);
        Assert::same($this->result->text(), $greeting);
    }
}
```

The context defines every step it uses itself, and checks with `webmozart/assert`: PHPUnit's
assertions fail outside its runner. Given and Then steps share one namespace in Behat, so they are
worded apart ("Given ada has signed in", "Then ada is signed in").

## Unit tests

A component is made with `new` and called: a step, a value, a check. Its unit test covers what the
feature only shows through a few examples, every edge (the ordinals 11th, 12th, 13th, 111th; a
name of 50 letters, and of 51).

```{code-block} php
self::assertSame('Hello, ada! This is your 11th visit.', new Greeting('ada', 11)->text());
```

## Port tests

Each endpoint and each console command is run on its own: on requests, or on its input object.
The use case behind it runs as it is, on the in-memory adapters; the test checks the translation
only: the input read into the command, each result and each error answered.

```{code-block} php
:caption: tests/Ports/Http/VisitEndpointTest.php

$endpoint = TestContainer::create()->get(Pipelines::class)->resolve(VisitEndpoint::class);

$answer = $endpoint(Requests::form('/visits', ['name' => 'r2d2']));

self::assertSame(422, Responses::status($answer));
self::assertSame(['name' => '1 to 50 letters'], Responses::problem($answer)['errors']);
```

A request no route of the endpoint takes is `NotAccepted`, not an answer: the next endpoint is
tried. A console command's pipeline ends with an `Outcome`, compared as a whole:
`self::assertEquals(Outcome::invalid(['name' => '1 to 50 letters']), $command->run($input))`.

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

A command line is run with Symfony's `ApplicationTester` on the commands the kernel gives
(`$console->addCommands($kernel->commands())`; see [Console commands](console.md#testing-it)).
