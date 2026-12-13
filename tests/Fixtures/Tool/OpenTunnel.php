<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Tool;

use Turnout\Console\Command;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\Pipeline;

/** `tunnels:open <environment>`: a tunnel command. */
#[Command('tunnels:open', 'Opens a tunnel', tags: [Kind::Tunnel])]
final readonly class OpenTunnel
{
    /** @return Pipeline<OpenTunnelInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(OpenTunnelInput::class, 'Open a tunnel')
            ->pipe(static fn (OpenTunnelInput $input): Outcome => Outcome::success("Opened $input->environment"))
            ->pipeError(SomethingBroke::class);
    }
}
