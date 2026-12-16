<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Behat;

use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

/**
 * The container the scenarios run on: the in-memory visits, and the runs kept as examples when
 * TURNOUT_EXAMPLES names a folder (relative to the project), as a try's is named. The project is
 * the folder Behat runs in: the tests run it in a copy of this one (TriedProject).
 */
final class TestContainer
{
    private function __construct()
    {
    }

    public static function create(): Container
    {
        $root = (string) getcwd();
        $folder = (string) getenv('TURNOUT_EXAMPLES');

        return Kernel::boot($root, [
            Visits::class => new Visits(),
            Traces::class => $folder === ''
                ? null
                : static fn (Container $c): Traces => new Traces(
                    "$root/$folder",
                    Keep::Every,
                    values: true,
                    root: $root,
                    label: static fn (): ?string => $c->get(CurrentExample::class)->label,
                ),
        ])->container();
    }
}
