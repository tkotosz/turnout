<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use RuntimeException;
use Turnout\Console\Tools\Tries\BehatTries;
use Turnout\Kernel;
use Turnout\Pipeline\Export\PipelineExport;
use Turnout\Viewer\Document;
use Turnout\Viewer\Documents;
use Turnout\Viewer\Folders;

/**
 * What `turnout view` shows (tkotosz/turnout-viewer), read on every request the viewer makes: the
 * pipelines exported on the spot, a project's (its application and console commands) or those a
 * file returns, and the documents in the folder of runs kept (the runs, and the version of each
 * pipeline they ran on). A pipeline exported here is its newest version.
 *
 * A project's example runs, those its tests keep in `var/examples/`, are given as examples, when
 * the folder is there (looked for on every request: the tests may make it while the viewer runs);
 * so are the runs of the scenarios tried from the viewer (`var/tries/`, see `BehatTries`): made by
 * the tests on their test data too, never something that happened.
 */
final readonly class ProjectDocuments implements Documents
{
    /** the folder of a project's example runs, the runs its tests keep */
    public const string EXAMPLES = 'var/examples';

    /** the folder of the scenarios tried from the viewer, and their runs */
    public const string TRIES = BehatTries::FOLDER;

    /**
     * @param string $root the project's folder: the documents give files relative to it
     * @param ?string $file a file returning the pipelines (`['name' => $pipeline, …]`), or null for
     *     the project's own
     * @param ?string $traces a folder of runs kept, read instead of the project's
     */
    public function __construct(
        private string $root,
        private ?string $file = null,
        private ?string $traces = null,
    ) {
    }

    /** @throws RuntimeException when the project can't be booted, or the file gives no pipelines */
    public function documents(): iterable
    {
        $examples = [];
        if ($this->file === null) {
            $kernel = Kernel::boot($this->root);
            $pipelines = $kernel->pipelines();
            $traces = $this->traces ?? $kernel->traces()?->folder();
            $root = rtrim($this->root, '/');
            $examples = array_values(array_filter(
                ["$root/" . self::EXAMPLES, "$root/" . self::TRIES],
                is_dir(...),
            ));
        } else {
            $pipelines = ProjectPipelines::fromFile($this->file);
            $traces = $this->traces;
        }
        foreach ($pipelines as $name => $pipeline) {
            $export = PipelineExport::of($pipeline->describe(), $this->root);
            // read as the viewer reads a file: its objects as objects
            $data = json_decode(json_encode($export, JSON_THROW_ON_ERROR), false, flags: JSON_THROW_ON_ERROR);
            // newer than any file
            yield new Document("$name (exported)", PHP_INT_MAX, $data);
        }
        if ($traces !== null || $examples !== []) {
            yield from new Folders($traces === null ? [] : [$traces], $examples)->documents();
        }
    }
}
