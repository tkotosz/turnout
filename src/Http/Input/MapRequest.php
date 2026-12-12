<?php

declare(strict_types=1);

namespace Turnout\Http\Input;

use CuyZ\Valinor\Mapper\Http\FromBody;
use CuyZ\Valinor\Mapper\Http\HttpRequest;
use CuyZ\Valinor\Mapper\MappingError;
use CuyZ\Valinor\MapperBuilder;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use ReflectionClass;
use ReflectionNamedType;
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
 * Files uploaded (a multipart form) go with the body's fields: a parameter typed
 * `UploadedFileInterface` (or a list of them) takes the file sent under its name; one whose upload
 * failed is a problem of its field (422).
 *
 * @template T of object
 */
final readonly class MapRequest implements TypedOutput
{
    /**
     * @param class-string<T> $class
     * @param BodyShape $shape what a JSON body may be: a list too, when the class takes the whole body
     */
    private function __construct(private string $class, private BodyShape $shape)
    {
    }

    /**
     * @template TClass of object
     * @param class-string<TClass> $class
     * @return self<TClass>
     */
    public static function to(string $class): self
    {
        return new self($class, self::shapeFor($class));
    }

    /**
     * A JSON list is read only for a class taking the whole body on one array parameter
     * (`#[FromBody(asRoot: true)]`): any other class reads fields by name, from an object.
     *
     * @param class-string $class
     */
    private static function shapeFor(string $class): BodyShape
    {
        foreach (new ReflectionClass($class)->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            foreach ($parameter->getAttributes(FromBody::class) as $attribute) {
                if (
                    $attribute->newInstance()->asRoot
                    && $type instanceof ReflectionNamedType
                    && $type->getName() === 'array'
                ) {
                    return BodyShape::ObjectOrList;
                }
            }
        }

        return BodyShape::Object;
    }

    /**
     * @param Matched<array<string, string|int>>
     *     |Authenticated<mixed, array<string, string|int>>
     *     |ServerRequestInterface $request
     * @return T|InvalidInput|UnreadableBody
     */
    public function __invoke(Matched|Authenticated|ServerRequestInterface $request): object
    {
        [$params, $request] = $request instanceof ServerRequestInterface
            ? [[], $request]
            : [$request->params, $request->request];
        $body = Fields::of($request, $this->shape);
        if ($body instanceof UnreadableBody) {
            return $body;
        }
        $builder = new MapperBuilder()->allowSuperfluousKeys();
        if ($body[1]) {
            // a form: every field is text, read as the type asks
            $builder = $builder->allowScalarValueCasting();
        }
        // the files uploaded go with the body's fields, each under its name; one whose upload
        // failed is a problem of its field
        [$files, $failed] = self::uploads($request->getUploadedFiles());
        $fields = $files === [] ? $body[0] : array_replace_recursive($body[0], $files);
        try {
            $mapped = $builder->mapper()->map(
                $this->class,
                new HttpRequest($params, $request->getQueryParams(), $fields, $request),
            );

            return $failed === [] ? $mapped : new InvalidInput($failed);
        } catch (MappingError $error) {
            $errors = [...Problems::of($error), ...$failed];

            return $errors === [] ? new UnreadableBody('the request could not be read') : new InvalidInput($errors);
        }
    }

    /**
     * The files a request uploaded, as its fields have them (a list under a name, nested names),
     * and the problems of those whose upload failed, by the path of their field. A field with no
     * file chosen (`UPLOAD_ERR_NO_FILE`) is left out: not sent.
     *
     * @param array<mixed> $uploaded
     * @return array{array<mixed>, array<string, string>}
     */
    private static function uploads(array $uploaded, string $path = ''): array
    {
        $files = [];
        $failed = [];
        foreach ($uploaded as $name => $file) {
            $at = $path === '' ? (string) $name : "$path.$name";
            if (is_array($file)) {
                [$inside, $problems] = self::uploads($file, $at);
                if ($inside !== []) {
                    $files[$name] = $inside;
                }
                $failed = [...$failed, ...$problems];
            } elseif ($file instanceof UploadedFileInterface) {
                match ($file->getError()) {
                    UPLOAD_ERR_OK => $files[$name] = $file,
                    UPLOAD_ERR_NO_FILE => null,
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => $failed[$at] = 'the file is too large',
                    UPLOAD_ERR_PARTIAL => $failed[$at] = 'the file came only in part: send it again',
                    default => $failed[$at] = 'the file could not be received',
                };
            }
        }

        return [$files, $failed];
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
