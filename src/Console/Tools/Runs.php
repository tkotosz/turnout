<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** `turnout runs`: the runs kept, the newest first, one line each (see RunReport::summary()). */
#[AsCommand(
    'runs',
    'Lists the runs kept, the newest first',
    help: 'In a project\'s folder: the runs its Traces keep, and the example runs and tries its tests '
        . 'keep (var/examples, var/tries). One line a run: failed (✗) or not, its id, its label, how '
        . 'it ended (the stage that broke), how long it took. turnout run <id> shows one.',
)]
final readonly class Runs
{
    public function __construct(private string $folder)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        OutputInterface $output,
        #[Option('Only the runs that failed')] bool $failed = false,
        #[Option('Only the example runs the tests kept (var/examples)')] bool $examples = false,
        #[Option('A folder of runs kept, read instead of the project\'s')] string $traces = '',
        #[Option('At most this many runs; 0 for all')] int $limit = 20,
    ): int {
        $kept = KeptRuns::in($this->folder, $traces, $examples);
        if ($kept === null) {
            $io->getErrorStyle()->error(
                'No project here (config/services.php): give the folder of the runs, --traces <folder>',
            );

            return Command::FAILURE;
        }
        // one more than shown, read to know there are more
        $lines = [];
        foreach ($kept->files() as $run) {
            $trace = KeptRuns::trace($run['file']);
            if ($trace !== null && (!$failed || Fields::flag($trace, 'failed'))) {
                $lines[] = RunReport::summary($trace, KeptRuns::pipelineOf($run['file'], $trace), $run['kind']);
            }
            if ($limit > 0 && count($lines) > $limit) {
                break;
            }
        }
        if ($lines === []) {
            $io->writeln(match (true) {
                $failed => 'No failed runs kept.',
                $examples => 'No example runs kept: TURNOUT_EXAMPLES=1 vendor/bin/behat keeps them in '
                    . ProjectDocuments::EXAMPLES . '/.',
                default => 'No runs kept.',
            });
        } elseif ($limit > 0 && count($lines) > $limit) {
            $output->writeln(
                [...array_slice($lines, 0, $limit), '… more (--limit 0 for all)'],
                OutputInterface::OUTPUT_RAW,
            );
        } else {
            $output->writeln($lines, OutputInterface::OUTPUT_RAW);
        }

        return Command::SUCCESS;
    }
}
