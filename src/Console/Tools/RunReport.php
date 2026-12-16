<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

/**
 * A run kept (`turnout.trace/1`) as text, read with the document of the pipeline it ran on
 * (`turnout.pipeline/1`, for the stages' names and places): one line for `turnout runs`
 * (`summary()`), or stage by stage for `turnout run` (`of()`):
 *
 *     ✗ POST /users  Users API  20261215-222320-282692-92f1  0.93 ms  2026-12-15T22:23:20+00:00
 *     in: ServerRequest(method: "POST", path: "/users", headers: array(1), …)
 *       ✓ Same origin  0.03 ms  ServerRequest(method: "POST", path: "/users", headers: array(1), …)
 *       ⚡ Choose the endpoint  0.71 ms  BrokenPipe: RuntimeException: the user store is down
 *         · Sign up endpoint
 *           …
 *           ⚡ SaveAccount  0.01 ms  RuntimeException: the user store is down  src/…/SaveAccount.php:20
 *             thrown at vendor/…/Connection.php:88, from src/…/Users.php:42
 *
 * Each stage is marked with the rail it ended on: `✓` a value, `✗` a domain error, `⚡` it threw
 * (or an exception it let through). Its values are shown when the run kept them, long ones cut
 * (whole with `full`); a handler with what it took. Where a stage threw, the file and line of the
 * stage, and under it where the exception was thrown (and, thrown in a package, where the
 * project's code called it), when the run kept it. A choice of `choose`, a part of `all`, is named before its stages.
 */
final class RunReport
{
    /** at most this many characters of a value, unless asked for in full */
    private const int SHORT = 120;

    /** at most this many characters of a value on a run's line */
    private const int ON_A_LINE = 80;

    /** the types whose text needs no type before it: `"ada"`, `true` */
    private const array SCALARS = ['string', 'int', 'float', 'bool', 'null'];

    /** @var array<string, array<mixed>> the pipeline's stages, by id */
    private array $stages = [];

    /** @var array<string, string> the names of the choices and parts, by the start of their stages' ids */
    private array $named = [];

    /** @param array<mixed>|null $pipeline */
    private function __construct(?array $pipeline, private readonly bool $full)
    {
        if ($pipeline !== null) {
            $this->index($pipeline);
        }
    }

    /**
     * One line: whether it failed, its id, its label, how it ended (the stage that broke, the
     * exception), how long it took.
     *
     * @param array<mixed> $trace
     * @param array<mixed>|null $pipeline the document of the pipeline it ran on
     * @param string $kind what the run is (`example`, `try`), '' for one that happened
     */
    public static function summary(array $trace, ?array $pipeline, string $kind = ''): string
    {
        $report = new self($pipeline, false);
        $result = Fields::map($trace, 'result') ?? [];
        $broke = $report->broke($trace);
        $outcome = match (true) {
            $broke !== null => 'broke in ' . $report->title(Fields::string($broke, 'stage')) . ': '
                . $report->value(Fields::map($broke, 'value') ?? [], self::ON_A_LINE)
                . (Fields::string($trace, 'outcome') === 'value'
                    ? ' → ' . $report->value($result, self::ON_A_LINE)
                    : ''),
            Fields::string($trace, 'outcome') === 'error' => 'error ' . $report->value($result, self::ON_A_LINE),
            Fields::string($trace, 'outcome') === 'thrown' => 'threw ' . $report->value($result, self::ON_A_LINE),
            default => 'value ' . $report->value($result, self::ON_A_LINE),
        };

        return self::mark($trace) . ' ' . Fields::string($trace, 'id')
            . '  ' . self::label($trace) . ($kind === '' ? '' : " [$kind]")
            . "  $outcome  " . self::ms(Fields::number($trace, 'ms'));
    }

    /**
     * The run, stage by stage.
     *
     * @param array<mixed> $trace
     * @param array<mixed>|null $pipeline the document of the pipeline it ran on
     * @param bool $full values whole, as kept
     */
    public static function of(array $trace, ?array $pipeline, bool $full = false, string $kind = ''): string
    {
        $report = new self($pipeline, $full);
        $text = self::mark($trace) . ' ' . self::label($trace) . ($kind === '' ? '' : " [$kind]")
            . '  ' . Fields::string($trace, 'pipeline') . '  ' . Fields::string($trace, 'id')
            . '  ' . self::ms(Fields::number($trace, 'ms')) . '  ' . Fields::string($trace, 'at') . "\n";
        if ($pipeline === null) {
            $text .= '(the pipeline\'s document of version ' . Fields::string($trace, 'version')
                . ' is not kept: stages by their ids)' . "\n";
        }
        $text .= 'in: ' . $report->value(Fields::map($trace, 'input') ?? []) . "\n";
        foreach (self::stages($trace) as $stage) {
            $text .= $report->stage($stage, '  ', '');
        }

        return $text . Fields::string($trace, 'outcome') . ': '
            . $report->value(Fields::map($trace, 'result') ?? []) . "\n";
    }

    /**
     * The stages the run went through, each with those inside it, from its events in order.
     *
     * @param array<mixed> $trace
     * @return list<RunStage>
     */
    private static function stages(array $trace): array
    {
        $top = [];
        /** @var list<RunStage> $open */
        $open = [];
        foreach (Fields::maps($trace, 'events') as $event) {
            $id = Fields::string($event, 'stage');
            switch (Fields::string($event, 'event')) {
                case 'in':
                    $stage = new RunStage($id, $event);
                    $parent = $open === [] ? null : $open[array_key_last($open)];
                    if ($parent === null) {
                        $top[] = $stage;
                    } else {
                        $parent->inside[] = $stage;
                    }
                    $open[] = $stage;
                    break;
                case 'out':
                case 'failed':
                    // the stage it ends, and any inside it left open
                    while ($open !== []) {
                        $stage = array_pop($open);
                        if ($stage->id === $id) {
                            $stage->end = $event;
                            break;
                        }
                    }
                    break;
                default:
                    // a question or progress: of the step running, the innermost stage open
                    $running = $open === [] ? null : $open[array_key_last($open)];
                    if ($running?->id === $id) {
                        $running->notes[] = $event;
                    }
            }
        }

        return $top;
    }

    /** A stage and those inside it, indented; a single stage of a choice or part on the choice's line. */
    private function stage(RunStage $stage, string $indent, string $named): string
    {
        $end = $stage->end ?? [];
        $value = Fields::map($end, 'value') ?? [];
        $about = $this->stages[$stage->id] ?? [];
        $time = $end === [] ? 'did not end' : self::ms(Fields::number($end, 'ms') - Fields::number($stage->in, 'ms'));
        $text = $indent . self::markOf($end) . " $named" . $this->title($stage->id) . "  $time";
        if (Fields::string($about, 'kind') === 'handler') {
            $text .= '  ' . $this->value(Fields::map($stage->in, 'value') ?? [])
                . ($end === [] ? '' : ' → ' . $this->value($value));
        } elseif ($end !== []) {
            $text .= '  ' . $this->value($value);
        }
        if (Fields::string($end, 'event') === 'failed') {
            $file = Fields::string($about, 'file');
            $line = Fields::line($about, 'line');
            $text .= $file === '' ? '' : "  $file" . ($line === null ? '' : ":$line");
        }
        $text .= "\n";
        $thrown = Fields::string($end, 'event') === 'failed' ? self::thrownAt($value) : null;
        if ($thrown !== null) {
            $text .= "$indent  $thrown\n";
        }
        foreach ($stage->notes as $note) {
            $text .= "$indent  " . $this->note($note) . "\n";
        }
        // the stages inside, by the choice or part they belong to when it has a name
        $groups = [];
        foreach ($stage->inside as $inside) {
            $held = substr($inside->id, 0, (int) strrpos($inside->id, '.'));
            $last = array_key_last($groups);
            if ($last === null || $groups[$last][0] !== $held) {
                $groups[] = [$held, [$inside]];
            } else {
                $groups[$last][1][] = $inside;
            }
        }
        foreach ($groups as [$held, $stages]) {
            $name = $this->named[$held] ?? null;
            if ($name === null) {
                foreach ($stages as $inside) {
                    $text .= $this->stage($inside, "$indent  ", '');
                }
            } elseif (count($stages) === 1 && $stages[0]->inside === []) {
                $text .= $this->stage($stages[0], "$indent  ", "$name › ");
            } else {
                $text .= "$indent  · $name\n";
                foreach ($stages as $inside) {
                    $text .= $this->stage($inside, "$indent    ", '');
                }
            }
        }

        return $text;
    }

    /**
     * Where the exception was thrown (`thrown at src/Users.php:42`), and where the project's code
     * called the package it was thrown in (`, from src/Save.php:17`); null when the run did not keep it.
     *
     * @param array<mixed> $value
     */
    private static function thrownAt(array $value): ?string
    {
        $at = Fields::map($value, 'at');
        $place = $at === null ? '' : self::place($at);
        if ($at === null || $place === '') {
            return null;
        }
        $from = self::place(Fields::map($at, 'from') ?? []);

        return "thrown at $place" . ($from === '' ? '' : ", from $from");
    }

    /** @param array<mixed> $place a file and a line: `src/Users.php:42`; '' with no file */
    private static function place(array $place): string
    {
        $file = Fields::string($place, 'file');
        $line = Fields::line($place, 'line');

        return $file === '' ? '' : $file . ($line === null ? '' : ":$line");
    }

    /** @param array<mixed> $event */
    private function note(array $event): string
    {
        if (Fields::string($event, 'event') === 'asked') {
            return '? ' . $this->value(Fields::map($event, 'value') ?? [])
                . ' → ' . $this->value(Fields::map($event, 'answer') ?? []);
        }
        $progress = Fields::map($event, 'progress') ?? [];
        $total = $progress['total'] ?? null;

        return '… ' . Fields::number($progress, 'done') . (is_int($total) ? "/$total" : '')
            . rtrim(' ' . Fields::string($progress, 'label'));
    }

    /**
     * The event of the stage that broke: the first that threw, or the first a BrokenPipe left.
     *
     * @param array<mixed> $trace
     * @return array<mixed>|null
     */
    private function broke(array $trace): ?array
    {
        $events = Fields::maps($trace, 'events');
        foreach ($events as $event) {
            if (Fields::string($event, 'event') === 'failed') {
                return $event;
            }
        }
        foreach ($events as $event) {
            if (Fields::flag(Fields::map($event, 'value') ?? [], 'broken')) {
                return $event;
            }
        }

        return null;
    }

    /**
     * A value as kept: the text it was kept with (or its type, when values were not kept), cut to
     * a length unless asked for in full; in full, the data kept.
     *
     * @param array<mixed> $summary
     */
    private function value(array $summary, int $short = self::SHORT): string
    {
        $type = Fields::string($summary, 'type');
        if ($this->full && array_key_exists('full', $summary)) {
            return (string) json_encode($summary['full'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        // on one line: a line break as \n
        $text = str_replace(["\r\n", "\n", "\r"], '\n', Fields::string($summary, 'text'));
        $text = match (true) {
            $text === '' => $type,
            $type === '' || str_starts_with($text, $type) || in_array($type, self::SCALARS, true) => $text,
            default => "$type: $text",
        };

        return $this->full || mb_strlen($text) <= $short ? $text : mb_substr($text, 0, $short - 1) . '…';
    }

    private function title(string $id): string
    {
        $title = Fields::string($this->stages[$id] ?? [], 'title');

        return $title === '' ? $id : $title;
    }

    /** @param array<mixed> $pipeline */
    private function index(array $pipeline): void
    {
        foreach (Fields::maps($pipeline, 'stages') as $stage) {
            $this->stages[Fields::string($stage, 'id')] = $stage;
            $held = Fields::map($stage, 'pipeline');
            $this->index($held ?? []);
            foreach ([...Fields::maps($stage, 'choices'), ...Fields::maps($stage, 'parts')] as $named) {
                $first = Fields::maps($named, 'stages')[0] ?? null;
                if ($first !== null) {
                    $id = Fields::string($first, 'id');
                    $this->named[substr($id, 0, (int) strrpos($id, '.'))] = Fields::string($named, 'name');
                }
                $this->index($named);
            }
        }
    }

    /** @param array<mixed> $trace */
    private static function label(array $trace): string
    {
        $label = Fields::string($trace, 'label');

        return $label === '' ? Fields::string($trace, 'pipeline') : $label;
    }

    /** @param array<mixed> $trace */
    private static function mark(array $trace): string
    {
        return Fields::flag($trace, 'failed') ? '✗' : '✓';
    }

    /** @param array<mixed> $end */
    private static function markOf(array $end): string
    {
        $value = Fields::map($end, 'value') ?? [];

        return match (true) {
            $end === [] => '·',
            Fields::string($end, 'event') === 'failed', Fields::flag($value, 'broken') => '⚡',
            Fields::flag($value, 'error') => '✗',
            default => '✓',
        };
    }

    private static function ms(float $ms): string
    {
        return sprintf('%.2f ms', $ms);
    }
}
