<?php

declare(strict_types=1);

namespace Turnout;

use Psr\Container\ContainerInterface;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Pipeline;

/**
 * Pipelines made ready to run, and run: each class a pipeline names made by the container, and
 * each class that makes a pipeline (a route, a use case), that pipeline resolved in turn. The
 * kernel resolves the application and the console commands with it; anything else running a
 * pipeline whose steps are named by class (a test, a worker) asks the container for it too: it
 * is autowired.
 */
final readonly class Pipelines
{
    public function __construct(private ContainerInterface $container)
    {
    }

    /**
     * The pipeline, ready to run: `$pipelines->resolve(new SayHello()())`.
     *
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
            $object = $this->container->get($class);
            if (!is_object($object)) {
                throw new \LogicException("The container gives no object for $class");
            }

            return $object;
        });
    }

    /**
     * The pipeline a class makes (its `__invoke()`: a use case, a route), resolved and run on the
     * input: its value, or the domain error it ends with. `$pipelines->run($visit, new Visitor('ada'))`.
     *
     * @template TIn
     * @template TOut
     * @template TErr of DomainError
     * @param callable(): Pipeline<TIn, TOut, TErr> $maker
     * @param TIn $input
     * @return TOut|TErr
     * @throws \LogicException when the container gives something else than an object for a class
     */
    public function run(callable $maker, mixed $input): mixed
    {
        return $this->resolve($maker())($input);
    }
}
