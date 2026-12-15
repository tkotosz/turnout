<?php

declare(strict_types=1);

namespace Turnout\Trace;

use LogicException;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Turnout\Log\LogFailures;
use Turnout\Pipeline\Observer;

/**
 * The observer a project's services give, told about every run the framework makes for it (the
 * kernel's requests and commands, `Pipelines::run()`): the `Observer` they define, and `LogFailures`
 * when they define a `LoggerInterface`, so what breaks is logged. Null when they define neither.
 */
final class ProjectObserver
{
    private function __construct()
    {
    }

    /** @throws LogicException when the container gives something else than an Observer or a logger */
    public static function of(ContainerInterface $container): ?Observer
    {
        $observer = $container->has(Observer::class) ? $container->get(Observer::class) : null;
        if ($observer !== null && !$observer instanceof Observer) {
            throw new LogicException(sprintf('The container gives %s for Observer', get_debug_type($observer)));
        }
        if (!$container->has(LoggerInterface::class)) {
            return $observer;
        }
        $logger = $container->get(LoggerInterface::class);
        if (!$logger instanceof LoggerInterface) {
            throw new LogicException(sprintf('The container gives %s for LoggerInterface', get_debug_type($logger)));
        }
        // a logger defined: what breaks is logged
        $logging = new LogFailures($logger);

        return $observer === null ? $logging : new Observers($observer, $logging);
    }
}
