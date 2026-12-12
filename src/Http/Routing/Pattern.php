<?php

declare(strict_types=1);

namespace Turnout\Http\Routing;

use InvalidArgumentException;
use Tkotosz\NoThrow\NoThrow;

/**
 * A route's path pattern, read: segments that are literal (`users`) or a parameter, a whole
 * segment, with its type: `{name}` a string, `{id:int}` an integer (`{name:string}` also says
 * string). `/users/{name}/orders/{id:int}`. A pattern starts with `/`; `/` alone is the root.
 */
final readonly class Pattern
{
    /** a parameter's name: a PHP identifier, as it is a key of the parameters */
    private const string NAME = '/^[a-zA-Z_][a-zA-Z0-9_]*$/D';

    private const array TYPES = ['string', 'int'];

    /**
     * @param list<string|array{string, 'string'|'int'}> $segments a literal, or a parameter: its name and type
     */
    private function __construct(public string $pattern, private array $segments)
    {
    }

    /** @throws InvalidArgumentException a pattern that is not one, saying why */
    public static function of(string $pattern): self
    {
        if (!str_starts_with($pattern, '/')) {
            throw new InvalidArgumentException("A route's pattern starts with /: \"$pattern\"");
        }
        $segments = [];
        $names = [];
        foreach ($pattern === '/' ? [''] : explode('/', substr($pattern, 1)) as $segment) {
            if (!str_contains($segment, '{') && !str_contains($segment, '}')) {
                $segments[] = $segment;
                continue;
            }
            if (preg_match('/^\{([^:{}]*)(?::([^{}]*))?\}$/D', $segment, $parameter) !== 1) {
                throw new InvalidArgumentException(
                    "A parameter is a whole segment, {name} or {name:type}: \"$segment\" in \"$pattern\"",
                );
            }
            $name = $parameter[1];
            $type = $parameter[2] ?? 'string';
            if (preg_match(self::NAME, $name) !== 1) {
                throw new InvalidArgumentException(
                    "A parameter's name is letters, digits and _, not starting with a digit: \"$name\" in \"$pattern\"",
                );
            }
            if (isset($names[$name])) {
                throw new InvalidArgumentException("The parameter $name is named twice in \"$pattern\"");
            }
            if (!in_array($type, self::TYPES, true)) {
                throw new InvalidArgumentException(
                    "A parameter is a string or an int, not \"$type\": {{$name}:$type} in \"$pattern\"",
                );
            }
            $names[$name] = true;
            $segments[] = [$name, $type];
        }

        return new self($pattern, $segments);
    }

    /**
     * The parameters and their types, in the order of the pattern (for PHPStan, which reads them
     * into the type of the route's parameters).
     *
     * @return array<string, 'string'|'int'>
     */
    #[NoThrow]
    public function parameters(): array
    {
        $parameters = [];
        foreach ($this->segments as $segment) {
            if (is_array($segment)) {
                $parameters[$segment[0]] = $segment[1];
            }
        }

        return $parameters;
    }

    /**
     * The parameters of a path that matches, converted; null when it does not match: another
     * literal, another number of segments, a parameter empty or not of its type.
     *
     * @param string $path as in a URI: its segments percent-encoded
     * @return array<string, string|int>|null
     */
    public function match(string $path): ?array
    {
        $given = $path === '' || $path === '/'
            ? ['']
            : explode('/', substr($path, str_starts_with($path, '/') ? 1 : 0));
        if (count($given) !== count($this->segments)) {
            return null;
        }
        $parameters = [];
        foreach ($this->segments as $index => $segment) {
            $value = rawurldecode($given[$index]);
            if (is_string($segment)) {
                if ($value !== $segment) {
                    return null;
                }
                continue;
            }
            [$name, $type] = $segment;
            if ($value === '') {
                return null;
            }
            if ($type === 'int') {
                $int = preg_match('/^-?(0|[1-9][0-9]*)$/D', $value) === 1
                    ? filter_var($value, FILTER_VALIDATE_INT)
                    : false;
                if ($int === false) {
                    // not an integer, or one beyond PHP's
                    return null;
                }
                $parameters[$name] = $int;
            } else {
                $parameters[$name] = $value;
            }
        }

        return $parameters;
    }
}
