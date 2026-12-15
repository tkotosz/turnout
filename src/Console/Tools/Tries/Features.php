<?php

declare(strict_types=1);

namespace Turnout\Console\Tools\Tries;

/**
 * The scenarios of feature files (see `FeatureFile`), by the label their example runs are kept
 * under: `<Feature> › <Scenario>`, an outline's row its values added.
 */
final readonly class Features
{
    /** @param array<string, list<Line>> $scenarios each scenario's steps, by its label */
    private function __construct(private array $scenarios)
    {
    }

    /**
     * The scenarios of the files given; of two with the same label, the first.
     *
     * @param list<string> $files
     */
    public static function read(array $files): self
    {
        $scenarios = [];
        foreach ($files as $file) {
            $feature = @file_get_contents($file);
            if (is_string($feature)) {
                $scenarios += FeatureFile::scenarios($feature);
            }
        }

        return new self($scenarios);
    }

    /**
     * The steps of the scenario of a label; null when none has it.
     *
     * @return ?list<Line>
     */
    public function scenario(string $label): ?array
    {
        return $this->scenarios[$label] ?? null;
    }
}
