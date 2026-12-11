<?php

declare(strict_types=1);

namespace Example\Tests;

use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/** The example's own container, as the kernel boots it, with no runs kept. */
final class TestContainer
{
    public static function create(): Container
    {
        return Kernel::boot(dirname(__DIR__), [Traces::class => null])->container();
    }
}
