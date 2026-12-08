<?php

declare(strict_types=1);

namespace Turnout;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Turnout\Container\Container;
use Turnout\Http\Handler;
use Turnout\Http\Server;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;
use Turnout\Trace\Traces;

/**
 * A project booted: its container, made from `config/services.php` under the project's folder,
 * and the application it names, built from it. A front controller serves the request PHP
 * received (`Kernel::boot(dirname(__DIR__))->serve()`); tests and long-running workers hand it
 * requests (it is a PSR-15 request handler). What the services define, it uses: `Traces` keeps
 * the runs, an `Observer` is told about them.
 */
final class Kernel implements RequestHandlerInterface
{
    /** @var Pipeline<ServerRequestInterface, ResponseInterface, never>|null built the first time it is asked for */
    private ?Pipeline $app = null;

    private ?Handler $handler = null;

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
            throw new \LogicException("No project in $root: there is no config/services.php");
        }
        $defined = (static fn (string $file): mixed => require $file)($file);
        if (!is_array($defined)) {
            throw new \LogicException("$file returns its definitions, an array: [Application::class => Api::class, …]");
        }
        $definitions = [];
        foreach ($defined as $id => $definition) {
            if (!is_string($id) || (!is_string($definition) && !is_object($definition))) {
                throw new \LogicException(sprintf('%s: the definition of %s is %s; a definition is a class name, a closure or an object', $file, var_export($id, true), get_debug_type($definition)));
            }
            $definitions[$id] = $definition;
        }

        return new self(new Container(array_filter([...$definitions, ...$services], static fn (string|object|null $definition): bool => $definition !== null)));
    }

    /** Answers the request PHP received, or the one given, and sends the response (see `Server`). */
    public function serve(?ServerRequestInterface $request = null): void
    {
        Server::serve($this->app(), $this->traces(), $this->observer(), $request);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->handler ??= new Handler($this->app(), $this->observer(), $this->traces());

        return $this->handler->handle($request);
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
            throw new \LogicException('No application: config/services.php names its class, Application::class => Api::class');
        }
        $container = $this->container;

        return $this->app ??= $container->get(Application::class)->pipeline()->resolve(static fn (string $class): object => $container->get($class));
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

    private function observer(): ?Observer
    {
        return $this->container->has(Observer::class) ? $this->container->get(Observer::class) : null;
    }
}
