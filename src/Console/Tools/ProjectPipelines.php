<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use Closure;
use RuntimeException;
use Turnout\Kernel;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Pipeline;

/**
 * The pipelines `export` and `view` work on: a project's (its application and console commands,
 * see `Kernel::pipelines()`), or those a file returns outside a project
 * (`return ['Users' => $pipeline, …];`, or a closure returning them).
 */
final readonly class ProjectPipelines
{
    /**
     * @return array<string, Pipeline<never, mixed, DomainError>>
     * @throws RuntimeException when the file returns something else
     */
    public static function fromFile(string $file): array
    {
        $listed = (static fn (string $file): mixed => require $file)($file);
        $listed = $listed instanceof Closure ? $listed() : $listed;
        if (!is_array($listed)) {
            throw new RuntimeException("$file returns the pipelines, an array: ['name' => \$pipeline, …]");
        }
        $pipelines = [];
        foreach ($listed as $name => $pipeline) {
            if ($pipeline instanceof Pipeline) {
                $pipelines[(string) $name] = $pipeline;
            }
        }

        return $pipelines;
    }

    /** @return array<string, Pipeline<never, mixed, DomainError>> */
    public static function ofProject(string $folder): array
    {
        return Kernel::boot($folder)->pipelines();
    }
}
