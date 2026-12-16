<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use LogicException;
use Psy\CodeCleaner\NoReturnValue;
use Psy\Configuration;
use Psy\Exception\BreakException;
use Psy\Output\Theme;
use Psy\Shell as PsySH;
use Psy\VersionUpdater\Checker;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;
use Turnout\Environment;
use Turnout\Kernel;
use Turnout\Pipelines;

/**
 * `turnout shell`: a prompt in the project, on PsySH (psy/psysh, installed for development): the
 * kernel booted, its container (`$container`) and `Pipelines` (`$pipelines`) at hand, and
 * `run(Visit::class, $input)` running a pipeline with a line summing the run up (`ShellRun`). A
 * services file laid over `config/services.php` (`--services tests/services.php`) changes what it
 * runs on, as `Kernel::boot()` lays the services it is given. `--execute '<code>'` runs one piece
 * of code, shows its result and exits; with `--json`, it answers as one line of JSON (`ShellAnswer`),
 * for the viewer's scratchpad and for tools.
 *
 * PsySH is set up for the project: the classes of its own namespaces (its `composer.json`)
 * imported, so they are typed by their short names, and loaded; no update check; the project
 * trusted, so its `.psysh.php` applies. When PHP has pcntl, PsySH runs the session in a fork of
 * the process (kept as PsySH has it): what a line changes in memory is there in the next one, and
 * a fatal error goes back to the session as it was before the line (a database keeps what the
 * line wrote).
 */
#[AsCommand(
    'shell',
    'Opens a PHP prompt in the project (PsySH), its container and pipelines at hand',
    help: 'In a project\'s folder: its container ($container), its Pipelines ($pipelines) and '
        . 'run(<class or pipeline>, $input), which runs a pipeline, keeps the run as its Traces say and '
        . 'sums it up before the result. --services <file> lays the definitions a file returns over '
        . 'config/services.php (tests/services.php: the in-memory adapters). --execute \'<code>\' runs '
        . 'the code, shows its result and exits; with --json, it answers as one line of JSON: the result as '
        . 'HTML, what the code printed, what it threw, and the runs it kept. '
        . 'Needs psy/psysh (composer require --dev psy/psysh).',
)]
final readonly class Shell
{
    /** @param class-string|string $psysh the class of PsySH's shell: a test names one that is not there */
    public function __construct(private string $folder, private string $psysh = PsySH::class)
    {
    }

    public function __invoke(
        InputInterface $input,
        OutputInterface $output,
        SymfonyStyle $io,
        #[Option('A file returning definitions to lay over config/services.php')] string $services = '',
        #[Option('Code to run: its result is shown, then the shell exits')] string $execute = '',
        #[Option('With --execute: the answer as one line of JSON (result as HTML, output, thrown, runs kept)')]
        bool $json = false,
    ): int {
        if ($json && $execute === '') {
            $io->getErrorStyle()->error('--json answers what --execute runs: --execute \'<code>\' --json');

            return Command::INVALID;
        }
        if (!class_exists($this->psysh)) {
            $io->getErrorStyle()->error('The shell is PsySH, a package of its own: composer require --dev psy/psysh');

            return Command::FAILURE;
        }
        // files are given relative to the project's folder, as PHP gives them: its real path
        $root = (string) realpath($this->folder);
        try {
            $kernel = Kernel::boot($this->folder, $services === '' ? [] : $this->laid($services));
        } catch (Throwable $mistake) {
            if ($json) {
                $answer = ShellAnswer::threw($mistake, $root, 1, '', []);
                $output->writeln($answer->json($root), OutputInterface::OUTPUT_RAW);

                return Command::FAILURE;
            }
            if (!$mistake instanceof LogicException) {
                throw $mistake;
            }
            // outside a project too: there is no config/services.php
            $io->getErrorStyle()->error($mistake->getMessage());

            return Command::FAILURE;
        }
        $container = $kernel->container();
        // with --json, what the code and run() print is kept for the answer
        $shown = $json ? new BufferedOutput() : $output;
        $run = new ShellRun($container, $input, $shown, $root);
        ShellRun::use($run);
        require_once __DIR__ . '/shell-run.php';

        $casters = new ShellCasters($root);
        $config = new Configuration(['trustProject' => 'always']);
        $config->addCasters($casters->casters());
        if ($execute !== '') {
            // what it shows in colors when the output has them, in PsySH's styles, as its prompt does
            $config->setColorMode(
                $shown->isDecorated() ? Configuration::COLOR_MODE_FORCED : Configuration::COLOR_MODE_DISABLED,
            );
            $outputs = [$shown, $shown instanceof ConsoleOutputInterface ? $shown->getErrorOutput() : $shown];
            foreach ($outputs as $one) {
                $config->theme()->applyStyles($one->getFormatter(), !Theme::grayExists($one->getFormatter()));
            }
        }
        $shell = new PsySH($config);
        // the command's output for the imports and --execute; the prompt takes PsySH's own
        $shell->setOutput($shown);
        $shell->setScopeVariables(['container' => $container, 'pipelines' => $container->get(Pipelines::class)]);
        // the project's classes by their short names, from the first line on; PsySH's own
        // implicitUse refuses a short name on the second line that uses it (0.12.24)
        $classes = ProjectClasses::of($this->folder);
        if ($classes->uses() !== '') {
            $shell->execute($classes->uses());
        }
        if ($shown instanceof BufferedOutput) {
            $answer = self::answer($shell, $execute, $shown, $run, $casters, $root);
            $output->writeln($answer->json($root), OutputInterface::OUTPUT_RAW);

            return $answer->exit();
        }
        if ($execute !== '') {
            return self::execute($shell, $execute);
        }
        // the prompt: the line it starts with, no update check, the classes loaded for ls, doc,
        // show and completion
        $config->setStartupMessage(self::startup($root, $services, $container->get(Environment::class)->name));
        $config->setUpdateCheck(Checker::NEVER);
        $classes->warm();

        return $shell->run();
    }

    /** The code run, its result shown: 0, or 1 when it threw (the exception shown), or the code it exited with. */
    private static function execute(PsySH $shell, string $code): int
    {
        try {
            $result = $shell->execute($code, true);
        } catch (BreakException $exit) {
            return $exit->getCode();
        } catch (Throwable $thrown) {
            $shell->writeException($thrown);

            return Command::FAILURE;
        }
        $shell->writeReturnValue($result);

        return Command::SUCCESS;
    }

    /** The code run, as --json answers it: its result, what it printed, what it threw, the runs it kept. */
    private static function answer(
        PsySH $shell,
        string $code,
        BufferedOutput $shown,
        ShellRun $run,
        ShellCasters $casters,
        string $root,
    ): ShellAnswer {
        // the line PsySH runs the code's first line on: what it adds before the code (the imports)
        $firstLine = $shell->execute('__LINE__', true);
        try {
            $result = $shell->execute($code, true);
        } catch (BreakException $exit) {
            return ShellAnswer::none($shown->fetch(), $run->kept(), $exit->getCode());
        } catch (Throwable $thrown) {
            $firstLine = is_int($firstLine) ? $firstLine : 1;

            return ShellAnswer::threw($thrown, $root, $firstLine, $shown->fetch(), $run->kept());
        }

        return $result instanceof NoReturnValue
            ? ShellAnswer::none($shown->fetch(), $run->kept())
            : ShellAnswer::returned($result, $casters, $shown->fetch(), $run->kept());
    }

    /**
     * The definitions a services file returns, to lay over the project's.
     *
     * @return array<string, string|object|null>
     * @throws LogicException when there is no such file, or it returns something else
     */
    private function laid(string $services): array
    {
        $file = str_starts_with($services, '/') ? $services : "$this->folder/$services";
        if (!is_file($file)) {
            throw new LogicException("--services: there is no file $services");
        }
        $defined = (static fn (string $file): mixed => require $file)($file);
        $mistake = new LogicException(
            "$services returns the definitions to lay over config/services.php, an array: "
            . '[Users::class => InMemoryUsers::class, Traces::class => null, …]',
        );
        if (!is_array($defined)) {
            throw $mistake;
        }
        $definitions = [];
        foreach ($defined as $id => $definition) {
            if (!is_string($id) || (!is_string($definition) && !is_object($definition) && $definition !== null)) {
                throw $mistake;
            }
            $definitions[$id] = $definition;
        }

        return $definitions;
    }

    /** The line the shell starts with: the files its container is made from, and what is at hand. */
    private static function startup(string $root, string $services, string $environment): string
    {
        $laid = str_starts_with($services, "$root/") ? substr($services, strlen("$root/")) : $services;

        return 'The container: config/services.php' . ($laid === '' ? '' : ", $laid laid over it")
            . " (APP_ENV $environment). At hand: \$container, \$pipelines, run(<class or pipeline>, \$input).";
    }
}
