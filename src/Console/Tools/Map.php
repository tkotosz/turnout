<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use ReflectionMethod;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command as SymfonyCommand;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Turnout\Application;
use Turnout\Console\Command;
use Turnout\Console\Commands;
use Turnout\Kernel;
use Turnout\Pipeline\Export\PipelineExport;
use Turnout\Pipeline\Pipeline;

/**
 * `turnout map`: the application's routes and its console commands as compact text (see
 * PipelineMap), from the documents `turnout export` gives.
 */
#[AsCommand(
    'map',
    'Prints the routes and console commands as compact text',
    help: 'In a project\'s folder: a block per route and per console command, its stages in order '
        . '(✗ an error it gives, ⚡ it may throw), the errors answered, where each stage is written. '
        . 'Elsewhere: the pipelines a file returns (--pipelines).',
)]
final readonly class Map
{
    public function __construct(private string $folder)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        OutputInterface $output,
        #[Argument('Only the routes and commands whose path, name or class holds this text')] string $filter = '',
        #[Option('Leave out where the stages are written')] bool $noFiles = false,
        #[Option('A file returning the pipelines: [\'name\' => $pipeline, …]')] string $pipelines = '',
    ): int {
        $project = $pipelines === '' && is_file("$this->folder/config/services.php");
        $file = $project ? null : realpath($pipelines === '' ? "$this->folder/pipelines.php" : $pipelines);
        if ($file === false) {
            $io->getErrorStyle()->error(
                "No project here (config/services.php), and no file {$pipelines} "
                . "(it returns ['name' => \$pipeline, …])",
            );

            return SymfonyCommand::FAILURE;
        }
        $entries = $file === null ? $this->ofProject() : $this->ofFile($file);
        $map = PipelineMap::of($entries, $filter, !$noFiles);
        if ($map === '') {
            $io->writeln($filter === ''
                ? 'No routes or console commands here.'
                : "No route or console command holds \"$filter\".");

            return SymfonyCommand::SUCCESS;
        }
        $output->write($map, false, OutputInterface::OUTPUT_RAW);

        return SymfonyCommand::SUCCESS;
    }

    /**
     * The application, then each console command, with the class making it.
     *
     * @return list<MapEntry>
     */
    private function ofProject(): array
    {
        $kernel = Kernel::boot($this->folder);
        $container = $kernel->container();
        // the commands' pipelines by name, made and resolved as the kernel makes them
        $pipelines = $kernel->pipelines();
        $entries = [];
        if ($container->has(Application::class)) {
            $application = $container->get(Application::class);
            $entries[] = $this->entry(
                PipelineExport::of($kernel->app()->describe(), $this->folder),
                null,
                new ReflectionMethod($application, 'pipeline'),
            );
        }
        $classes = $container->has(Commands::class) ? $container->get(Commands::class)->commands() : [];
        foreach ($classes as $class) {
            $made = $container->get($class);
            $pipeline = is_callable($made) ? $made() : null;
            $name = $pipeline instanceof Pipeline ? $pipeline->describe()->name : null;
            if ($name === null || !isset($pipelines[$name])) {
                continue;
            }
            $entries[] = $this->entry(
                PipelineExport::of($pipelines[$name]->describe(), $this->folder),
                Command::of($class)->name,
                new ReflectionMethod($class, '__invoke'),
            );
        }

        return $entries;
    }

    /**
     * The pipelines a file returns, by name.
     *
     * @return list<MapEntry>
     */
    private function ofFile(string $file): array
    {
        $entries = [];
        foreach (ProjectPipelines::fromFile($file) as $pipeline) {
            $entries[] = new MapEntry(PipelineExport::of($pipeline->describe(), $this->folder));
        }

        return $entries;
    }

    /** @param array<mixed> $document */
    private function entry(array $document, ?string $command, ReflectionMethod $method): MapEntry
    {
        $file = (string) $method->getFileName();
        $root = rtrim(realpath($this->folder) ?: $this->folder, '/') . '/';

        return new MapEntry(
            $document,
            $command,
            $method->getDeclaringClass()->getName(),
            str_starts_with($file, $root) ? substr($file, strlen($root)) : basename($file),
            $method->getStartLine() ?: null,
        );
    }
}
