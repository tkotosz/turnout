<?php

declare(strict_types=1);

namespace Turnout\Console\Tools\Tries;

use Turnout\Viewer\StepKeyword;

/**
 * A feature file's scenarios, read a line at a time, by the label their example runs are kept
 * under: `<Feature> › <Scenario>`; for each row of a scenario outline's examples, its values added
 * (`Visit › A name is refused (name: "r2d2")`), the outline's title alone giving its first row.
 * Each with its steps: the Backgrounds' first (the feature's, then its rule's), and an outline's
 * row's values put in place of its `<placeholders>`.
 *
 * Gherkin as it is written in English (`Feature:`, `Scenario Outline:`, `Given`, …): tags, comments
 * and descriptions are skipped; a step's table (its rows as written) or its text block (`"""` or
 * ```` ``` ````, its indentation taken off) is kept as its argument.
 */
final class FeatureFile
{
    private const string SECTION = '/^(Feature|Rule|Background|Scenario Outline|Scenario Template|Scenarios|Scenario'
        . '|Examples|Example):\s*(.*)$/';
    private const string STEP = '/^(Given|When|Then|And|But|\*)\s+(.+)$/';

    /** @var array<string, list<Line>> */
    private array $scenarios = [];

    private string $feature = '';

    /** @var list<Step> the feature's Background */
    private array $background = [];

    private bool $inRule = false;

    /** @var list<Step> the Background of the rule read */
    private array $ruleBackground = [];

    /** what the steps read belong to: a Background (the feature's or a rule's), a scenario, or nothing */
    private ?string $block = null;

    private string $title = '';

    private bool $outline = false;

    /** @var list<Step> */
    private array $steps = [];

    /** @var list<list<list<string>>> an outline's examples: tables, each its rows' cells, the names first */
    private array $examples = [];

    private bool $inExamples = false;

    /** @var ?array{delimiter: string, indent: int} the text block being read */
    private ?array $textBlock = null;

    private function __construct()
    {
    }

    /** @return array<string, list<Line>> each scenario's steps, by its label */
    public static function scenarios(string $feature): array
    {
        $file = new self();
        foreach (preg_split('/\R/', $feature) ?: [] as $line) {
            $file->read($line);
        }
        $file->endScenario();

        return $file->scenarios;
    }

    private function read(string $line): void
    {
        $trimmed = trim($line);
        if ($this->textBlock !== null) {
            $this->readText($line, $trimmed);

            return;
        }
        if ($trimmed === '' || $trimmed[0] === '#' || $trimmed[0] === '@') {
            return;
        }
        $last = $this->steps === [] ? null : $this->steps[array_key_last($this->steps)];
        if ($trimmed[0] === '|') {
            if ($this->inExamples && $this->examples !== []) {
                $this->examples[array_key_last($this->examples)][] = self::cells($trimmed);
            } elseif ($last !== null) {
                $last->rows[] = $trimmed;
            }

            return;
        }
        if ((str_starts_with($trimmed, '"""') || str_starts_with($trimmed, '```')) && $last !== null) {
            $indent = strlen($line) - strlen(ltrim($line));
            $this->textBlock = ['delimiter' => substr($trimmed, 0, 3), 'indent' => $indent];
            $last->block = [];

            return;
        }
        if (preg_match(self::SECTION, $trimmed, $section) === 1) {
            $this->section($section[1], $section[2]);

            return;
        }
        if ($this->block !== null && preg_match(self::STEP, $trimmed, $step) === 1) {
            $keyword = StepKeyword::tryFrom($step[1]) ?? $last->keyword ?? StepKeyword::Given;
            $this->steps[] = new Step($keyword, $step[2]);
        }
        // anything else is a description
    }

    private function readText(string $line, string $trimmed): void
    {
        $text = $this->textBlock;
        $last = $this->steps === [] ? null : $this->steps[array_key_last($this->steps)];
        if ($text === null || $last === null) {
            return;
        }
        if (str_starts_with($trimmed, $text['delimiter'])) {
            $this->textBlock = null;

            return;
        }
        // its indentation taken off, as far as the delimiter's
        $last->block[] = (string) preg_replace('/^[ \t]{0,' . $text['indent'] . '}/', '', $line);
    }

    private function section(string $keyword, string $title): void
    {
        if ($keyword === 'Examples' || $keyword === 'Scenarios') {
            $this->inExamples = true;
            $this->examples[] = [];

            return;
        }
        $this->endScenario();
        $this->inExamples = false;
        $this->title = $title;
        $this->outline = in_array($keyword, ['Scenario Outline', 'Scenario Template'], true);
        $this->block = match ($keyword) {
            'Feature', 'Rule' => null,
            'Background' => $this->inRule ? 'rule' : 'feature',
            default => 'scenario',
        };
        if ($keyword === 'Feature') {
            $this->feature = $title;
            $this->background = [];
            $this->inRule = false;
        }
        if ($keyword === 'Rule') {
            $this->inRule = true;
            $this->ruleBackground = [];
        }
    }

    /** The scenario read is done: its steps kept under its labels, or the Background's kept for the next. */
    private function endScenario(): void
    {
        $steps = $this->steps;
        $this->steps = [];
        if ($this->block === 'feature') {
            $this->background = $steps;
        } elseif ($this->block === 'rule') {
            $this->ruleBackground = $steps;
        }
        if ($this->block !== 'scenario') {
            return;
        }
        $steps = [...$this->background, ...$this->ruleBackground, ...$steps];
        $label = "$this->feature › $this->title";
        if (!$this->outline) {
            $this->scenarios[$label] ??= self::lines($steps, []);
        }
        foreach ($this->examples as $table) {
            $names = $table[0] ?? [];
            foreach (array_slice($table, 1) as $cells) {
                $values = [];
                foreach ($names as $index => $name) {
                    $values[$name] = $cells[$index] ?? '';
                }
                $lines = self::lines($steps, $values);
                $this->scenarios["$label (" . self::row($values) . ')'] ??= $lines;
                $this->scenarios[$label] ??= $lines;
            }
        }
        $this->examples = [];
        $this->block = null;
    }

    /**
     * The steps, an outline's row's values put in place of its placeholders.
     *
     * @param list<Step> $steps
     * @param array<string, string> $values
     * @return list<Line>
     */
    private static function lines(array $steps, array $values): array
    {
        $placeholders = [];
        foreach ($values as $name => $value) {
            $placeholders["<$name>"] = $value;
        }

        return array_map(
            static fn (Step $step): Line => new Line(
                $step->keyword,
                strtr($step->line, $placeholders),
                $step->argument() === null ? null : strtr($step->argument(), $placeholders),
            ),
            $steps,
        );
    }

    /**
     * The values of a row, by their columns' names, as a label gives them: `name: "r2d2"`.
     *
     * @param array<string, string> $values
     */
    private static function row(array $values): string
    {
        $written = [];
        foreach ($values as $name => $value) {
            $written[] = "$name: \"$value\"";
        }

        return implode(', ', $written);
    }

    /** @return list<string> a table row's cells, `\|` and `\\` read as `|` and `\` */
    private static function cells(string $row): array
    {
        $cells = preg_split('/(?<!\\\\)\|/', trim(trim($row), '|')) ?: [];

        return array_map(
            static fn (string $cell): string => strtr(trim($cell), ['\\|' => '|', '\\\\' => '\\']),
            $cells,
        );
    }
}
