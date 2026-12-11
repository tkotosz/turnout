<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Turnout\Pipeline\Export\PipelineExport;

/** `turnout export`: the pipelines' documents (`turnout.pipeline/1`) as JSON, by name. */
#[AsCommand(
    'export',
    'Prints the pipelines\' documents as JSON, by name',
    help: 'In a project\'s folder: its application and its console commands. '
        . 'Elsewhere: the pipelines a file returns (--pipelines).',
)]
final readonly class Export
{
    public function __construct(private string $folder)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        OutputInterface $output,
        #[Option('A file returning the pipelines: [\'name\' => $pipeline, …]')] string $pipelines = '',
    ): int {
        $project = $pipelines === '' && is_file("$this->folder/config/services.php");
        $file = $project ? null : realpath($pipelines === '' ? "$this->folder/pipelines.php" : $pipelines);
        if ($file === false) {
            $io->getErrorStyle()->error(
                "No project here (config/services.php), and no file {$pipelines} "
                . "(it returns ['name' => \$pipeline, …])",
            );

            return Command::FAILURE;
        }
        $exported = [];
        $all = $file === null ? ProjectPipelines::ofProject($this->folder) : ProjectPipelines::fromFile($file);
        foreach ($all as $name => $pipeline) {
            $exported[$name] = PipelineExport::of($pipeline->describe(), $this->folder);
        }
        $output->writeln(
            (string) json_encode(
                (object) $exported,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ),
            OutputInterface::OUTPUT_RAW,
        );

        return Command::SUCCESS;
    }
}
