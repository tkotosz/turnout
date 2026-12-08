<?php

declare(strict_types=1);

namespace Turnout\Container;

use Psr\Container\ContainerInterface;

/**
 * Builds an application's objects, each once. A class is built from its constructor: a parameter
 * typed with a class or an interface gets the container's entry for it; otherwise its default
 * value, or null when it takes null. What that can't build has a definition (an application's
 * `config/services.php`), by the name asked for:
 *
 * - a class name: that class is built instead (`Application::class => Api::class`);
 * - a closure: called once with the container, its result the entry;
 * - any other object: the entry, as it is (a test replacing a part).
 *
 * A failure names the chain of entries that led to it (`Api → CreateUser → Users`).
 */
final class Container implements ContainerInterface
{
    /** @var array<string, mixed> each entry built, by name */
    private array $built = [];

    /** @var list<string> the entries being built, the first asked for first */
    private array $building = [];

    /** @param array<string, string|object> $definitions by the name asked for: a class or an interface */
    public function __construct(private readonly array $definitions = [])
    {
    }

    /**
     * The entry for a name, built the first time it is asked for.
     *
     * @template T of object
     * @param class-string<T>|string $id
     * @return ($id is class-string<T> ? T : mixed)
     * @throws NotFound nothing for the name: no definition, and no class it can build
     * @throws CannotBuild the entry, or one it needs, could not be built
     */
    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->built)) {
            return $this->built[$id];
        }
        if (in_array($id, $this->building, true)) {
            throw new CannotBuild(sprintf('Cannot build %s: it needs itself', self::chain([...$this->building, $id])));
        }
        $this->building[] = $id;
        try {
            $entry = array_key_exists($id, $this->definitions) ? $this->defined($this->definitions[$id]) : $this->construct($id);
            if ((class_exists($id) || interface_exists($id)) && !$entry instanceof $id) {
                throw new CannotBuild(sprintf('Cannot build %s: its definition gives %s', self::chain($this->building), get_debug_type($entry)));
            }
        } catch (NotFound $e) {
            // something an entry needs, missing: the entry asked for is there, but can't be built
            throw count($this->building) > 1 ? new CannotBuild($e->getMessage(), previous: $e) : $e;
        } finally {
            array_pop($this->building);
        }

        return $this->built[$id] = $entry;
    }

    /** Whether there is an entry for the name: a definition, or a class it can build. */
    public function has(string $id): bool
    {
        return $this->buildable($id, []);
    }

    private function defined(string|object $definition): mixed
    {
        if (is_string($definition)) {
            return $this->get($definition);
        }
        if (!$definition instanceof \Closure) {
            return $definition;
        }
        try {
            return $definition($this);
        } catch (NotFound|CannotBuild $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new CannotBuild(sprintf('Cannot build %s: its definition failed: %s', self::chain($this->building), $e->getMessage()), previous: $e);
        }
    }

    private function construct(string $id): object
    {
        if (!class_exists($id)) {
            throw new NotFound(sprintf('Nothing for %s: %s', self::chain($this->building), interface_exists($id)
                ? 'an interface is built from a definition (config/services.php)'
                : 'no class has that name, and there is no definition of it'));
        }
        $class = new \ReflectionClass($id);
        if (!$class->isInstantiable()) {
            throw new NotFound(sprintf('Nothing for %s: a class with no public constructor (or an abstract one) is built from a definition (config/services.php)', self::chain($this->building)));
        }
        $arguments = [];
        foreach ($class->getConstructor()?->getParameters() ?? [] as $parameter) {
            $dependency = self::dependency($parameter);
            if ($parameter->isVariadic()) {
                continue;
            } elseif ($dependency !== null && $this->has($dependency)) {
                $arguments[$parameter->getName()] = $this->get($dependency);
            } elseif ($parameter->isDefaultValueAvailable()) {
                continue;
            } elseif ($parameter->allowsNull()) {
                $arguments[$parameter->getName()] = null;
            } elseif ($dependency !== null) {
                // it fails, naming what is missing further down
                $arguments[$parameter->getName()] = $this->get($dependency);
            } else {
                throw new CannotBuild(sprintf('Cannot build %s: its parameter $%s (%s) has no default value: give the class a definition (config/services.php)', self::chain($this->building), $parameter->getName(), $parameter->getType() ?? 'with no type'));
            }
        }
        try {
            return $class->newInstanceArgs($arguments);
        } catch (\Throwable $e) {
            throw new CannotBuild(sprintf('Cannot build %s: its constructor failed: %s', self::chain($this->building), $e->getMessage()), previous: $e);
        }
    }

    /**
     * Whether the name has a definition, an entry built, or is a class whose constructor takes
     * what the container has. A class already on the way is taken as one: `get()` tells the
     * cycle.
     *
     * @param array<string, true> $seen the classes on the way here
     */
    private function buildable(string $id, array $seen): bool
    {
        if (array_key_exists($id, $this->built) || array_key_exists($id, $this->definitions) || isset($seen[$id])) {
            return true;
        }
        if (!class_exists($id) || !new \ReflectionClass($id)->isInstantiable()) {
            return false;
        }
        foreach (new \ReflectionClass($id)->getConstructor()?->getParameters() ?? [] as $parameter) {
            $dependency = self::dependency($parameter);
            $given = $dependency !== null && $this->buildable($dependency, [...$seen, $id => true]);
            if (!$given && !$parameter->isVariadic() && !$parameter->isDefaultValueAvailable() && !$parameter->allowsNull()) {
                return false;
            }
        }

        return true;
    }

    /** The class or interface a parameter's type names, if it names one only (`Users`, `?Users`). */
    private static function dependency(\ReflectionParameter $parameter): ?string
    {
        $type = $parameter->getType();
        if (!$type instanceof \ReflectionNamedType || $type->isBuiltin()) {
            return null;
        }

        return $type->getName() === 'self' ? $parameter->getDeclaringClass()?->getName() : $type->getName();
    }

    /** @param list<string> $names */
    private static function chain(array $names): string
    {
        return implode(' → ', $names);
    }
}
