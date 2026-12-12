<?php

declare(strict_types=1);

namespace Turnout\Http\Routing;

use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\Description\TypedOutput;
use Turnout\Pipeline\NotAccepted;

/**
 * A route: the first step of a pipeline answering one method and path. It takes the request when
 * its method and path match, and gives it on with the parameters read from the path, typed
 * (`Matched`); otherwise it gives `NotAccepted`, so `Pipeline::choose()` tries the next pipeline
 * (none: `NoneAccepted`, the application's 404). A path that matches with another method says so
 * (`OtherMethod`): when no route takes the request, the answer is 405 with `Allow`.
 *
 *     Pipeline::for(ServerRequestInterface::class, 'Show an order')
 *         ->pipe(Route::get('/users/{name}/orders/{id:int}'))
 *         ->pipe(new ShowOrder($orders))   // takes Matched<array{name: string, id: int}>
 *
 * The parameters' types come from the pattern: PHPStan reads a constant pattern with Turnout's
 * extension (tkotosz/turnout-phpstan). A pattern that is not one is refused when the route is
 * made, never when a request comes. A `GET` route takes `HEAD` too.
 *
 * @template-covariant TParams of array<string, string|int>
 */
final readonly class Route implements TypedOutput
{
    private function __construct(private string $method, private Pattern $pattern)
    {
    }

    /**
     * @return self<array<string, string|int>> PHPStan: the parameters the pattern names, typed
     * @throws InvalidArgumentException a pattern that is not one
     */
    public static function get(string $pattern): self
    {
        return self::of('GET', $pattern);
    }

    /**
     * @return self<array<string, string|int>> PHPStan: the parameters the pattern names, typed
     * @throws InvalidArgumentException a pattern that is not one
     */
    public static function post(string $pattern): self
    {
        return self::of('POST', $pattern);
    }

    /**
     * @return self<array<string, string|int>> PHPStan: the parameters the pattern names, typed
     * @throws InvalidArgumentException a pattern that is not one
     */
    public static function put(string $pattern): self
    {
        return self::of('PUT', $pattern);
    }

    /**
     * @return self<array<string, string|int>> PHPStan: the parameters the pattern names, typed
     * @throws InvalidArgumentException a pattern that is not one
     */
    public static function patch(string $pattern): self
    {
        return self::of('PATCH', $pattern);
    }

    /**
     * @return self<array<string, string|int>> PHPStan: the parameters the pattern names, typed
     * @throws InvalidArgumentException a pattern that is not one
     */
    public static function delete(string $pattern): self
    {
        return self::of('DELETE', $pattern);
    }

    /**
     * A route of any method (`OPTIONS`, or one of an application's own).
     *
     * @return self<array<string, string|int>> PHPStan: the parameters the pattern names, typed
     * @throws InvalidArgumentException a method or a pattern that is not one
     */
    public static function of(string $method, string $pattern): self
    {
        if (preg_match('/^[A-Za-z0-9!#$%&\'*+.^_`|~-]+$/D', $method) !== 1) {
            throw new InvalidArgumentException("A method is a token (GET, POST, …): \"$method\"");
        }

        return new self(strtoupper($method), Pattern::of($pattern));
    }

    /**
     * Not marked NoThrow: it reads the request through PSR-7, whose methods do not say they throw
     * nothing. An exception here becomes a BrokenPipe, as in any step.
     *
     * @return Matched<TParams>|NotAccepted
     */
    public function __invoke(ServerRequestInterface $request): Matched|NotAccepted
    {
        $params = $this->pattern->match($request->getUri()->getPath());
        if ($params === null) {
            return new NotAccepted("not $this");
        }
        $method = strtoupper($request->getMethod());
        if ($method !== $this->method && !($method === 'HEAD' && $this->method === 'GET')) {
            // the path is this route's: another method may be allowed (405)
            return new NotAccepted("not $this", new OtherMethod($this->method));
        }

        /** @var TParams $params the pattern's parameters, typed as it says */
        return new Matched($request, (string) $this, $params);
    }

    /**
     * What it gives, its parameters typed from its pattern, for its description (the viewer):
     * `Matched<array{name: non-empty-string, id: int}>|NotAccepted`, as PHPStan types it.
     */
    #[NoThrow]
    public function outputType(): string
    {
        $shape = [];
        foreach ($this->pattern->parameters() as $name => $type) {
            $shape[] = "$name: " . ($type === 'int' ? 'int' : 'non-empty-string');
        }

        return Matched::class . '<array{' . implode(', ', $shape) . '}>|' . NotAccepted::class;
    }

    /** `GET /users/{name}` */
    #[NoThrow]
    public function __toString(): string
    {
        return "$this->method {$this->pattern->pattern}";
    }
}
