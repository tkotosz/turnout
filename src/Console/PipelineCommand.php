<?php

declare(strict_types=1);

namespace Turnout\Console;

use Generator;
use JsonException;
use LogicException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command as SymfonyCommand;
use Symfony\Component\Console\Helper\Table as SymfonyTable;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\SignalRegistry\SignalRegistry;
use Symfony\Component\Console\Style\SymfonyStyle;
use Turnout\Console\Tools\MapEntry;
use Turnout\Console\Tools\PipelineMap;
use Turnout\Pipeline\Answer;
use Turnout\Pipeline\Answers;
use Turnout\Pipeline\AnswersBy;
use Turnout\Pipeline\Description\PipelineDescription;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Export\PipelineExport;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipeline\Progress;
use Turnout\Pipeline\Report;
use Turnout\Trace\ObservedRun;
use Turnout\Trace\Observers;
use Turnout\Trace\Traces;

/**
 * A command's pipeline as a Symfony command: what was typed read into the input object
 * (`InputClass`, the arguments not typed asked for first), the application's `Guard` asked, when
 * there is one, the pipeline run on it (kept by `Traces` when given, labeled with the command's
 * name; its steps written as they run with `--steps`), the `Outcome` written as `--format` says,
 * its code the exit code.
 *
 * Ctrl+C, for a command whose steps yield reports (and PHP with the pcntl extension): the first
 * asks the run to stop (every report from then on is answered Stop, `StopOnInterrupt`, and every
 * question unanswered), so a step that can stop early ends with its value, the outcome is written
 * and the exit code is 130. The
 * second ends the process at once, with 130. A command whose steps yield no report ends at once on
 * the first, as any program does.
 *
 * SIGTERM, what a container runtime or a process manager sends to stop a program (`docker stop`,
 * systemd), is taken the same way, so a long-running command (a worker) ends its round and exits:
 * the first asks the run to stop, the second ends the process; the exit code is 143
 * (`Outcome::TERMINATED`).
 */
final class PipelineCommand extends SymfonyCommand
{
    public const string PIPELINE = 'pipeline';

    /** The option every command has: its steps written as they run. */
    public const string STEPS = 'steps';

    /** The option every command has: how it writes what it gives (`Format`). */
    public const string FORMAT = 'format';

    /**
     * How the data and the errors are written: as they are, and with `--quiet` too ("Only errors
     * are displayed", Symfony says; the data is what the command is run for). `--silent` leaves
     * them out.
     */
    private const int QUIET_TOO = OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET;

    /** Ctrl+C during the run going on (null between runs). */
    private ?Interrupt $running = null;

    /** The signal that asked the run going on to stop, SIGINT or SIGTERM (null when none did). */
    private ?int $stoppedBy = null;

    private ?OutputInterface $errors = null;

    /**
     * @param Pipeline<never, mixed, DomainError> $pipeline resolved, ready to run; its type says
     *                                             what PHPStan checked in the command's class: it
     *                                             gives an Outcome, and no error
     * @param InputClass<object> $input its input class
     * @param AnswersQuestions|null $questions the command's class, when its steps ask questions
     * @param Guard|null $guard the application's, asked before the pipeline runs
     * @param class-string|null $commandClass the class making the pipeline
     * @throws LogicException when the input class has a `--pipeline`, `--steps` or `--format` option of its own,
     *                         or an argument, option or shortcut Symfony's application has
     *                         (`command`, `--help`, `-v`, …)
     */
    public function __construct(
        private readonly Command $command,
        private readonly Pipeline $pipeline,
        private readonly InputClass $input,
        private readonly ?Traces $traces = null,
        private readonly ?Observer $observer = null,
        private readonly ?AnswersQuestions $questions = null,
        private readonly ?Guard $guard = null,
        private readonly ?string $commandClass = null,
    ) {
        parent::__construct($command->name);
        $this->setDescription($command->described());
        $this->setDefinition($input->definition());
        self::refuseApplicationNames($command, $this->getDefinition());
        if ($this->getDefinition()->hasOption(self::PIPELINE)) {
            throw new LogicException(
                "{$command->name}: --pipeline is an option every command has; name the input's option otherwise",
            );
        }
        if ($this->getDefinition()->hasOption(self::STEPS)) {
            throw new LogicException(
                "{$command->name}: --steps is an option every command has (its steps written as they run); "
                . "name the input's option otherwise",
            );
        }
        if ($this->getDefinition()->hasOption(self::FORMAT)) {
            throw new LogicException(
                "{$command->name}: --format is an option every command has (text, csv or json); "
                . "name the input's option otherwise",
            );
        }
        $this->addOption(
            self::PIPELINE,
            null,
            InputOption::VALUE_NONE,
            'Show the pipeline without running the command',
        );
        $this->addOption(
            self::STEPS,
            null,
            InputOption::VALUE_NONE,
            'Show the pipeline\'s steps as they run (on the error output)',
        );
        $this->addOption(
            self::FORMAT,
            null,
            InputOption::VALUE_REQUIRED,
            'How to write what it gives: text, csv or json (csv and json: only the data on the output)',
            Format::Text->value,
            array_map(static fn (Format $format): string => $format->value, Format::cases()),
        );
    }

    /** Inspect before Symfony asks for or validates arguments. Leave tokens after -- alone. */
    public function run(InputInterface $input, OutputInterface $output): int
    {
        if (!$input->hasParameterOption('--' . self::PIPELINE, true)) {
            return parent::run($input, $output);
        }
        $entry = new MapEntry(
            PipelineExport::of($this->pipeline->describe()),
            $this->command->name,
            $this->commandClass,
        );
        $output->write(PipelineMap::of([$entry], files: false), false, OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }

    /**
     * Without a terminal nobody is asked anything: neither the arguments not typed (`interact()`,
     * which Symfony skips for an input that is not interactive) nor a step's questions.
     */
    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        if (!Terminal::attached($input)) {
            $input->setInteractive(false);
        }
    }

    /**
     * Symfony's application puts its own argument and options on every command line (`command`,
     * `--help`, `--quiet`, `-v`, …): an input class naming one again would fail only when the
     * command runs, so it is refused when the command is made.
     *
     * @throws LogicException naming the first one taken
     */
    private static function refuseApplicationNames(Command $command, InputDefinition $definition): void
    {
        $application = new Application()->getDefinition();
        foreach ($definition->getArguments() as $argument) {
            if ($application->hasArgument($argument->getName())) {
                throw new LogicException(
                    "{$command->name}: the argument \"{$argument->getName()}\" is Symfony's application's "
                    . "(the command's name); name the input's argument otherwise",
                );
            }
        }
        foreach ($definition->getOptions() as $option) {
            $names = [$option->getName(), ...($option->isNegatable() ? ['no-' . $option->getName()] : [])];
            foreach ($names as $name) {
                if ($application->hasOption($name) || $application->hasNegation($name)) {
                    throw new LogicException(
                        "{$command->name}: --$name is an option of Symfony's application; "
                        . "name the input's option otherwise",
                    );
                }
            }
            foreach (explode('|', $option->getShortcut() ?? '') as $shortcut) {
                if ($shortcut !== '' && $application->hasShortcut($shortcut)) {
                    throw new LogicException(
                        "{$command->name}: -$shortcut is a shortcut of Symfony's application; "
                        . "give the input's option another one",
                    );
                }
            }
        }
    }

    protected function interact(InputInterface $input, OutputInterface $output): void
    {
        $this->input->ask($input, new SymfonyStyle($input, $output));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $chosen = $input->getOption(self::FORMAT);
        $format = is_string($chosen) ? Format::tryFrom($chosen) : null;
        if ($format === null) {
            $invalid = Outcome::invalid([self::FORMAT => 'text, csv or json']);
            self::write($invalid, $io, Format::Text);

            return $invalid->code;
        }
        $value = $this->input->read($input);
        $refused = $this->guard?->refuse($this->command, $value);
        if ($refused !== null) {
            self::write($refused, $io, $format);

            return $refused->code;
        }
        $name = (string) $this->getName();
        $observer = $input->getOption(self::STEPS) === true ? self::showing($io, $this->observer) : $this->observer;
        $bars = new ProgressBars($io->getErrorStyle());
        $interrupt = new Interrupt();
        $answers = new StopOnInterrupt($this->answers($value, $input, $io, $bars, $interrupt), $interrupt);
        $this->running = $interrupt;
        $this->stoppedBy = null;
        $this->errors = $io->getErrorStyle();
        try {
            $outcome = $this->traces === null
                ? ObservedRun::run($this->pipeline->describe()->name, $this->pipeline, $value, $observer, $answers)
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
        self::write($outcome, $io, $format);

        return $interrupt->pressed() ? self::stoppedCode($this->stoppedBy) : $outcome->code;
    }

    /** 143 for a run SIGTERM stopped, 130 for one Ctrl+C (SIGINT) stopped. */
    private static function stoppedCode(?int $signal): int
    {
        return \defined('SIGTERM') && $signal === \SIGTERM ? Outcome::TERMINATED : Outcome::INTERRUPTED;
    }

    /**
     * Ctrl+C and SIGTERM, for a command whose steps yield reports: the only steps that can be asked
     * to stop.
     *
     * @return list<int>
     */
    public function getSubscribedSignals(): array
    {
        return \defined('SIGINT') && SignalRegistry::isSupported() && self::yieldsReports($this->pipeline->describe())
            ? [\SIGINT, \SIGTERM]
            : [];
    }

    /**
     * The first Ctrl+C or SIGTERM asks the run to stop; the second (or one before the run) ends the
     * process.
     */
    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        if ($this->running === null || $this->running->pressed()) {
            return self::stoppedCode($this->stoppedBy ?? $signal);
        }
        $this->stoppedBy = $signal;
        $this->running->press();
        $this->errors?->writeln(
            $signal === \SIGINT ? 'Stopping… (Ctrl+C again to end at once)' : 'Stopping… (asked to stop)',
        );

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
    private function answers(
        object $value,
        InputInterface $input,
        SymfonyStyle $io,
        ProgressBars $bars,
        Interrupt $interrupt,
    ): Answers {
        $terminal = new Terminal($input, $io, $interrupt);

        return new AnswersBy(
            ...($this->questions?->answers($terminal, $value) ?? []),
            ...[Answer::to(Progress::class, $bars->draw(...))],
        );
    }

    /** The steps shown on the error output, beside the observer the project gives, if any. */
    private static function showing(SymfonyStyle $io, ?Observer $observer): Observer
    {
        $steps = new ShowSteps($io->getErrorStyle());

        return $observer === null ? $steps : new Observers($observer, $steps);
    }

    /**
     * The outcome written: with `text`, its table drawn and its messages as they are; with `csv`
     * and `json`, only the data on the output (the table, else the text lines) and every message
     * on the error output. The data (the table, the text lines) and the errors are written with
     * `--quiet` too, which leaves out the other messages; `--silent` leaves out everything.
     *
     * @throws JsonException when a value cannot be written as JSON (a float that is not a number)
     */
    private static function write(Outcome $outcome, SymfonyStyle $io, Format $format): void
    {
        $data = $format === Format::Text ? null : ($outcome->table ?? self::lines($outcome));
        if ($format === Format::Text && $outcome->table !== null) {
            $io->write(self::drawn($outcome->table, $io), false, self::QUIET_TOO);
        }
        if ($data instanceof Table) {
            $written = $format === Format::Csv ? self::csv($data) : self::json($data->keyed());
            $io->write($written, false, self::QUIET_TOO);
        } elseif ($data !== null) {
            $written = $format === Format::Csv ? self::csvLines($data) : self::json($data);
            $io->write($written, false, self::QUIET_TOO);
        }
        foreach ($outcome->messages as $message) {
            if ($format !== Format::Text) {
                self::writeAside($message, $outcome->table === null, $io);
                continue;
            }
            match ($message->tone) {
                Tone::Text => $io->writeln($message->lines, self::QUIET_TOO),
                // one block, its lines together (given as a list, Symfony parts them with empty lines)
                Tone::Success => $io->success(implode("\n", $message->lines)),
                Tone::Note => $io->getErrorStyle()->note(implode("\n", $message->lines)),
                Tone::Warning => $io->getErrorStyle()->warning(implode("\n", $message->lines)),
                Tone::Error => self::error($io->getErrorStyle(), $message->lines),
            };
        }
    }

    /**
     * The table drawn as Symfony's style draws it (`SymfonyStyle::table()`, an empty line after),
     * into text: the style writes it at the normal verbosity, which `--quiet` leaves out.
     */
    private static function drawn(Table $table, SymfonyStyle $io): string
    {
        $drawn = new BufferedOutput(OutputInterface::VERBOSITY_NORMAL, $io->isDecorated(), $io->getFormatter());
        $style = clone SymfonyTable::getStyleDefinition('symfony-style-guide');
        $style->setCellHeaderFormat('<info>%s</info>');
        (new SymfonyTable($drawn))
            ->setStyle($style)
            ->setHeaders($table->columns)
            ->setRows(array_map(
                static fn (array $row): array => array_map(self::cell(...), $row),
                $table->rows,
            ))
            ->render();

        return $drawn->fetch() . "\n";
    }

    /**
     * An `[ERROR]` block, drawn as Symfony's style draws it into text and written with `--quiet`
     * too: the style writes it at the normal verbosity.
     *
     * @param list<string> $lines
     */
    private static function error(SymfonyStyle $errors, array $lines): void
    {
        $block = new BufferedOutput(OutputInterface::VERBOSITY_NORMAL, $errors->isDecorated(), $errors->getFormatter());
        (new SymfonyStyle(new ArrayInput([]), $block))->error(implode("\n", $lines));
        $errors->write($block->fetch(), false, self::QUIET_TOO);
    }

    /**
     * A message with `csv` or `json`: on the error output, so the output holds only the data.
     * Text lines are the data when there is no table, so they are written already.
     */
    private static function writeAside(Message $message, bool $linesAreData, SymfonyStyle $io): void
    {
        $errors = $io->getErrorStyle();
        match ($message->tone) {
            Tone::Text => $linesAreData ? null : $errors->writeln($message->lines, OutputInterface::OUTPUT_RAW),
            Tone::Success => $errors->success(implode("\n", $message->lines)),
            Tone::Note => $errors->note(implode("\n", $message->lines)),
            Tone::Warning => $errors->warning(implode("\n", $message->lines)),
            Tone::Error => self::error($errors, $message->lines),
        };
    }

    /**
     * The outcome's text lines, the data of an outcome without a table; null when it has none.
     *
     * @return list<string>|null
     */
    private static function lines(Outcome $outcome): ?array
    {
        $lines = [];
        foreach ($outcome->messages as $message) {
            if ($message->tone === Tone::Text) {
                $lines = [...$lines, ...$message->lines];
            }
        }

        return $lines === [] ? null : $lines;
    }

    /** A value as a table or CSV shows it: true and false as words, null as nothing. */
    private static function cell(string|int|float|bool|null $value): string
    {
        return match (true) {
            $value === true => 'true',
            $value === false => 'false',
            default => (string) $value,
        };
    }

    private static function csv(Table $table): string
    {
        $csv = self::csvRow($table->columns);
        foreach ($table->rows as $row) {
            $csv .= self::csvRow(array_map(self::cell(...), $row));
        }

        return $csv;
    }

    /** @param list<string> $lines */
    private static function csvLines(array $lines): string
    {
        $csv = '';
        foreach ($lines as $line) {
            $csv .= self::csvRow([$line]);
        }

        return $csv;
    }

    /**
     * A row of CSV, as RFC 4180 writes it: values between commas, a value with a comma, a double
     * quote or a line break between double quotes (a double quote in it doubled).
     *
     * @param list<string> $values
     */
    private static function csvRow(array $values): string
    {
        return implode(',', array_map(
            static fn (string $value): string => strpbrk($value, ",\"\r\n") === false
                ? $value
                : '"' . str_replace('"', '""', $value) . '"',
            $values,
        )) . "\n";
    }

    /** @throws JsonException */
    private static function json(mixed $data): string
    {
        return json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                | JSON_PRESERVE_ZERO_FRACTION,
        ) . "\n";
    }
}
