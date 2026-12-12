<?php

declare(strict_types=1);

namespace Turnout\Console;

use LogicException;
use Symfony\Component\Console\Application;
use Turnout\Console\Tools\Export;
use Turnout\Console\Tools\Serve;
use Turnout\Console\Tools\View;
use Turnout\Kernel;

/**
 * The `turnout` command (`vendor/bin/turnout`): Symfony's console with the framework's tools
 * (`serve`, `view`, `export`) and, run in a project's folder (one with `config/services.php`),
 * the application's commands (see `Commands`).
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
        $application = new Application('Turnout');
        $application->addCommand(new Serve($folder));
        $application->addCommand(new View($folder, $autoload));
        $application->addCommand(new Export($folder));
        if (is_file("$folder/config/services.php")) {
            foreach (Kernel::boot($folder)->commands() as $command) {
                $name = (string) $command->getName();
                if ($application->has($name)) {
                    throw new LogicException(
                        "The console command $name: the name is taken (the framework's tools and Symfony's own "
                        . "take serve, view, export, help, list, completion); give it a group, app:$name",
                    );
                }
                $application->addCommand($command);
            }
        }

        return $application;
    }
}
