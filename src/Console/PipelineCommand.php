<?php

declare(strict_types=1);

namespace Turnout\Console;

use Symfony\Component\Console\Command\Command as SymfonyCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;
use Turnout\Trace\Traces;

/**
 * A command's pipeline as a Symfony command: what was typed read into the input object
 * (`InputClass`), the pipeline run on it (kept by `Traces` when given, labeled with the
 * command's name), the `Outcome` written, its code the exit code.
 */
final class PipelineCommand extends SymfonyCommand
{
    /**
     * @param Pipeline<mixed, mixed, DomainError> $pipeline resolved, ready to run; its type says
     *                                             what PHPStan checked in the command's class: it
     *                                             gives an Outcome, and no error
     * @param InputClass<object> $input its input class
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
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $value = $this->input->read($input);
        $name = (string) $this->getName();
        $outcome = $this->traces === null
            ? $this->pipeline->run($value, $this->observer)
            : $this->traces->run($this->pipeline->describe()->name, $this->pipeline, $value, $name, $this->observer);
        if (!$outcome instanceof Outcome) {
            throw new \LogicException(sprintf('%s: the pipeline gave %s, not an Outcome: answer every error (pipeError)', $name, get_debug_type($outcome)));
        }
        self::write($outcome, new SymfonyStyle($input, $output));

        return $outcome->code;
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
