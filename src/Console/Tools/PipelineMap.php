<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

/**
 * What `turnout map` prints: pipelines' documents (`turnout.pipeline/1`) as compact text, one
 * block per route and per console command, for a reader finding its way (a person, a coding
 * agent):
 *
 *     POST /visits  VisitEndpoint  src/Presentation/Http/Visit/VisitEndpoint.php:28
 *       Read Visitor ✗InvalidInput ✗UnreadableBody ⚡
 *       › Visit (src/Application/Visit/Visit.php:22) [CheckName ✗InvalidName (…) › CountVisit ⚡ (…)]
 *       › RespondGreeting ⚡ (src/Presentation/Http/Visit/RespondGreeting.php:18)
 *       answered: InvalidName→AnswerInvalidName ⚡ (…)  InvalidInput→Unprocessable input ⚡
 *
 * - A block is a route (a pipeline whose stages hold a `Route`: its heading the route, its own
 *   stages the rest), a pipeline without routes (a console command), or an application holding
 *   routes (its own stages, the routes counted: each has its block).
 * - Stages on the value track are joined with `›`; `✗` marks a domain error a stage gives, `⚡`
 *   a stage that may throw (not marked NoThrow); the handlers are the `answered:` line, the
 *   errors they take → the handler; `leaves:` the errors no handler takes.
 * - A pipeline a class makes (a use case) is shown inline in brackets the first time, by its
 *   name after. The parts of `all` and `validateAll`, and the choices of `choose`, are separated
 *   with `|`.
 * - Where a stage is written, relative to the project, the first time it appears; a package's
 *   file (under `vendor/`) is left out.
 */
final class PipelineMap
{
    private const string ROUTE = 'Turnout\\Http\\Routing\\Route';

    /** @var array<string, true> the classes whose pipelines were shown inline */
    private array $inlined = [];

    /** @var array<string, true> the places shown */
    private array $located = [];

    private function __construct(private readonly bool $files)
    {
    }

    /**
     * @param list<MapEntry> $entries
     * @param string $filter only the blocks whose route, name, command or class holds it (any case)
     * @param bool $files with where the stages are written
     */
    public static function of(array $entries, string $filter = '', bool $files = true): string
    {
        $map = new self($files);
        $blocks = [];
        foreach ($entries as $entry) {
            array_push($blocks, ...$map->blocks($entry, $filter));
        }

        return implode("\n", $blocks);
    }

    /** @return list<string> */
    private function blocks(MapEntry $entry, string $filter): array
    {
        $document = $entry->document;
        $name = Fields::string($document, 'name');
        $routes = self::routes($document);
        $blocks = [];
        if (!in_array($document, $routes, true) && self::matches($filter, [$name, $entry->command, $entry->class])) {
            $heading = [$entry->command ?? $name, self::short($entry->class ?? Fields::string($document, 'madeBy'))];
            $blocks[] = $this->heading(
                $heading,
                $entry->file ?? Fields::string($document, 'file'),
                $entry->line ?? Fields::line($document, 'line'),
            ) . $this->body($document);
        }
        foreach ($routes as $route) {
            $titles = array_map(
                static fn (array $stage): string => Fields::string($stage, 'title'),
                array_values(array_filter(Fields::maps($route, 'stages'), self::isRoute(...))),
            );
            $madeBy = Fields::string($route, 'madeBy');
            $file = Fields::string($route, 'file');
            if (!self::matches($filter, [...$titles, $madeBy, Fields::string($route, 'name'), $file])) {
                continue;
            }
            $blocks[] = $this->heading(
                [implode(' ', $titles), self::short($madeBy) ?? Fields::string($route, 'name')],
                $file,
                Fields::line($route, 'line'),
            ) . $this->body($route);
        }

        return $blocks;
    }

    /** @param list<?string> $parts */
    private function heading(array $parts, string $file, ?int $line): string
    {
        $parts[] = $this->files && $file !== '' ? $file . ($line === null ? '' : ":$line") : null;

        return implode('  ', array_filter($parts, static fn (?string $part): bool => $part !== null && $part !== ''))
            . "\n";
    }

    /** @param array<mixed> $pipeline */
    private function body(array $pipeline): string
    {
        $steps = [];
        $handlers = [];
        foreach (Fields::maps($pipeline, 'stages') as $stage) {
            if (Fields::string($stage, 'kind') === 'handler') {
                $handlers[] = $this->answer($stage);
            } elseif (!self::isRoute($stage)) {
                $steps[] = $this->stage($stage);
            }
        }
        $body = $steps === [] ? '' : '  ' . implode("\n  › ", $steps) . "\n";
        $body .= $handlers === [] ? '' : '  answered: ' . implode('  ', $handlers) . "\n";
        // a route not taking the request is how choose goes on to the next: not an error to read
        $leaves = array_diff(
            Fields::strings($pipeline, 'errors'),
            self::routes($pipeline) === [] ? [] : ['NotAccepted'],
        );

        return $body . ($leaves === [] ? '' : '  leaves: ' . implode(', ', $leaves) . "\n");
    }

    /** @param array<mixed> $stage */
    private function answer(array $stage): string
    {
        return implode(', ', Fields::strings($stage, 'takes')) . '→' . $this->stage($stage);
    }

    /**
     * A stage: its title, the errors it gives, whether it may throw, where it is written, and
     * what it holds.
     *
     * @param array<mixed> $stage
     */
    private function stage(array $stage): string
    {
        $title = Fields::string($stage, 'title');
        $held = Fields::map($stage, 'pipeline');
        $choices = Fields::maps($stage, 'choices');
        $parts = Fields::maps($stage, 'parts');
        if ($held === null && $choices === [] && $parts === []) {
            return $title . self::marks(Fields::strings($stage, 'errors'))
                . (($stage['breaks'] ?? true) === false ? '' : ' ⚡')
                . $this->location($stage);
        }
        $text = $title . $this->location($stage);
        $inside = [];
        if ($held !== null) {
            $madeBy = Fields::string($held, 'madeBy');
            if ($madeBy !== '' && isset($this->inlined[$madeBy])) {
                return $text;
            }
            $this->inlined[$madeBy] = true;
            $text .= ' [' . $this->inside($held) . ']';
            $inside[] = $held;
        }
        $routes = array_values(array_filter($choices, static fn (array $choice): bool => self::isRouted($choice)));
        $chosen = [];
        foreach ($choices as $choice) {
            if (!in_array($choice, $routes, true)) {
                $chosen[] = Fields::string($choice, 'name') . ': ' . $this->inside($choice);
                $inside[] = $choice;
            }
        }
        if ($routes !== []) {
            $chosen[] = count($routes) . (count($routes) === 1 ? ' route' : ' routes');
            array_push($inside, ...$routes);
        }
        foreach ($parts as $part) {
            $chosen[] = Fields::string($part, 'name') . ': ' . $this->inside($part);
            $inside[] = $part;
        }
        $text .= $chosen === [] ? '' : ' [' . implode(' | ', $chosen) . ']';

        // what it gives of its own: a construct's errors that none of the stages inside gives
        return $text . self::marks(array_values(array_diff(Fields::strings($stage, 'errors'), self::given($inside))));
    }

    /**
     * A pipeline inside a stage: its stages on the value track, then its handlers.
     *
     * @param array<mixed> $pipeline
     */
    private function inside(array $pipeline): string
    {
        $steps = [];
        $handlers = [];
        foreach (Fields::maps($pipeline, 'stages') as $stage) {
            if (Fields::string($stage, 'kind') === 'handler') {
                $handlers[] = $this->answer($stage);
            } else {
                $steps[] = $this->stage($stage);
            }
        }

        return implode(' › ', $steps) . ($handlers === [] ? '' : '; answered: ' . implode('  ', $handlers));
    }

    /** @param array<mixed> $stage */
    private function location(array $stage): string
    {
        $file = Fields::string($stage, 'file');
        $line = Fields::line($stage, 'line');
        $place = $file . ($line === null ? '' : ":$line");
        if (!$this->files || $file === '' || str_starts_with($file, 'vendor/') || isset($this->located[$place])) {
            return '';
        }
        $this->located[$place] = true;

        return " ($place)";
    }

    /**
     * The errors the stages of these pipelines give, at every level.
     *
     * @param list<array<mixed>> $pipelines
     * @return list<string>
     */
    private static function given(array $pipelines): array
    {
        $errors = [];
        foreach ($pipelines as $pipeline) {
            foreach (Fields::maps($pipeline, 'stages') as $stage) {
                array_push($errors, ...Fields::strings($stage, 'errors'));
                $held = Fields::map($stage, 'pipeline');
                array_push($errors, ...self::given([
                    ...($held === null ? [] : [$held]),
                    ...Fields::maps($stage, 'choices'),
                    ...Fields::maps($stage, 'parts'),
                ]));
            }
        }

        return $errors;
    }

    /**
     * The pipelines holding a route, at every level: the pipeline itself, or those its stages hold.
     *
     * @param array<mixed> $pipeline
     * @return list<array<mixed>>
     */
    private static function routes(array $pipeline): array
    {
        $routes = self::isRouted($pipeline) ? [$pipeline] : [];
        foreach (Fields::maps($pipeline, 'stages') as $stage) {
            $held = Fields::map($stage, 'pipeline');
            foreach ([...($held === null ? [] : [$held]), ...Fields::maps($stage, 'choices')] as $inside) {
                array_push($routes, ...self::routes($inside));
            }
        }

        return $routes;
    }

    /** @param array<mixed> $pipeline */
    private static function isRouted(array $pipeline): bool
    {
        return array_filter(Fields::maps($pipeline, 'stages'), self::isRoute(...)) !== [];
    }

    /** @param array<mixed> $stage */
    private static function isRoute(array $stage): bool
    {
        return Fields::string($stage, 'kind') === 'step' && Fields::string($stage, 'detail') === self::ROUTE;
    }

    /** @param list<string> $errors */
    private static function marks(array $errors): string
    {
        return implode('', array_map(static fn (string $error): string => " ✗$error", array_unique($errors)));
    }

    /** @param list<?string> $texts */
    private static function matches(string $filter, array $texts): bool
    {
        if ($filter === '') {
            return true;
        }
        foreach ($texts as $text) {
            if ($text !== null && stripos($text, $filter) !== false) {
                return true;
            }
        }

        return false;
    }

    private static function short(?string $class): ?string
    {
        if ($class === null || $class === '') {
            return null;
        }
        $at = strrpos($class, '\\');

        return $at === false ? $class : substr($class, $at + 1);
    }
}
