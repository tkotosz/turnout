<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Tool;

/** What a command of the tool does: the tags its guard reads. */
enum Kind: string
{
    case Read = 'read';
    case Tunnel = 'tunnel';
    case Write = 'write';
}
