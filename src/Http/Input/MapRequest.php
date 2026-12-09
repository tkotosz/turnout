<?php

declare(strict_types=1);

namespace Turnout\Http\Input;

use CuyZ\Valinor\Mapper\Http\HttpRequest;
use CuyZ\Valinor\Mapper\MappingError;
use CuyZ\Valinor\MapperBuilder;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Auth\Authenticated;
use Turnout\Http\Routing\Matched;
use Turnout\Mapping\Problems;
use Turnout\Pipeline\Description\TypedOutput;

/**
 * A step reading a request into an object of the application's (after a route, or an
 * authenticating step: `Authenticated`, whose user it leaves out): the route's parameters, the
 * query's and the body's fields (JSON, or a form) given to its constructor by name, each checked
 * against its type, PHPDoc included (`non-empty-string`, `int<1, 100>`, `list<Row>`), with
 * cuyz/valinor. A parameter may say where it comes from (`#[FromRoute]`, `#[FromQuery]`,
 * `#[FromBody]`, Valinor's attributes); otherwise its name is looked for in each, and a name
 * found in two is a problem.
 *
 *     ->pipe(Route::post('/users'))
 *     ->pipe(MapRequest::to(SignUp::class))     // SignUp, or InvalidInput (422), or UnreadableBody (400)
 *
 * It checks shape and types only: what the application decides (a name taken, a date in the
 * past) is its own steps' work. Fields the class does not take are left out. A form's fields
 * are text: they are read as the type asks (`"3"` an int); JSON's are taken as they are, and so
 * are route and query values read as their types ask. A body that is a JSON list: `MapList`.
 *
 * @template T of object
 */
final readonly class MapRequest implements TypedOutput
{
    /** @param class-string<T> $class */
    private function __construct(private string $class)
    {
    }

    /**
     * @template TClass of object
     * @param class-string<TClass> $class
     * @return self<TClass>
     */
    public static function to(string $class): self
    {
        return new self($class);
    }

    /**
     * @param Matched<array<string, string|int>>|Authenticated<mixed, array<string, string|int>>|ServerRequestInterface $request
     * @return T|InvalidInput|UnreadableBody
     */
    public function __invoke(Matched|Authenticated|ServerRequestInterface $request): object
    {
        [$params, $request] = $request instanceof ServerRequestInterface ? [[], $request] : [$request->params, $request->request];
        $body = Fields::of($request);
        if ($body instanceof UnreadableBody) {
            return $body;
        }
        $builder = new MapperBuilder()->allowSuperfluousKeys();
        if ($body[1]) {
            // a form: every field is text, read as the type asks
            $builder = $builder->allowScalarValueCasting();
        }
        try {
            return $builder->mapper()->map($this->class, new HttpRequest($params, $request->getQueryParams(), $body[0], $request));
        } catch (MappingError $error) {
            $errors = Problems::of($error);

            return $errors === [] ? new UnreadableBody('the request could not be read') : new InvalidInput($errors);
        }
    }

    /** What it gives, for its description: the class, or why not. */
    public function outputType(): string
    {
        return $this->class . '|' . InvalidInput::class . '|' . UnreadableBody::class;
    }

    /** Its title, for people reading the flow: `Read SignUp`. */
    public function __toString(): string
    {
        $short = strrchr($this->class, '\\');

        return 'Read ' . ($short === false ? $this->class : substr($short, 1));
    }
}
