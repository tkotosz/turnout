<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Mistakes;

use Turnout\Console\Commands;

final readonly class Mistakes implements Commands
{
    public function commands(): array
    {
        return [TakenName::class, Unanswered::class];
    }
}
