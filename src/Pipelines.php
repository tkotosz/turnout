<?php

declare(strict_types=1);

namespace Turnout;

use LogicException;
use Psr\Container\ContainerInterface;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Pipeline;
use Turnout\Testing\StandIn;
use Turnout\Trace\ObservedRun;
use Turnout\Trace\ProjectObserver;
use Turnout\Trace\Traces;

/**
 * Pipelines made ready to run, and run: each class a pipeline names made by the container, and
 * each class that makes a pipeline (a route, a use case), that pipeline resolved in turn. The
 * kernel resolves the application and the console commands with it; anything else running a
 * pipeline whose steps are named by class (a test, a worker) asks the container for it too: it
 * is autowired. A pipeline it runs is kept and observed as the kernel's runs are (see run()).
 */
final readonly class Pipelines
{
    /** @param array<class-string, Pipeline<mixed, mixed, DomainError>> $standIns see with() */
    public function __construct(private ContainerInterface $container, private array $standIns = [])
    {
    }

    /**
     * The same, but these pipelines standing in for the ones the classes named make: a test running
     * an endpoint with a stand-in for its use case (`Testing\StandIn`). Only for a class that makes a
     * pipeline; a step named by class is always made by the container.
     *
     * @param array<class-string, Pipeline<mixed, mixed, DomainError>|StandIn> $standIns
     */
    public function with(array $standIns): self
    {
        $pipelines = array_map(
            static fn (Pipeline|StandIn $standIn): Pipeline => $standIn instanceof StandIn
                ? $standIn->pipeline()
                : $standIn,
            $standIns,
        );

        return new self($this->container, [...$this->standIns, ...$pipelines]);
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
     * @throws LogicException when the class makes no pipeline, or the container gives something else than an
     *     object for a class
     */
    public function resolve(Pipeline|string $pipeline): Pipeline
    {
        return $this->made($pipeline)->resolve(function (string $class): object {
            if (isset($this->standIns[$class])) {
                return $this->standIns[$class];
            }
            $object = $this->container->get($class);
            if (!is_object($object)) {
                throw new LogicException("The container gives no object for $class");
            }

            return $object;
        });
    }

    /**
     * The pipeline, or the one a class makes, resolved and run on the input: its value, or the
     * domain error it ends with. `$pipelines->run(Visit::class, new Visitor('ada'))`.
     *
     * Run as the kernel runs a request or a command: kept by the container's `Traces` when it
     * defines one, under the pipeline's name (`Pipeline::for(Visitor::class, 'Visit')`: `Visit`),
     * and told to the observer the kernel tells (the container's `Observer`, and `LogFailures`
     * when it defines a logger; see ProjectObserver). Code that keeps the run itself, under a name
     * of its own (`Traces::run()`), hands it the pipeline `resolve()` gives instead.
     *
     * @template TIn
     * @template TOut
     * @template TErr of DomainError
     * @param Pipeline<TIn, TOut, TErr>|class-string $pipeline a pipeline, or a class that makes one (see resolve())
     * @param TIn $input
     * @return TOut|TErr
     * @throws LogicException when the class makes no pipeline, or the container gives something else than an
     *     object for a class
     */
    public function run(Pipeline|string $pipeline, mixed $input): mixed
    {
        $resolved = $this->resolve($pipeline);
        $name = $resolved->describe()->name;
        $observer = ProjectObserver::of($this->container);
        $traces = $this->traces();

        return $traces === null
            ? ObservedRun::run($name, $resolved, $input, $observer)
            : $traces->run($name, $resolved, $input, observer: $observer);
    }

    /**
     * Where the runs are kept, when the container defines it.
     *
     * @throws LogicException when the container gives something else than Traces
     */
    private function traces(): ?Traces
    {
        if (!$this->container->has(Traces::class)) {
            return null;
        }
        $traces = $this->container->get(Traces::class);
        if (!$traces instanceof Traces) {
            throw new LogicException(sprintf('The container gives %s for Traces', get_debug_type($traces)));
        }

        return $traces;
    }

    /**
     * The pipeline given, or the one the class makes (the container makes the class).
     *
     * @template TIn
     * @template TOut
     * @template TErr of DomainError
     * @param Pipeline<TIn, TOut, TErr>|class-string $pipeline
     * @return Pipeline<TIn, TOut, TErr>
     * @throws LogicException when the class makes no pipeline
     */
    private function made(Pipeline|string $pipeline): Pipeline
    {
        if ($pipeline instanceof Pipeline) {
            return $pipeline;
        }
        if (isset($this->standIns[$pipeline])) {
            /** @var Pipeline<TIn, TOut, TErr> $standIn standing in for the class's, as with() was told */
            $standIn = $this->standIns[$pipeline];

            return $standIn;
        }
        $maker = $this->container->get($pipeline);
        $made = is_callable($maker) ? $maker() : null;
        if (!$made instanceof Pipeline) {
            throw new LogicException("$pipeline makes no pipeline: its __invoke() takes nothing and returns one");
        }
        /** @var Pipeline<TIn, TOut, TErr> $made the class's, as tkotosz/turnout-phpstan types it where it is named */

        return $made;
    }
}
