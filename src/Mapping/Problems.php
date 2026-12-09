<?php

declare(strict_types=1);

namespace Turnout\Mapping;

use CuyZ\Valinor\Mapper\MappingError;
use CuyZ\Valinor\Mapper\Tree\Message\NodeMessage;

/**
 * What a mapping (Valinor's) found wrong, as text by field: a request read into an object
 * (`MapRequest`, `MapList`), a command line read into a command's input object.
 */
final readonly class Problems
{
    /**
     * A mapping's problems, by the path of each field (`*`: the whole input), each path after the
     * prefix given (a list's row: `2`; a key of digits only is an int, as PHP keeps it).
     *
     * @return array<array-key, string>
     */
    public static function of(MappingError $error, string $prefix = ''): array
    {
        $errors = [];
        foreach ($error->messages()->errors() as $message) {
            $path = $message->path();
            $path = $path === '' || $path === '*root*' ? '' : $path;
            $key = $prefix === '' ? ($path === '' ? '*' : $path) : ($path === '' ? $prefix : "$prefix.$path");
            $errors[$key] ??= self::text($message);
        }

        return $errors;
    }

    /**
     * A problem's text, without the value given: it may be a secret (a password), and an answer is
     * logged and shown in places a secret should not be. `Value *missing*` stays.
     */
    private static function text(NodeMessage $message): string
    {
        if ($message->sourceValue() === '*missing*') {
            return $message->toString();
        }
        $text = $message->withParameter('source_value', "\0")->toString();

        return str_replace(["Value \0", "\0"], ['The value given', 'the value given'], $text);
    }
}
