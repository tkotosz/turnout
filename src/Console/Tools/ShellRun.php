<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use LogicException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Tkotosz\Container\Container;
use Turnout\Console\AnswersQuestions;
use Turnout\Console\ProgressBars;
use Turnout\Console\Terminal;
use Turnout\Pipeline\Answer;
use Turnout\Pipeline\AnswersBy;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipeline\Progress;
use Turnout\Pipelines;
use Turnout\Trace\Traces;

/**
 * `run()` in `turnout shell` (the function, `shell-run.php`, hands its calls to the shell's
 * `ShellRun`): a pipeline, or the one a class makes, resolved by the project's `Pipelines` and run
 * on the input. Its result is given back, so the shell shows it and it can be kept in a variable;
 * before it, a line sums the run up (`RunSummary`). The run is kept by the project's `Traces`,
 * as a console command's is, labeled `turnout shell`, and its id given, for `turnout run <id>` and
 * the viewer. A step's questions are answered on the terminal by the class named, when it answers
 * them (`AnswersQuestions`), as a command's are; progress is drawn as a bar.
 */
final class ShellRun
{
    /** the label of the runs kept */
    public const string LABEL = 'turnout shell';

    /** the shell's, which `run()` hands its calls to */
    private static ?self $current = null;

    /**
     * @param InputInterface $input the shell's: questions are asked on it when it is a terminal
     * @param OutputInterface $output where the summaries, the questions and the progress go
     * @param string $root the project's folder, its real path
     */
    public function __construct(
        private readonly Container $container,
        private readonly InputInterface $input,
        private readonly OutputInterface $output,
        private readonly string $root,
    ) {
    }

    /** The one `run()` hands its calls to, from now on. */
    public static function use(self $run): void
    {
        self::$current = $run;
    }

    /** @throws LogicException outside the shell */
    public static function current(): self
    {
        if (self::$current === null) {
            throw new LogicException('run() is turnout shell\'s: vendor/bin/turnout shell');
        }

        return self::$current;
    }

    /**
     * Runs the pipeline, or the one the class makes, on the input: its value, or the domain error
     * it ends with.
     *
     * Not through `Pipelines::run()`, which takes neither the summary's observer nor the answers,
     * but as a console command runs one: resolved by `Pipelines`, run through the container's
     * `Traces` when it defines one, told to the summary, answered on the terminal.
     *
     * @param Pipeline<mixed, mixed, DomainError>|class-string $pipeline
     * @throws LogicException when the class makes no pipeline
     */
    public function run(Pipeline|string $pipeline, mixed $input): mixed
    {
        $resolved = $this->container->get(Pipelines::class)->resolve($pipeline);
        $name = $resolved->describe()->name;
        $traces = $this->container->has(Traces::class) ? $this->container->get(Traces::class) : null;
        $kept = $this->kept($traces);
        $summary = new RunSummary($name, $this->root);
        $io = new SymfonyStyle($this->input, $this->output);
        $bars = new ProgressBars($io->getErrorStyle());
        $answers = new AnswersBy(
            ...$this->questions($pipeline, $input, $io),
            ...[Answer::to(Progress::class, $bars->draw(...))],
        );
        try {
            return $traces === null
                ? $resolved->run($input, $summary, $answers)
                : $traces->run($name, $resolved, $input, self::LABEL, $summary, answers: $answers);
        } finally {
            $bars->end();
            // the ids begin with when the runs started: the run's is the newest
            $new = array_diff($this->kept($traces), $kept)[0] ?? null;
            $this->output->writeln($summary->summary($new), OutputInterface::OUTPUT_RAW);
        }
    }

    /**
     * The answers of the class named, when it answers its steps' questions.
     *
     * @param Pipeline<mixed, mixed, DomainError>|class-string $pipeline
     * @return list<Answer<*>>
     */
    private function questions(Pipeline|string $pipeline, mixed $input, SymfonyStyle $io): array
    {
        $made = is_string($pipeline) ? $this->container->get($pipeline) : null;

        return $made instanceof AnswersQuestions && is_object($input)
            ? $made->answers(new Terminal($this->input, $io), $input)
            : [];
    }

    /**
     * The ids of the runs kept, newest first.
     *
     * @return list<string>
     */
    private function kept(?Traces $traces): array
    {
        return $traces === null ? [] : array_column(new KeptRuns([$traces->folder() => ''])->files(), 'id');
    }
}
