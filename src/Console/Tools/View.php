<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * `turnout view`: the viewer, served by PHP's built-in server (`bin/viewer-server.php`) on the
 * project's pipelines, exported fresh on every request, and the runs its `Traces` keep.
 */
#[AsCommand(
    'view',
    'Serves the viewer on the pipelines and the runs kept',
    help: 'In a project\'s folder: its application, its console commands and the runs its Traces keep. '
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
        $editor = $editor !== '' ? $editor : (string) getenv('TURNOUT_EDITOR');
        if (
            $editor !== ''
            && !in_array($editor, ['vscode', 'zed', 'phpstorm'], true)
            && !(str_contains($editor, '{file}') && str_contains($editor, '{line}'))
        ) {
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
        $io->writeln("The viewer, on http://127.0.0.1:$port (Ctrl+C to stop)");
        putenv("TURNOUT_VIEW_EDITOR=$editor");
        putenv("TURNOUT_VIEW_AUTOLOAD=$this->autoload");
        putenv('TURNOUT_VIEW_ROOT=' . ($project ? $this->folder : ''));
        putenv('TURNOUT_VIEW_FILE=' . ($file ?? ''));
        putenv('TURNOUT_VIEW_TRACES=' . ($traces === '' ? '' : (realpath($traces) ?: $traces)));

        // stopped with this command, never left running on its own
        return Foreground::run([PHP_BINARY, '-S', "127.0.0.1:$port", dirname(__DIR__, 3) . '/bin/viewer-server.php']);
    }
}
