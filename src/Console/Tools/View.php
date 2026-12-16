<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Turnout\Console\Tools\Scratchpad\ShellScratchpad;
use Turnout\Console\Tools\Tries\BehatTries;
use Turnout\Viewer\EditorLink;
use Turnout\Viewer\Server;

/**
 * `turnout view`: the viewer (tkotosz/turnout-viewer, installed for development), served by PHP's
 * built-in server (`bin/view-router.php`) on the project's pipelines, exported fresh on every
 * request, the runs its `Traces` keep, and the example runs its tests keep in `var/examples/`.
 * In a project with Behat, not in production, scenarios are tried from the viewer (`BehatTries`);
 * in a project with PsySH, not in production, pieces of code are run from its scratchpad
 * (`ShellScratchpad`).
 */
#[AsCommand(
    'view',
    'Serves the viewer on the pipelines and the runs kept',
    help: 'In a project\'s folder: its application, its console commands, the runs its Traces keep, '
        . 'and the example runs its tests keep in var/examples/, when there are any. '
        . 'With Behat (vendor/bin/behat and behat.php), unless APP_ENV is prod, a scenario is tried there: '
        . 'run by Behat as the application tests run, its runs kept in var/tries/. '
        . 'With PsySH (psy/psysh), unless APP_ENV is prod, a piece of code is run there, as turnout shell '
        . '--execute runs it, the pieces kept in var/scratch/. '
        . 'Elsewhere: the pipelines a file returns (--pipelines), and the runs in a folder (--traces). '
        . 'With an editor (or TURNOUT_EDITOR), a step\'s file is a link opening it there.',
)]
final readonly class View
{
    /** @param string $autoload Composer's autoloader, which the viewer's server loads */
    public function __construct(private string $folder, private string $autoload)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('The port to listen on')] int $port = 8070,
        #[Option('A folder of runs kept, read instead of the project\'s')] string $traces = '',
        #[Option('vscode, zed, phpstorm, or an address with {file} and {line}; TURNOUT_EDITOR otherwise')]
        string $editor = '',
        #[Option('A file returning the pipelines: [\'name\' => $pipeline, …]')] string $pipelines = '',
    ): int {
        if (!class_exists(Server::class)) {
            $io->getErrorStyle()->error(
                'The viewer is a package of its own, for development: composer require --dev tkotosz/turnout-viewer',
            );

            return Command::FAILURE;
        }
        $editor = $editor !== '' ? $editor : (string) getenv('TURNOUT_EDITOR');
        // the documents give files relative to the project: the address makes them whole
        $link = EditorLink::template($editor, $this->folder);
        if ($editor !== '' && $link === null) {
            $io->getErrorStyle()->error(
                "--editor is vscode, zed, phpstorm, or an address with {file} and {line}: \"$editor\"",
            );

            return Command::INVALID;
        }
        $project = $pipelines === '' && is_file("$this->folder/config/services.php");
        $file = $project ? null : realpath($pipelines === '' ? "$this->folder/pipelines.php" : $pipelines);
        if ($file === false) {
            $io->getErrorStyle()->error(
                "No project here (config/services.php), and no file {$pipelines} "
                . "(it returns ['name' => \$pipeline, …])",
            );

            return Command::FAILURE;
        }
        $tries = $project && BehatTries::offered($this->folder);
        $scratchpad = $project && ShellScratchpad::offered($this->folder);
        $io->writeln("The viewer, on http://127.0.0.1:$port (Ctrl+C to stop)");
        if ($tries) {
            $io->writeln('Scenarios are tried with Behat, their runs kept in ' . BehatTries::FOLDER . '/');
        }
        if ($scratchpad) {
            $io->writeln('Pieces of code are run in its scratchpad, kept in ' . ShellScratchpad::FOLDER . '/');
        }
        putenv('TURNOUT_VIEW_EDITOR=' . ($link ?? ''));
        putenv("TURNOUT_VIEW_AUTOLOAD=$this->autoload");
        putenv('TURNOUT_VIEW_ROOT=' . ($project ? $this->folder : ''));
        putenv('TURNOUT_VIEW_FILE=' . ($file ?? ''));
        putenv('TURNOUT_VIEW_TRACES=' . ($traces === '' ? '' : (realpath($traces) ?: $traces)));
        putenv('TURNOUT_VIEW_TRIES=' . ($tries ? '1' : ''));
        putenv('TURNOUT_VIEW_SCRATCHPAD=' . ($scratchpad ? '1' : ''));

        // stopped with this command, never left running on its own
        $router = dirname(__DIR__, 3) . '/bin/view-router.php';

        return Foreground::run([PHP_BINARY, '-q', '-S', "127.0.0.1:$port", $router]);
    }
}
