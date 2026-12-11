<?php

declare(strict_types=1);

namespace Example\Application\ImportUsers;

use Example\Application\ImportUsers\Component\AddAll;
use Example\Application\ImportUsers\Data\Import;
use Example\Domain\NameTaken;
use Example\Domain\User;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** Users imported from a list, in their order. */
final readonly class ImportUsers
{
    /** @return Pipeline<Import, list<User>, NameTaken|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Import::class, 'Import users')
            ->pipe(AddAll::class);
    }
}
