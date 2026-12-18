<?php

declare(strict_types=1);

namespace Turnout;

use Generator;
use Http\Discovery\Psr17Factory;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Symfony\Component\Console\Command\Command as SymfonyCommand;
use Symfony\Component\Console\Command\LazyCommand;
use Tkotosz\Container\Container;
use Turnout\Console\AnswersQuestions;
use Turnout\Console\Command;
use Turnout\Console\Commands;
use Turnout\Console\Guard;
use Turnout\Console\InputClass;
use Turnout\Console\PipelineCommand;
use Turnout\Http\Cors;
use Turnout\Http\Emitter;
use Turnout\Http\Handler;
use Turnout\Http\Middlewares;
use Turnout\Http\Stack;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;
use Turnout\Trace\ProjectObserver;
use Turnout\Trace\Traces;

/**
 * A project booted: its container, made from `config/services.php` under the project's folder,
 * and the application and console commands it names, built from it. A front controller serves the
 * request PHP received (`Kernel::boot(dirname(__DIR__))->serve()`); tests and long-running
 * workers hand it requests (it is a PSR-15 request handler); `vendor/bin/turnout`, or the
 * application's own binary, runs its commands. What the services define, it uses: `Traces` keeps
 * the runs, an `Observer` is told about them, `Cors` says which cross-origin requests are allowed,
 * a `LoggerInterface` logs what breaks, a `Guard` decides which commands may run, `Middlewares`
 * lists the PSR-15 middleware every request goes through first. Its
 * `Environment` (`APP_ENV`, the `.env` files) is in the container for the definitions.
 */
final class Kernel implements RequestHandlerInterface
{
    /** @var Pipeline<ServerRequestInterface, ResponseInterface, never>|null built the first time it is asked for */
    private ?Pipeline $app = null;

    private ?RequestHandlerInterface $handler = null;

    private function __construct(private readonly Container $container)
    {
    }

    /**
     * The project in a folder: `config/services.php` there returns its definitions (see
     * `Container`). The services given go over them: a test replaces a part
     * (`[Users::class => new Users(up: false)]`), or takes one away with null (`[Traces::class
     * => null]`: no runs kept).
     *
     * @param array<string, string|object|null> $services
     */
    public static function boot(string $root, array $services = []): self
    {
        $file = rtrim($root, '/') . '/config/services.php';
        if (!is_file($file)) {
            throw new LogicException("No project in $root: there is no config/services.php");
        }
        $defined = (static fn (string $file): mixed => require $file)($file);
        if (!is_array($defined)) {
            throw new LogicException("$file returns its definitions, an array: [Application::class => Api::class, …]");
        }
        $definitions = [];
        foreach ($defined as $id => $definition) {
            if (!is_string($id) || (!is_string($definition) && !is_object($definition))) {
                throw new LogicException(sprintf(
                    '%s: the definition of %s is %s; a definition is a class name, a closure or an object',
                    $file,
                    var_export($id, true),
                    get_debug_type($definition),
                ));
            }
            $definitions[$id] = $definition;
        }

        // the environment first: the definitions may ask for it, and the services may replace it
        $environment = [Environment::class => Environment::of($root)];

        return new self(new Container(array_filter(
            [...$environment, ...$definitions, ...$services],
            static fn (string|object|null $definition): bool => $definition !== null,
        )));
    }

    /**
     * Answers the request PHP received (read from its globals with the PSR-7 implementation
     * installed, found by php-http/discovery), or the one given, and sends the response
     * (`Emitter`), as `Server::serve()` does, through the middleware the services list.
     */
    public function serve(?ServerRequestInterface $request = null): void
    {
        $request ??= new Psr17Factory()->createServerRequestFromGlobals();

        Emitter::emit($this->handle($request));
    }

    /** The request answered: through the middleware the services list (`Middlewares`), then the application. */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->handler ??= new Stack($this->middlewares(), new Handler(
            $this->app(),
            $this->observer(),
            $this->traces(),
            $this->cors(),
        ));

        return $this->handler->handle($request);
    }

    /**
     * The middleware the services list (`Middlewares::class => …`; none without it), each made by
     * the container.
     *
     * @return list<MiddlewareInterface>
     */
    private function middlewares(): array
    {
        if (!$this->container->has(Middlewares::class)) {
            return [];
        }

        return array_map(
            fn (string $class): MiddlewareInterface => $this->container->get($class),
            $this->container->get(Middlewares::class)->middlewares(),
        );
    }

    /** The cross-origin requests allowed, when the services define them (`Cors::class => …`). */
    private function cors(): ?Cors
    {
        return $this->container->has(Cors::class) ? $this->container->get(Cors::class) : null;
    }

    /**
     * The application's pipeline, built once: the classes it names (its routes, steps and
     * handlers named by class) resolved by the container, so a class the container cannot build
     * fails here, before any request.
     *
     * @return Pipeline<ServerRequestInterface, ResponseInterface, never>
     */
    public function app(): Pipeline
    {
        if (!$this->container->has(Application::class)) {
            throw new LogicException(
                'No application: config/services.php names its class, Application::class => Api::class',
            );
        }
        return $this->app ??= $this->container->get(Pipelines::class)
            ->resolve($this->container->get(Application::class)->pipeline());
    }

    /**
     * The application's console commands (`Commands::class` in the services; none without it),
     * as Symfony commands, made when one runs: its class and the classes its pipeline names
     * resolved by the container then. Listing them reads only their `#[Command]`.
     *
     * @return list<SymfonyCommand>
     * @throws LogicException when a class listed has no `#[Command]`
     */
    public function commands(): array
    {
        if (!$this->container->has(Commands::class)) {
            return [];
        }
        $commands = [];
        foreach ($this->container->get(Commands::class)->commands() as $class) {
            $command = Command::of($class);
            $commands[] = new LazyCommand(
                $command->name,
                [],
                $command->described(),
                false,
                fn (): SymfonyCommand => $this->command($class, $command),
            );
        }

        return $commands;
    }

    /**
     * Every pipeline of the project by its name, resolved: the application's (when the services
     * name one) and each console command's. What `turnout export` prints and `turnout view` shows.
     *
     * @return array<string, Pipeline<mixed, mixed, DomainError>>
     * @throws LogicException when two have the same name
     */
    public function pipelines(): array
    {
        $pipelines = [];
        if ($this->container->has(Application::class)) {
            $pipelines[$this->app()->describe()->name] = $this->app();
        }
        foreach ($this->commandPipelines() as $pipeline) {
            $name = $pipeline->describe()->name;
            if (isset($pipelines[$name])) {
                throw new LogicException(
                    "Two pipelines are named $name: the viewer and the runs kept tell them apart by name",
                );
            }
            $pipelines[$name] = $pipeline;
        }

        return $pipelines;
    }

    /**
     * The console commands alone, keyed by the class making each pipeline.
     *
     * @return Generator<class-string, Pipeline<mixed, mixed, DomainError>>
     */
    public function commandPipelines(): Generator
    {
        if ($this->container->has(Commands::class)) {
            foreach ($this->container->get(Commands::class)->commands() as $class) {
                yield $class => $this->commandPipeline($class);
            }
        }
    }

    public function container(): Container
    {
        return $this->container;
    }

    /** Where the runs are kept, when the services define it. */
    public function traces(): ?Traces
    {
        return $this->container->has(Traces::class) ? $this->container->get(Traces::class) : null;
    }

    /**
     * A command, made: its class's pipeline, resolved, read from the command line on its input
     * class, and run with the project's `Traces` and `Observer`.
     *
     * @param class-string $class
     */
    private function command(string $class, Command $command): PipelineCommand
    {
        $pipeline = $this->commandPipeline($class);
        $input = InputClass::of($this->inputClass($class, $pipeline));
        $made = $this->container->get($class);

        return new PipelineCommand(
            $command,
            $pipeline,
            $input,
            $this->traces(),
            $this->observer(),
            $made instanceof AnswersQuestions ? $made : null,
            $this->container->has(Guard::class) ? $this->container->get(Guard::class) : null,
            $class,
        );
    }

    /**
     * The pipeline a command's class makes, resolved.
     *
     * @param class-string $class
     * @return Pipeline<mixed, mixed, DomainError>
     */
    private function commandPipeline(string $class): Pipeline
    {
        $made = $this->container->get($class);
        $pipeline = is_callable($made) ? $made() : null;
        if (!$pipeline instanceof Pipeline) {
            throw new LogicException(
                "$class is a console command: its __invoke() makes the command's pipeline, "
                . "Pipeline<TInput, Outcome, never>",
            );
        }
        return $this->container->get(Pipelines::class)->resolve($pipeline);
    }

    /**
     * The class a command's pipeline takes.
     *
     * @param class-string $class the command's
     * @param Pipeline<mixed, mixed, DomainError> $pipeline
     * @return class-string
     */
    private function inputClass(string $class, Pipeline $pipeline): string
    {
        $input = ltrim($pipeline->describe()->inputType, '\\');
        if (!class_exists($input)) {
            throw new LogicException(
                "$class: a command's pipeline takes a class (its arguments and options), not $input; NoInput for none",
            );
        }

        return $input;
    }

    /** The services' `Observer`, and `LogFailures` when they define a logger (see ProjectObserver). */
    private function observer(): ?Observer
    {
        return ProjectObserver::of($this->container);
    }
}
