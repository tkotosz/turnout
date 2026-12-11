<?php

declare(strict_types=1);

namespace Turnout;

use Psr\Container\ContainerInterface;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Pipeline;

/**
 * A pipeline made ready to run: each class it names made by the container, and each class that
 * makes a pipeline (a route, a use case), that pipeline resolved in turn. The kernel resolves the
 * application and the console commands with it; anything else running a pipeline whose steps are
 * named by class (a test, a worker) asks the container for it too: it is autowired.
 */
final readonly class PipelineResolver
{
    public function __construct(private ContainerInterface $container)
    {
    }

    /**
     * @template TIn
     * @template TOut
     * @template TErr of DomainError
     * @param Pipeline<TIn, TOut, TErr> $pipeline
     * @return Pipeline<TIn, TOut, TErr>
     * @throws \LogicException when the container gives something else than an object for a class
     */
    public function resolve(Pipeline $pipeline): Pipeline
    {
        return $pipeline->resolve(function (string $class): object {
            $made = $this->container->get($class);
            if (!is_object($made)) {
                throw new \LogicException("The container gives no object for $class");
            }

            return $made;
        });
    }
}
