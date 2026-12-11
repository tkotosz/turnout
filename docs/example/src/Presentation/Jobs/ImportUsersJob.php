<?php

declare(strict_types=1);

namespace Example\Presentation\Jobs;

use Example\Application\ImportUsers\Data\Import;
use Example\Application\ImportUsers\ImportUsers;
use Example\Domain\NameTaken;
use Example\Domain\User;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Trace\Traces;

/**
 * A way in that is neither a request nor a command: a queue's consumer, given each import as a
 * message. It runs the ImportUsers use case with Traces::run(), so its runs are kept and replayed
 * as a request's are.
 */
final readonly class ImportUsersJob
{
    public function __construct(private Pipelines $pipelines, private Traces $traces)
    {
    }

    /** @return list<User>|NameTaken|BrokenPipe */
    public function handle(Import $import): array|NameTaken|BrokenPipe
    {
        return $this->traces->run(
            'Import users job',
            $this->pipelines->resolve(ImportUsers::class),
            $import,
            label: count($import->rows) . ' users',
        );
    }
}
