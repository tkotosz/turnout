# Working with a coding agent

A coding agent works on a Turnout application the way a person does: it reads the code, runs the
checks and the tests, and reads why something failed. Typed pipelines help it as they help anyone:
a step wired wrong is a PHPStan error, and the errors a use case gives are in its type. What costs
it time is finding its way (one endpoint means its route, its use case, each step, the errors and
the steps answering them) and reading a run that failed.

`vendor/bin/turnout` has three commands for that. They print plain text, short enough to read
whole, and they need no server:

- **`turnout map`**: the application's routes and console commands, a block each.
- **`turnout runs`**: the runs kept, the newest first, one line each.
- **`turnout run <id>`**: one run, stage by stage.

The viewer shows the same on boards, for a person (see [The viewer](viewer.md)).

## The map

For just one command, try `vendor/bin/turnout app:visit --pipeline`. This prints the
structure without executing the command, even when it requires arguments.
[Standalone tools](command-line-apps.md#inspecting-commands) support the same flag.

`vendor/bin/turnout map`, in the skeleton:

```text
My API  Api  src/Presentation/Http/Api.php:24
  choose (src/Presentation/Http/Api.php:27) [2 routes] ✗NoneAccepted
  answered: NoneAccepted→No such route ⚡  BrokenPipe→Something broke

POST /visits  VisitEndpoint  src/Presentation/Http/Visit/VisitEndpoint.php:28
  Read Visitor ✗InvalidInput ✗UnreadableBody ⚡
  › Visit (src/Application/Visit/Visit.php:22) [CheckName ✗InvalidName (src/Application/Visit/Component/CheckName.php:16) › CountVisit ⚡ (src/Application/Visit/Component/CountVisit.php:18)]
  › RespondGreeting ⚡ (src/Presentation/Http/Visit/RespondGreeting.php:18)
  answered: InvalidName→AnswerInvalidName ⚡ (src/Presentation/Http/Answer/AnswerInvalidName.php:18)  InvalidInput→Unprocessable input ⚡  UnreadableBody→Bad request ⚡

GET /visits/{name}  VisitsOfEndpoint  src/Presentation/Http/VisitsOf/VisitsOfEndpoint.php:27
  Read WhoseVisits ✗InvalidInput ✗UnreadableBody ⚡
  › Visits of (src/Application/VisitsOf/VisitsOf.php:22) [CheckName ✗InvalidName (src/Application/VisitsOf/Component/CheckName.php:16) › FindVisitCount ⚡ (src/Application/VisitsOf/Component/FindVisitCount.php:18)]
  › RespondVisitCount ⚡ (src/Presentation/Http/VisitsOf/RespondVisitCount.php:18)
  answered: InvalidName→AnswerInvalidName ⚡  InvalidInput→Unprocessable input ⚡  UnreadableBody→Bad request ⚡

app:visit  VisitCommand  src/Presentation/Cli/Visit/VisitCommand.php:23
  ToVisitor (src/Presentation/Cli/Visit/ToVisitor.php:14)
  › Visit
  › SayGreeting (src/Presentation/Cli/Visit/SayGreeting.php:15)
  answered: InvalidName→ReportInvalidName (src/Presentation/Cli/Answer/ReportInvalidName.php:15)  BrokenPipe→Something broke

app:visits  VisitsOfCommand  src/Presentation/Cli/VisitsOf/VisitsOfCommand.php:22
  ToWhoseVisits (src/Presentation/Cli/VisitsOf/ToWhoseVisits.php:14)
  › Visits of
  › SayVisitCount (src/Presentation/Cli/VisitsOf/SayVisitCount.php:15)
  answered: InvalidName→ReportInvalidName  BrokenPipe→Something broke
```

- **A block** is the application (its own stages; its routes counted), a route (headed by the
  route, the class making its pipeline and where), or a console command (headed by its name).
- **The stages** on the value track are joined with `›`, in the order they run. A pipeline a class
  makes, a use case, is shown inline in brackets the first time, and by its name after (`› Visit`
  in the command). The parts of `all` and `validateAll`, and the choices of `choose`, are
  separated with `|` inside the brackets.
- **`✗`** marks a domain error a stage gives; **`⚡`** a stage that may throw, one not marked
  `NoThrow` (as the viewer's badge does).
- **`answered:`** lists the handlers: the errors each takes, `→`, the handler. **`leaves:`**, when
  there is one, the errors no handler of the block takes.
- **Where** each stage is written, relative to the project, the first time it appears; a class of
  an installed package (under `vendor/`) is left out.

The map is built from the same documents as `turnout export` (`turnout.pipeline/1`): what the
application runs, read from the pipelines, not from the code's text. The skeleton's map is about
2 KB; its documents are about 55 KB.

Options:

- **`turnout map <filter>`**: only the routes and commands whose path, name, class or file holds the
  text, in any case: `turnout map visits`, `turnout map POST`, `turnout map app:visit`.
- **`--no-files`**: without where the stages are written.
- **`--pipelines <file>`**: outside a project, the pipelines a file returns, as `export` and `view`
  take them.

## The runs kept

The runs [Tracing](tracing.md) keeps, as text. `vendor/bin/turnout runs`:

```text
✗ 20261215-224458-011615-5a0e  POST /visits  broke in CountVisit: RuntimeException: Visits can't be counted in /proc/nope/visits.json: mkdir(): N… → Response(status: 500, headers: array(1), body: array(2))  0.60 ms
✓ 20261215-224458-008571-36ef  GET /visits/{name}  value Response(status: 200, headers: array(1), body: array(2))  0.56 ms
✓ 20261215-224458-006357-d461  POST /visits  value Response(status: 422, headers: array(1), body: array(3))  0.49 ms
✓ 20261215-224458-000921-b48c  POST /visits  value Response(status: 201, headers: array(1), body: array(2))  9.07 ms
```

One line a run, the newest first: `✗` when it failed (a step threw, or it did not end with a
value), its id (which starts with when it ran), its label (the route, or the command's name), how
it ended (the stage that broke and its exception, the error it ended with, or its value), and how
long it took. A request answered with a 422 did not fail: its error was answered.

- **`--failed`**: only the runs that failed.
- **`--examples`**: only the example runs the application's tests keep (`var/examples/`), when run
  as `TURNOUT_EXAMPLES=1 vendor/bin/behat`.
- **`--limit 20`**: at most this many, 20 unless told; `0` for all.
- **`--traces <folder>`**: the runs in another folder instead of the project's (runs copied from a
  server, say), as `turnout view` takes it.

In a project it reads the folder the services' `Traces` keeps the runs in (`var/traces/` when the
project defines none, or can't be booted), and, when the project has them, `var/examples/` and
`var/tries/`, the runs its tests keep, marked `[example]` and `[try]`.

## One run

`vendor/bin/turnout run <id>` shows one run, the id as `turnout runs` gives it, or a part of it
only one run has (`turnout run 5a0e`):

```text
✗ POST /visits  My API  20261215-224458-011615-5a0e  0.60 ms  2026-12-15T22:44:58+00:00
in: ServerRequest(method: "POST", path: "/visits", headers: array(1), …)
  ⚡ choose  0.51 ms  BrokenPipe: RuntimeException: Visits can't be counted in /proc/nope/visits.json: mkdir(): No such file or directory
    · Visit endpoint
      ✓ POST /visits  0.04 ms  Matched(request: ServerRequest(method: "POST", path: "/visits", headers: array(1), …), ro…
      ✓ Read Visitor  0.18 ms  Visitor(name: "grace")
      ⚡ Visit  0.20 ms  BrokenPipe: RuntimeException: Visits can't be counted in /proc/nope/visits.json: mkdir(): No such file or directory
        ✓ CheckName  0.01 ms  VisitorName
        ⚡ CountVisit  0.10 ms  RuntimeException: Visits can't be counted in /proc/nope/visits.json: mkdir(): No such file or directory  src/Application/Visit/Component/CountVisit.php:18
          thrown at src/Infrastructure/FileVisits.php:59
  ✓ Something broke  0.03 ms  BrokenPipe: RuntimeException: Visits can't be counted in /proc/nope/visits.json: mkdir(): No such file or directory → Response(status: 500, headers: array(1), body: array(2))
value: Response(status: 500, headers: array(1), body: array(2))
```

- **Each stage** the run went through, in order, the stages inside a use case or a construct
  indented under it; a choice of `choose`, a part of `all`, named before its stages (`· Visit
  endpoint`), or on its stage's line when it has one stage.
- **The rail** each ended on: `✓` a value, `✗` a domain error, `⚡` it threw, or an exception it let
  through. A handler shows what it took, `→`, what it gave.
- **Its time**, and **its value** when the run kept values (`Traces` with `values: true`, as the
  skeleton keeps them in development); without, the value's type. Long values are cut at 120
  characters: **`--full`** gives them whole, as kept.
- **Where a stage threw**: the exception, the file and line of the stage, and under it where the
  exception was thrown (`thrown at`). Thrown in an installed package, also where the project's own
  code called into it: `thrown at vendor/doctrine/dbal/src/Connection.php:1950, from
  src/Infrastructure/Users.php:42`. Kept whether values are or not; the message is a value, and
  the stack trace is in the logger's line (see [A project](projects.md#the-services)).
- A question a step asked (`?`, with its answer) and its last progress (`…`) under the step.
- **`--traces <folder>`**: as for `runs`.

## Trying a use case

`vendor/bin/turnout shell --execute '<code>'` runs a piece of code in the project and shows its
result, the run summed up before it: a use case tried without a request or a command
(`run(Visit::class, new Visitor("ada"))`), with the in-memory adapters when
`--services tests/services.php` is given. See [The shell](shell.md#one-line-execute).

## Telling an agent about them

An agent learns a project's commands from its instructions file (`AGENTS.md`, or the file the
agent reads). A few lines are enough:

```text
## Finding your way

- `vendor/bin/turnout map`: every route and console command, its stages, the errors they give and
  who answers them, and where each is written. `vendor/bin/turnout map <text>` for one.
- `vendor/bin/turnout runs --failed`, then `vendor/bin/turnout run <id>`: what a failed request or
  command went through, and where it broke.
```
