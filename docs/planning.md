# Planning a pipeline

The planner is where a new pipeline is planned before it is written: on a board like the
[viewer's](viewer.md), its steps picked from the components the project has, new components added by
name and types where none fits, the constructs (`choose`, `all`, `each`, …) and the error handlers
placed on the rails, the new data classes and domain errors defined. **Generate** then writes the
code: the class making the pipeline, an empty class for each new component, each new type, and the
test stubs (the use case's feature and context, a unit test for each new component). Implementing
those is the developer's work; PHPStan and the tests take it from there.

A plan is a draft, not code. The planner writes the code once and never edits it: once generated,
the code is the pipeline, and the viewer shows it as it shows any other. Changing a pipeline is
done in its code.

## Starting it

The planner comes with the viewer's package, installed for development (the skeleton has it):

```sh
composer require --dev tkotosz/turnout-viewer
```

Then, in the project's folder:

```sh
vendor/bin/turnout plan
```

```text
The planner, on http://127.0.0.1:8071, planning in /home/ada/my-api (Ctrl+C to stop)
```

`--port` serves it on another port (`turnout plan --port 8072`). It is for development only: it
writes files and runs the project's tools, so it listens on `127.0.0.1`, answers only its own page,
and is refused when the project's `APP_ENV` is `prod`, read as the application reads it (see
[The environment](projects.md#the-environment); with no `APP_ENV` anywhere, that is `prod`: the
skeleton's `.env` says `APP_ENV=dev`; a project with no `.env` starts it with `APP_ENV=dev vendor/bin/turnout plan`). It stops with the command.

## The palette

On the left, the project's components, found by scanning: the classes under the project's own
namespaces (its `composer.json`'s `autoload.psr-4`) with a public `__invoke()`, grouped by namespace,
with a filter (a name or a type). Nothing is marked and nothing is listed by hand.

- **A component** (a step, a tee, an error handler) is read as a pipeline reads a class named in
  it: the type it takes, the value it gives and the domain errors it gives (in red), `#[NoThrow]`
  and `#[Effects]`.
- **A pipeline** is a class whose `__invoke()` takes nothing and returns a `Pipeline` (a use case,
  an endpoint): read from its `@return Pipeline<In, Out, Errors>`, and placed as a nested pipeline.

Nothing is made: no container, no dependency. **Scan again** reads the classes again, after one
was written or changed.

## A plan on the board

- **A new plan** is given its name, the class it goes in (suggested from the name, in the
  project's layout: `App\Application\PlaceOrder\PlaceOrder`) and the type it takes. It is kept as
  a draft as it changes (`var/planner/<name>.json`, git-ignored with `var/`), so an unfinished plan
  can be left and opened again from the list, or discarded.
- **A step** is placed by a click in the palette, after the chip picked: as a step, a nested
  pipeline, or, when it takes domain errors only, an error handler on the error rail.
- **A construct** (`choose`, `all` with the class its values are made into, `validateAll`, `each`,
  `validateEach`, or a tee given a pipeline of its own) starts with one part taking what the rail
  carries there; double-click it to step inside and place each part's steps the same way.
- **A stage** picked is named (`pipe($step, 'Name')`), moved, replaced (by the next click in the
  palette), or removed.
- **The rails** are labeled as on the viewer's board, worked out as stages are added: a step's
  value goes on, its errors join the error rail, a handler takes the errors it names. A step whose
  input does not take the rail's value is marked on its chip, and so is a handler that takes no
  error the rail carries. This guides; PHPStan has the last word.

## New components

Where no component fits, the panel on the right adds one: its name and kind (a step, a tee, an
error handler), the type it takes, the value it gives, the domain errors it gives, whether it is
`#[NoThrow]`, and its namespace (the plan's `Component` namespace at first, the folder it goes in
shown). The types are the project's classes and PHP's own, written with their full names
(`list<App\Domain\Item>`, `?string`). It is placed on the board at once and listed in the palette
under **New in this plan**.

## New types

A plan can define the types it needs: **New type…** in the plan's panel adds a **data class** or a
**domain error**, given its name, its fields (a name and a type each, in order) and its namespace
(the plan's `Data` or `Error` namespace at first: `App\Application\PlaceOrder\Data`, the folder it
goes in shown; `App\Domain` is a namespace like any other). From then on it is a class like the
project's: offered wherever a type is asked (the plan's input, a part's, a new component's types,
another new type's fields), and a domain error among a new component's errors and on the error
rail. The new types are listed in the plan's panel; one the plan names nowhere can be removed.

## Test stubs

**Write test stubs** in the plan's panel (on for a new plan) has Generate write the tests to fill
in, as far as the project's layout allows them; the panel says which, and why not the others.

- **A use case's feature and context**, for a plan whose class is a use case (named as its
  namespace's last part: `App\Application\PlaceOrder\PlaceOrder`) in a project laid out as the
  skeleton is (a `behat.php`, and a `LastResult` in `tests/Application/`): the feature, with its
  title, an empty "Rules:" and one scenario to fill,

  ```{code-block} gherkin
  :caption: features/place_order.feature

  Feature: Place order
    In order to …
    As …
    I want …

    Rules:
      - …

    Scenario: …
      When place order with "customer" and 1
      # Then …: what it gives, or the domain error it refuses with
  ```

  and its context, whose `When` runs the use case on its input made from the step's words, its
  result kept in the scenario's `LastResult` for the `Then`s to write (see
  [Application tests](testing.md#application-tests-the-business-rules-in-gherkin)):

  ```{code-block} php
  :caption: tests/Application/PlaceOrderContext.php

  #[When('place order with :customer and :items')]
  public function placeOrder(string $customer, int $items): void
  {
      $this->lastResult->value = $this->pipelines->run(PlaceOrder::class, new NewOrder($customer, $items));
  }
  ```

  The context is added to `behat.php`'s `withContexts(…)`, the one change the planner makes to a
  file that is there. An input the step's words cannot give (a class, a list or a bool among its
  constructor's parameters) is left to be made by hand: the step throws until it is. The
  scenario passes as soon as the use case runs, and checks nothing until its `Then` is written;
  its `When` can be tried from the viewer at once.
- **A unit test for each new component**, in a project with PHPUnit and a namespace for its tests
  (`autoload-dev`), in `tests/Unit/` as the component is in `src/` (a last `Component` left out:
  `tests/Unit/Application/PlaceOrder/WriteReceiptTest.php`), marked incomplete until written.

## What Generate writes

**Generate** writes the pipeline's class, the class of each new component the plan places and of
each new type, and the test stubs, then removes the draft. It never overwrites a file: when one of
the classes or files is there already, nothing is written and the panel says which.

For a plan of two steps from the palette, a new step and a handler, the pipeline's class:

```{code-block} php
:caption: src/Application/PlaceOrder/PlaceOrder.php

final readonly class PlaceOrder
{
    /** @return Pipeline<NewOrder, Receipt, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewOrder::class, 'Place order')
            ->pipe(CheckItems::class)
            ->pipe(ReserveStock::class, 'Reserve the stock')
            ->pipe(WriteReceipt::class)
            ->pipeError(AnswerProblem::class);
    }
}
```

and the new step's, typed as it was given, its body to write:

```{code-block} php
:caption: src/Application/PlaceOrder/Component/WriteReceipt.php

final readonly class WriteReceipt
{
    /** @throws LogicException not implemented yet */
    public function __invoke(Order $order): Receipt
    {
        throw new LogicException('Not implemented yet');
    }
}
```

Each file has its namespace and its imports, sorted; the steps are named by class, so the container
makes them (see [Classes named, made by the container](projects.md#classes-named-made-by-the-container)).
A type the native types cannot say is written in PHPDoc too (`@param list<Item> $items`). An input
that is not a class is written as a `Type` (`Type::string()`, `Type::listOf(Item::class)`). A
component marked `#[NoThrow]` is written with the attribute: its stub's throw is reported by
PHPStan until the component is written, which is the reminder.

A new type is written as the project's own are, its fields promoted in a `#[NoThrow]` constructor,
a domain error implementing `DomainError`:

```{code-block} php
:caption: src/Application/PlaceOrder/Data/Placed.php

final readonly class Placed
{
    /** @param non-empty-list<Item> $items */
    #[NoThrow]
    public function __construct(public OrderId $id, public array $items)
    {
    }
}
```

## After generating

Then the project's own tools run on the new PHP files (the test stubs too), when it has them:
`vendor/bin/phpcbf` (with its PHPCS configuration), then `vendor/bin/phpstan analyse`. PHPStan's errors are shown on the board's
chips by file and line; the files stay written, for the developer to fix. From then on the pipeline
is code: list it where the application or a command uses it, write the new components, fill in
the feature's scenarios and the tests, and `vendor/bin/turnout view` shows it like any other.

## What it does not do yet

- **An existing pipeline class as a construct's part**: a part of a `choose` or an `all` is built
  inside it, step by step; a pipeline class is placed inside the part instead.
- **Editing a new component or a new type after adding it**: remove it and add it again, given
  what it should be.
- **Generics' type arguments on the rails**: a generic component whose input is a template type
  (`T`) gives the rail's value where it gives `T`; any other template type (one taken as
  `list<T>`, say) is `mixed` on the rails. PHPStan, after generating, works them out.
- **Changing an existing pipeline**: the planner writes new code only.
