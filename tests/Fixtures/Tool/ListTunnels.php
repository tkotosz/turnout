<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Tool;

use Turnout\Console\Command;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Console\Table;
use Turnout\Console\Tone;
use Turnout\Pipeline\Pipeline;

/** `tunnels:list`: data, as a table. */
#[Command('tunnels:list', 'The open tunnels', tags: [Kind::Read])]
final readonly class ListTunnels
{
    /** @return Pipeline<NoInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NoInput::class, 'List tunnels')
            ->pipe(static fn (NoInput $input): Outcome => Outcome::table(Table::of([
                ['kind' => 'proxy', 'port' => 1080, 'alive' => true],
                ['kind' => 'rabbitmq', 'port' => 15672, 'alive' => false],
            ]))->with(Tone::Note, '2 tunnels'))
            ->pipeError(SomethingBroke::class);
    }
}
