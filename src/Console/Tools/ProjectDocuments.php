<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Export\PipelineExport;
use Turnout\Pipeline\Pipeline;
use Turnout\Viewer\Document;
use Turnout\Viewer\Documents;
use Turnout\Viewer\Folders;

/**
 * What `turnout view` shows (tkotosz/turnout-viewer): the pipelines exported on the spot, on every
 * request, and the documents in the folder of runs kept (the runs, and the version of each
 * pipeline they ran on). A pipeline exported here is its newest version.
 */
final readonly class ProjectDocuments implements Documents
{
    /**
     * @param array<string, Pipeline<mixed, mixed, DomainError>> $pipelines by name
     * @param string $root the project's folder: the documents give files relative to it
     * @param ?string $traces the folder of runs kept, or null for none
     */
    public function __construct(
        private array $pipelines,
        private string $root,
        private ?string $traces,
    ) {
    }

    public function documents(): iterable
    {
        foreach ($this->pipelines as $name => $pipeline) {
            $export = PipelineExport::of($pipeline->describe(), $this->root);
            // read as the viewer reads a file: its objects as objects
            $data = json_decode(json_encode($export, JSON_THROW_ON_ERROR), false, flags: JSON_THROW_ON_ERROR);
            // newer than any file
            yield new Document("$name (exported)", PHP_INT_MAX, $data);
        }
        if ($this->traces !== null) {
            yield from new Folders([$this->traces])->documents();
        }
    }
}
