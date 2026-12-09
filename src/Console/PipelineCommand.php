<?php

declare(strict_types=1);

namespace Turnout\Console;

use Symfony\Component\Console\Command\Command as SymfonyCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;
use Turnout\Trace\Observers;
use Turnout\Trace\Traces;

/**
 * A command's pipeline as a Symfony command: what was typed read into the input object
 * (`InputClass`, the arguments not typed asked for first), the pipeline run on it (kept by
 * `Traces` when given, labeled with the command's name; its steps written as they run with
 * `--steps`), the `Outcome` written, its code the exit code.
 */
final class PipelineCommand extends SymfonyCommand
{
    /** The option every command has: its steps written as they run. */
    public const string STEPS = 'steps';

    /**
     * @param Pipeline<mixed, mixed, DomainError> $pipeline resolved, ready to run; its type says
     *                                             what PHPStan checked in the command's class: it
     *                                             gives an Outcome, and no error
     * @param InputClass<object> $input its input class
     * @throws \LogicException when the input class has a `--steps` option of its own
     */
    public function __construct(
        Command $command,
        private readonly Pipeline $pipeline,
        private readonly InputClass $input,
        private readonly ?Traces $traces = null,
        private readonly ?Observer $observer = null,
    ) {
        parent::__construct($command->name);
        $this->setDescription($command->description);
        $this->setDefinition($input->definition());
        if ($this->getDefinition()->hasOption(self::STEPS)) {
            throw new \LogicException("{$command->name}: --steps is an option every command has (its steps written as they run); name the input's option otherwise");
        }
        $this->addOption(self::STEPS, null, InputOption::VALUE_NONE, 'Show the pipeline\'s steps as they run (on the error output)');
    }

    protected function interact(InputInterface $input, OutputInterface $output): void
    {
        $this->input->ask($input, new SymfonyStyle($input, $output));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $value = $this->input->read($input);
        $name = (string) $this->getName();
        $observer = $input->getOption(self::STEPS) === true ? self::showing($io, $this->observer) : $this->observer;
        $outcome = $this->traces === null
            ? $this->pipeline->run($value, $observer)
            : $this->traces->run($this->pipeline->describe()->name, $this->pipeline, $value, $name, $observer);
        if (!$outcome instanceof Outcome) {
            throw new \LogicException(sprintf('%s: the pipeline gave %s, not an Outcome: answer every error (pipeError)', $name, get_debug_type($outcome)));
        }
        self::write($outcome, $io);

        return $outcome->code;
    }

    /** The steps shown on the error output, beside the observer the project gives, if any. */
    private static function showing(SymfonyStyle $io, ?Observer $observer): Observer
    {
        $steps = new ShowSteps($io->getErrorStyle());

        return $observer === null ? $steps : new Observers($observer, $steps);
    }

    private static function write(Outcome $outcome, SymfonyStyle $io): void
    {
        foreach ($outcome->messages as $message) {
            match ($message->tone) {
                Tone::Text => $io->writeln($message->lines, OutputInterface::OUTPUT_RAW),
                // one block, its lines together (given as a list, Symfony parts them with empty lines)
                Tone::Success => $io->success(implode("\n", $message->lines)),
                Tone::Warning => $io->getErrorStyle()->warning(implode("\n", $message->lines)),
                Tone::Error => $io->getErrorStyle()->error(implode("\n", $message->lines)),
            };
        }
    }
}
