<?php

declare(strict_types=1);

namespace Turnout\Http\Input;

use CuyZ\Valinor\Mapper\MappingError;
use CuyZ\Valinor\MapperBuilder;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Auth\Authenticated;
use Turnout\Http\Routing\Matched;
use Turnout\Mapping\Problems;
use Turnout\Pipeline\Description\TypedOutput;

/**
 * A step reading a body that is a JSON list into a list of objects of the application's, each
 * mapped onto the class's constructor as `MapRequest` maps one (route and query left out):
 *
 *     ->pipe(Route::post('/orders/{id:int}/rows'))
 *     ->pipe(MapList::of(Row::class))     // list<Row>, or InvalidInput (422), or UnreadableBody (400)
 *
 * Problems are by the path of each field, the row first: `2.name`.
 *
 * @template T of object
 */
final readonly class MapList implements TypedOutput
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
    public static function of(string $class): self
    {
        return new self($class);
    }

    /**
     * @param Matched<array<string, string|int>>
     *     |Authenticated<mixed, array<string, string|int>>
     *     |ServerRequestInterface $request
     * @return list<T>|InvalidInput|UnreadableBody
     */
    public function __invoke(Matched|Authenticated|ServerRequestInterface $request): array|InvalidInput|UnreadableBody
    {
        $request = $request instanceof ServerRequestInterface ? $request : $request->request;
        $body = Fields::of($request, BodyShape::List);
        if ($body instanceof UnreadableBody) {
            return $body;
        }
        $builder = new MapperBuilder()->allowSuperfluousKeys();
        if ($body[1]) {
            $builder = $builder->allowScalarValueCasting();
        }
        $mapper = $builder->mapper();
        $rows = [];
        $errors = [];
        foreach ($body[0] as $i => $row) {
            try {
                $rows[] = $mapper->map($this->class, $row);
            } catch (MappingError $error) {
                $errors += Problems::of($error, (string) $i);
            }
        }

        return $errors === [] ? $rows : new InvalidInput($errors);
    }

    /** What it gives, for its description: the list, or why not. */
    public function outputType(): string
    {
        return 'list<' . $this->class . '>|' . InvalidInput::class . '|' . UnreadableBody::class;
    }

    /** Its title, for people reading the flow: `Read a list of Row`. */
    public function __toString(): string
    {
        $short = strrchr($this->class, '\\');

        return 'Read a list of ' . ($short === false ? $this->class : substr($short, 1));
    }
}
