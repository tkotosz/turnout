<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Tool;

use Turnout\Console\Commands;

final readonly class Cli implements Commands
{
    public function commands(): array
    {
        return [ListTunnels::class, OpenTunnel::class, DropDatabase::class, Hello::class];
    }
}
