<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Shell\App;

use Turnout\Pipeline\Effect;

/**
 * Whether to forget someone's visits: asked before they are.
 *
 * @implements Effect<bool>
 */
final readonly class SureToForget implements Effect
{
    public function __construct(public string $name)
    {
    }
}
