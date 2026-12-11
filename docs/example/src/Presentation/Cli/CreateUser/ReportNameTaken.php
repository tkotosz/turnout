<?php

declare(strict_types=1);

namespace Example\Presentation\Cli\CreateUser;

use Example\Domain\NameTaken;
use Turnout\Console\Outcome;

/** The name is taken: an [ERROR] block, exit code 1, as the endpoint's 409. */
final readonly class ReportNameTaken
{
    public function __invoke(NameTaken $e): Outcome
    {
        return Outcome::failure("$e->name is taken.");
    }
}
