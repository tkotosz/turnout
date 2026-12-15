<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** `turnout run <id>`: one run kept, stage by stage (see RunReport). */
#[AsCommand(
    'run',
    'Shows one run kept, stage by stage',
    help: 'The run with the id turnout runs lists (or a part of it that only one run has): each stage it '
        . 'went through, indented as nested, with the rail it ended on (✓ a value, ✗ an error, ⚡ it threw), '
        . 'its time and its values when the run kept them (long ones cut: --full for all).',
)]
final readonly class Run
{
    public function __construct(private string $folder)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        OutputInterface $output,
        #[Argument('The run\'s id, or a part of it only one run has')] string $id,
        #[Option('Values whole, as kept')] bool $full = false,
        #[Option('A folder of runs kept, read instead of the project\'s')] string $traces = '',
    ): int {
        $kept = KeptRuns::in($this->folder, $traces, false);
        if ($kept === null) {
            $io->getErrorStyle()->error(
                'No project here (config/services.php): give the folder of the runs, --traces <folder>',
            );

            return Command::FAILURE;
        }
        $found = array_values(array_filter(
            $kept->files(),
            static fn (array $run): bool => $run['id'] === $id || ($id !== '' && str_contains($run['id'], $id)),
        ));
        $exact = array_values(array_filter($found, static fn (array $run): bool => $run['id'] === $id));
        $found = $exact === [] ? $found : $exact;
        if (count($found) !== 1) {
            $io->getErrorStyle()->error(
                $found === []
                    ? "No run kept with the id $id: turnout runs lists them"
                    : "Several runs have $id in their ids: "
                        . implode(', ', array_column(array_slice($found, 0, 5), 'id')),
            );

            return Command::FAILURE;
        }
        $trace = KeptRuns::trace($found[0]['file']);
        if ($trace === null) {
            $io->getErrorStyle()->error("{$found[0]['file']} is not a run (turnout.trace/1)");

            return Command::FAILURE;
        }
        $output->write(
            RunReport::of($trace, KeptRuns::pipelineOf($found[0]['file'], $trace), $full, $found[0]['kind']),
            false,
            OutputInterface::OUTPUT_RAW,
        );

        return Command::SUCCESS;
    }
}
