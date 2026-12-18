<?php

declare(strict_types=1);

namespace Turnout\Console;

use LogicException;
use Symfony\Component\Console\Application;
use Turnout\Console\Tools\Export;
use Turnout\Console\Tools\Map;
use Turnout\Console\Tools\Run;
use Turnout\Console\Tools\Runs;
use Turnout\Console\Tools\Serve;
use Turnout\Console\Tools\Shell;
use Turnout\Console\Tools\StandaloneMap;
use Turnout\Console\Tools\View;
use Turnout\Kernel;

/**
 * The consoles: the `turnout` command (`vendor/bin/turnout`), Symfony's console with the
 * framework's tools (`serve`, `view`, `export`, `map`, `runs`, `run`, `shell`) and, run in
 * a project's folder (one with `config/services.php`), the application's commands (see
 * `Commands`); and a standalone application's own binary, with its commands and optionally map (`standalone()`).
 */
final readonly class Console
{
    /**
     * @param string $folder where it runs: a project's folder, or one with a file of pipelines
     * @param string $autoload Composer's autoloader (the viewer's server loads it)
     * @throws LogicException when an application's command takes the name of another
     */
    public static function application(string $folder, string $autoload): Application
    {
        $application = new CommandApplication('Turnout');
        $application->addCommand(new Serve($folder));
        $application->addCommand(new View($folder, $autoload));
        $application->addCommand(new Export($folder));
        $application->addCommand(new Map($folder));
        $application->addCommand(new Runs($folder));
        $application->addCommand(new Run($folder));
        $application->addCommand(new Shell($folder));
        if (is_file("$folder/config/services.php")) {
            self::add(Kernel::boot($folder), $application, 'https://turnout.readthedocs.io/');
        }

        return $application;
    }

    /**
     * A command-line application of its own: its binary, with its name and version (`--version`),
     * its commands and Symfony's own (`help`, `list`, `completion`), and optionally a map of its commands.
     * The binary boots its own folder, wherever it is run from (a phar too):
     *
     *     $kernel = Kernel::boot(dirname(__DIR__));
     *     exit(Console::standalone($kernel, 'Ackroyd', '1.2.0')->run());
     *
     * @throws LogicException when an application's command takes the name of another
     */
    public static function standalone(
        Kernel $kernel,
        string $name,
        string $version,
        bool $map = false,
        ?string $documentation = null,
    ): Application {
        $application = new CommandApplication($name, $version);
        if ($map) {
            $application->addCommand(new StandaloneMap($kernel));
        }
        self::add($kernel, $application, $documentation);

        return $application;
    }

    /** @throws LogicException when a command takes the name of another */
    private static function add(Kernel $kernel, CommandApplication $application, ?string $documentation): void
    {
        $commands = $kernel->commands();
        if ($commands !== []) {
            $application->showGuide($documentation);
        }
        foreach ($commands as $command) {
            $name = (string) $command->getName();
            if ($application->has($name)) {
                throw new LogicException(
                    "The console command $name: the name is taken (Symfony's own take help, list, completion; "
                    . "the turnout tool's serve, view, export, map, runs, run, shell); "
                    . "give it a group, app:$name",
                );
            }
            $application->addCommand($command);
        }
    }
}
