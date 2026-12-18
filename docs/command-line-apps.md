# Command-line applications

An application whose only face is a command line (a tool for developers, a tool an agent runs) is a
project like any other: `config/services.php`, its commands listed in a `Commands` class, each a
pipeline giving an `Outcome` (see [Console commands](console.md)). What changes is how it is run:
from a binary of its own, with its name and version, often shipped as one phar file.

## The binary

`Console::standalone()` gives the binary its own name, version and commands, along with
Symfony’s `help`, `list` and `completion`. The development tools stay in `vendor/bin/turnout`.
You can also [enable a map of the binary’s commands](#inspecting-commands).

```{code-block} php
:caption: bin/tool

#!/usr/bin/env php
<?php

declare(strict_types=1);

use Turnout\Console\Console;
use Turnout\Kernel;

require __DIR__ . '/../vendor/autoload.php';

exit(Console::standalone(Kernel::boot(dirname(__DIR__)), 'Tool', '@version@')->run());
```

- **The binary boots its own folder** (`dirname(__DIR__)`), never the one it is run from: a tool
  is run anywhere, and the folder it is run in is the user's, not a project's.
- **The version** is a string the build fills in (`@version@` here, replaced by Box below), or a
  constant of the application.
- `Kernel::boot()` reads `config/services.php` as for any project, and the services may name a
  `Guard` deciding which commands run (see [Tags and a guard](console.md#tags-and-a-guard)).

```text
$ bin/tool --version
Tool 1.2.0

$ bin/tool list
Available commands:
  completion    Dump the shell completion script
  help          Display help for a command
  list          List commands
 tunnels
  tunnels:list  The open tunnels [read]
  tunnels:open  Opens a tunnel [tunnel]
```

## Helping users find commands

Running the binary with no arguments, `list`, `help` or `--help` shows how to use
`--help`, `--pipeline` and `--steps` with an application command. To include a link
to the tool’s manual, pass the optional named argument
`documentation: 'https://example.org/tool/'` to `Console::standalone()`.
The guide stays out of `list --raw` and structured output.

## Inspecting commands

Every application command supports [`--pipeline`](console.md#inspecting-a-pipeline).
For example, `bin/tool tunnels:open --pipeline` shows the steps and error handlers
without asking for an environment or opening a tunnel. This works in a phar without
the viewer installed.

To offer a searchable list of command pipelines, pass `map: true` when creating the console
with `Console::standalone($kernel, 'Tool', '1.2.0', map: true)`.

`bin/tool map` shows all the binary’s command pipelines. `bin/tool map tunnels:` filters
by a case-insensitive substring of the command name, pipeline name or class.
The standalone map uses the kernel you gave it, omits source locations and accepts
no `--pipelines` file. Enabling it reserves the command name `map`.

## Shipping it as a phar

A phar is the application and its `vendor/` in one file, run with `php tool.phar` (or as
`./tool.phar`, with its first line naming PHP). [Box](https://github.com/box-project/box) builds it.
Box is a tool, not a dependency of the application: install it as its documentation says (a phar,
Phive, `composer global require humbug/box`, or `tools: box` in GitHub Actions'
`shivammathur/setup-php`). The framework's tests build one with Box 4.7.

```{code-block} json
:caption: box.json

{
    "main": "bin/tool",
    "output": "tool.phar",
    "force-autodiscovery": true,
    "directories": ["config"],
    "replacements": {
        "version": "1.2.0"
    }
}
```

- **`directories: ["config"]`**: Box finds the classes on its own (Composer's autoloading and
  `vendor/`), but not `config/services.php`, which no class loads by name: without it the phar
  stops with "No project in phar://…". `force-autodiscovery` keeps Box finding the rest once a
  folder is named.
- **`replacements`** puts the version into the binary (`@version@`). Box can also take it from
  git: `"git": "version"`, the tag of the commit built.
- `box compile` builds it, leaving the development dependencies out and dumping Composer's
  autoloader for the phar.

### Running from a phar

A project boots from `phar://` paths as it boots from a folder, and the framework writes nothing on
its own, so a phar runs as it is. A few things follow from the phar being one read-only file:

- **Nothing is written inside it.** A file the application keeps (a cache, its runs, state between
  runs) goes under a folder of the user's (`$HOME/.tool/`), made when it is first needed.
- **Runs are kept only when the services say so** (`Traces`), and in a phar they would go under the
  user's folder too; most tools keep none.
- **No `.env` file**: its settings come from the environment it runs in (`Environment::variable()`),
  or the application's own configuration file under the user's folder.
- **PHP itself is the user's.** The phar bundles the application's dependencies, not PHP: the
  version and extensions it needs are checked by Box's requirement checker, which the phar runs
  first unless `check-requirements` is `false`.

## Exit codes

A tool run by scripts and agents says how it ended by its exit code: 0 done, 1 failed, 2 used
wrongly, and a failure that a caller should tell from the others, a code of its own between 3 and
125 (`Outcome::failure('Not logged in')->exitingWith(Exit::NOT_LOGGED_IN)`; see
[Exit codes of its own](console.md#exit-codes-of-its-own)). With `--format json` or `--format csv`
the output holds only the data and the messages go to the error output, so the caller reads the
one and checks the other (see [Data, for a person or a program](console.md#data-for-a-person-or-a-program)).

## Testing the binary

The commands are tested as in any project ([Testing it](console.md#testing-it)). The binary, and the
phar built from it, are run as a user runs them, with `CommandLines::process()`: a real process, its
exit code, output and error output apart:

```{code-block} php
$ran = CommandLines::process([PHP_BINARY, 'build/tool.phar', 'tunnels:list', '--format', 'json'], $folder);

self::assertSame(0, $ran->code, $ran->errors);
self::assertSame([['kind' => 'proxy', 'port' => 1080]], json_decode($ran->output, true));
self::assertSame([], array_diff(scandir($folder), ['.', '..']), 'nothing written where it ran');
```

The process runs in the folder given, with the variables given on top of the test's own
(`['HOME' => $home]` to check what it writes under the user's folder), its standard input closed:
nobody answers.
