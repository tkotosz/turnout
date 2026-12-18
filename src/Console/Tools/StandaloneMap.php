<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command as SymfonyCommand;
use Symfony\Component\Console\Output\OutputInterface;
use Turnout\Console\Command;
use Turnout\Kernel;
use Turnout\Pipeline\Export\PipelineExport;

/** Only the commands of the booted application. A standalone binary never loads a file from the caller. */
#[AsCommand('map', 'Show the pipelines of the application’s commands without running them')]
final readonly class StandaloneMap
{
    public function __construct(private Kernel $kernel)
    {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument('Only commands whose name, pipeline or class contains this text')] string $filter = '',
    ): int {
        $entries = [];
        foreach ($this->kernel->commandPipelines() as $class => $pipeline) {
            $entries[] = new MapEntry(PipelineExport::of($pipeline->describe()), Command::of($class)->name, $class);
        }
        $map = PipelineMap::of($entries, $filter, files: false);
        $output->write($map === '' ? "No matching commands.\n" : $map, false, OutputInterface::OUTPUT_RAW);

        return SymfonyCommand::SUCCESS;
    }
}
