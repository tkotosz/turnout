<?php

declare(strict_types=1);

namespace Turnout\Console;

use Generator;
use LogicException;
use Symfony\Component\Console\Command\Command as SymfonyCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\SignalRegistry\SignalRegistry;
use Symfony\Component\Console\Style\SymfonyStyle;
use Turnout\Pipeline\Answer;
use Turnout\Pipeline\Answers;
use Turnout\Pipeline\AnswersBy;
use Turnout\Pipeline\Description\PipelineDescription;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipeline\Progress;
use Turnout\Pipeline\Report;
use Turnout\Trace\Observers;
use Turnout\Trace\Traces;

/**
 * A command's pipeline as a Symfony command: what was typed read into the input object
 * (`InputClass`, the arguments not typed asked for first), the pipeline run on it (kept by
 * `Traces` when given, labeled with the command's name; its steps written as they run with
 * `--steps`), the `Outcome` written, its code the exit code.
 *
 * Ctrl+C, for a command whose steps yield reports (and PHP with the pcntl extension): the first
 * asks the run to stop (every report from then on is answered Stop, `StopOnInterrupt`, and every
 * question unanswered), so a step that can stop early ends with its value, the outcome is written
 * and the exit code is 130. The
 * second ends the process at once, with 130. A command whose steps yield no report ends at once on
 * the first, as any program does.
 */
final class PipelineCommand extends SymfonyCommand
{
    /** The option every command has: its steps written as they run. */
    public const string STEPS = 'steps';

    /** The option of a command answering questions: yes to every yes/no question. */
    public const string YES = 'yes';

    /** Ctrl+C during the run going on (null between runs). */
    private ?Interrupt $running = null;

    private ?OutputInterface $errors = null;

    /**
     * @param Pipeline<mixed, mixed, DomainError> $pipeline resolved, ready to run; its type says
     *                                             what PHPStan checked in the command's class: it
     *                                             gives an Outcome, and no error
     * @param InputClass<object> $input its input class
     * @param AnswersQuestions|null $questions the command's class, when its steps ask questions
     * @throws LogicException when the input class has a `--steps` option of its own, or a `--yes`
     *                         one on a command answering questions
     */
    public function __construct(
        Command $command,
        private readonly Pipeline $pipeline,
        private readonly InputClass $input,
        private readonly ?Traces $traces = null,
        private readonly ?Observer $observer = null,
        private readonly ?AnswersQuestions $questions = null,
    ) {
        parent::__construct($command->name);
        $this->setDescription($command->description);
        $this->setDefinition($input->definition());
        if ($this->getDefinition()->hasOption(self::STEPS)) {
            throw new LogicException(
                "{$command->name}: --steps is an option every command has (its steps written as they run); "
                . "name the input's option otherwise",
            );
        }
        $this->addOption(
            self::STEPS,
            null,
            InputOption::VALUE_NONE,
            'Show the pipeline\'s steps as they run (on the error output)',
        );
        if ($questions !== null) {
            if ($this->getDefinition()->hasOption(self::YES)) {
                throw new LogicException(
                    "{$command->name}: --yes is the option of a command answering questions "
                    . "(yes to every yes/no question); name the input's option otherwise",
                );
            }
            $this->addOption(
                self::YES,
                'y',
                InputOption::VALUE_NONE,
                'Answer yes to every yes/no question, without asking',
            );
        }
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
        $bars = new ProgressBars($io->getErrorStyle());
        $interrupt = new Interrupt();
        $answers = new StopOnInterrupt($this->answers($input, $io, $bars, $interrupt), $interrupt);
        $this->running = $interrupt;
        $this->errors = $io->getErrorStyle();
        try {
            $outcome = $this->traces === null
                ? $this->pipeline->run($value, $observer, $answers)
                : $this->traces->run(
                    $this->pipeline->describe()->name,
                    $this->pipeline,
                    $value,
                    $name,
                    $observer,
                    answers: $answers,
                );
        } finally {
            $bars->end();
            $this->running = null;
        }
        if (!$outcome instanceof Outcome) {
            throw new LogicException(sprintf(
                '%s: the pipeline gave %s, not an Outcome: %s',
                $name,
                get_debug_type($outcome),
                $outcome instanceof Generator
                    ? 'its last step gave a generator that never ran; '
                        . 'if it yields effects (progress, questions), mark its __invoke() #[Effects]'
                    : 'answer every error (pipeError)',
            ));
        }
        self::write($outcome, $io);

        return $interrupt->pressed() ? Outcome::INTERRUPTED : $outcome->code;
    }

    /**
     * Ctrl+C, for a command whose steps yield reports: the only steps that can be asked to stop.
     *
     * @return list<int>
     */
    public function getSubscribedSignals(): array
    {
        return \defined('SIGINT') && SignalRegistry::isSupported() && self::yieldsReports($this->pipeline->describe())
            ? [\SIGINT]
            : [];
    }

    /** The first Ctrl+C asks the run to stop; the second (or one before the run) ends the process. */
    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        if ($this->running === null || $this->running->pressed()) {
            return Outcome::INTERRUPTED;
        }
        $this->running->press();
        $this->errors?->writeln('Stopping… (Ctrl+C again to end at once)');

        return false;
    }

    private static function yieldsReports(PipelineDescription $pipeline): bool
    {
        foreach ($pipeline->steps as $step) {
            foreach ($step->effects as $effect) {
                if (is_a($effect, Report::class, true)) {
                    return true;
                }
            }
            foreach ($step->holds as $held) {
                if (self::yieldsReports($held)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The answers to the effects the steps yield: the command's own (when it answers questions),
     * then progress drawn as a bar.
     */
    private function answers(InputInterface $input, SymfonyStyle $io, ProgressBars $bars, Interrupt $interrupt): Answers
    {
        $terminal = new Terminal(
            $input,
            $io,
            $this->questions !== null && $input->getOption(self::YES) === true,
            $interrupt,
        );

        return new AnswersBy(
            ...($this->questions?->answers($terminal) ?? []),
            ...[Answer::to(Progress::class, $bars->draw(...))],
        );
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
                Tone::Note => $io->getErrorStyle()->note(implode("\n", $message->lines)),
                Tone::Warning => $io->getErrorStyle()->warning(implode("\n", $message->lines)),
                Tone::Error => $io->getErrorStyle()->error(implode("\n", $message->lines)),
            };
        }
    }
}
