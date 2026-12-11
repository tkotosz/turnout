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
     * The pipeline, or the one a class makes (named as in `->pipe(Visit::class)`), ready to run:
     * `$pipelines->resolve(SayHello::class)`.
     *
     * @template TIn
     * @template TOut
     * @template TErr of DomainError
     * @param Pipeline<TIn, TOut, TErr>|class-string $pipeline a pipeline, or a class whose `__invoke()` takes
     *     nothing and returns one (typed by tkotosz/turnout-phpstan, as where a pipeline names it)
     * @return Pipeline<TIn, TOut, TErr>
     * @throws \LogicException when the class makes no pipeline, or the container gives something else than an
     *     object for a class
     */
    public function resolve(Pipeline|string $pipeline): Pipeline
    {
        return $this->made($pipeline)->resolve(function (string $class): object {
            $object = $this->container->get($class);
            if (!is_object($object)) {
                throw new \LogicException("The container gives no object for $class");
            }

            return $object;
        });
    }

    /**
     * The pipeline, or the one a class makes, resolved and run on the input: its value, or the
     * domain error it ends with. `$pipelines->run(Visit::class, new Visitor('ada'))`.
     *
     * @template TIn
     * @template TOut
     * @template TErr of DomainError
     * @param Pipeline<TIn, TOut, TErr>|class-string $pipeline a pipeline, or a class that makes one (see resolve())
     * @param TIn $input
     * @return TOut|TErr
     * @throws \LogicException when the class makes no pipeline, or the container gives something else than an
     *     object for a class
     */
    public function run(Pipeline|string $pipeline, mixed $input): mixed
    {
        return $this->resolve($pipeline)($input);
    }

    /**
     * The pipeline given, or the one the class makes (the container makes the class).
     *
     * @template TIn
     * @template TOut
     * @template TErr of DomainError
     * @param Pipeline<TIn, TOut, TErr>|class-string $pipeline
     * @return Pipeline<TIn, TOut, TErr>
     * @throws \LogicException when the class makes no pipeline
     */
    private function made(Pipeline|string $pipeline): Pipeline
    {
        if ($pipeline instanceof Pipeline) {
            return $pipeline;
        }
        $maker = $this->container->get($pipeline);
        $made = is_callable($maker) ? $maker() : null;
        if (!$made instanceof Pipeline) {
            throw new \LogicException("$pipeline makes no pipeline: its __invoke() takes nothing and returns one");
        }
        /** @var Pipeline<TIn, TOut, TErr> $made the class's, as tkotosz/turnout-phpstan types it where it is named */

        return $made;
    }
}
