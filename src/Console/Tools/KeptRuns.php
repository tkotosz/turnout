<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;
use Turnout\Kernel;

/**
 * The runs kept as files, for `turnout runs` and `turnout run`: the `turnout.trace/1` documents in
 * folders laid out as `Traces` writes them (a folder per pipeline, `_pipelines/` beside them with
 * the version of each pipeline a run ran on), at any depth, each folder with what its runs are
 * (`example`, `try`, or '' for runs that happened).
 */
final readonly class KeptRuns
{
    /** the folder of the pipelines' documents, beside the runs' (see Traces) */
    private const string DOCUMENTS = '_pipelines';

    /**
     * the folder of a project's example runs, those its tests keep (`TURNOUT_EXAMPLES=1`); named
     * here, not by the viewer's classes, so the tools run without the viewer installed
     */
    public const string EXAMPLES = 'var/examples';

    /** @param array<string, string> $folders each folder → what its runs are */
    public function __construct(private array $folders)
    {
    }

    /**
     * A project's: the folder its `Traces` keeps the runs in (`var/traces` when the project can't
     * be booted, or defines none), and `var/examples` and `var/tries` when they are there.
     */
    public static function ofProject(string $folder): self
    {
        try {
            $traces = Kernel::boot($folder)->traces()?->folder() ?? "$folder/var/traces";
        } catch (Throwable) {
            // a project that can't be booted: its runs are what tells why
            $traces = "$folder/var/traces";
        }

        return new self([$traces => '', "$folder/" . self::EXAMPLES => 'example', "$folder/var/tries" => 'try']);
    }

    /**
     * The runs a tool reads in a folder: those in the folder given (`--traces`), else a project's,
     * or only its example runs (`--examples`); null outside a project with no folder given.
     */
    public static function in(string $folder, string $traces, bool $examples): ?self
    {
        return match (true) {
            $traces !== '' => new self([$traces => '']),
            !is_file("$folder/config/services.php") => null,
            $examples => new self(["$folder/" . self::EXAMPLES => 'example']),
            default => self::ofProject($folder),
        };
    }

    /**
     * The runs, newest first (by their ids, which start with when they ran): each its file and
     * what it is; read when asked for (`trace()`).
     *
     * @return list<array{file: string, id: string, kind: string}>
     */
    public function files(): array
    {
        $runs = [];
        foreach ($this->folders as $folder => $kind) {
            if (!is_dir($folder)) {
                continue;
            }
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS),
            );
            /** @var SplFileInfo $file */
            foreach ($files as $file) {
                $path = $file->getPathname();
                if ($file->getExtension() === 'json' && basename(dirname($path)) !== self::DOCUMENTS) {
                    $runs[] = ['file' => $path, 'id' => $file->getBasename('.json'), 'kind' => $kind];
                }
            }
        }
        usort($runs, static fn (array $a, array $b): int => [$b['id'], $b['file']] <=> [$a['id'], $a['file']]);

        return $runs;
    }

    /**
     * A run's document; null when the file is not one.
     *
     * @return array<mixed>|null
     */
    public static function trace(string $file): ?array
    {
        $trace = json_decode((string) @file_get_contents($file), true);

        return is_array($trace) && ($trace['format'] ?? null) === 'turnout.trace/1' ? $trace : null;
    }

    /**
     * The document of the pipeline a run ran on, in the version it ran on: kept beside the run's
     * folder; null when it is not there.
     *
     * @param array<mixed> $trace
     * @return array<mixed>|null
     */
    public static function pipelineOf(string $file, array $trace): ?array
    {
        $folder = dirname($file);
        $version = Fields::string($trace, 'version');
        $file = dirname($folder) . '/' . self::DOCUMENTS . '/' . basename($folder) . "-$version.json";
        $document = json_decode((string) @file_get_contents($file), true);

        return is_array($document) && Fields::string($document, 'version') === $version ? $document : null;
    }
}
