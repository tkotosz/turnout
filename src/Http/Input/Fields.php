<?php

declare(strict_types=1);

namespace Turnout\Http\Input;

use CuyZ\Valinor\Mapper\MappingError;
use CuyZ\Valinor\Mapper\Tree\Message\NodeMessage;
use Psr\Http\Message\ServerRequestInterface;

/**
 * What `MapRequest` and `MapList` share: a request's body read into fields, and a mapping's
 * problems into `InvalidInput`.
 */
final readonly class Fields
{
    /** how much of a body is read, in bytes */
    public const int MOST = 1_048_576;

    /**
     * The body's fields, and whether they came from a form: a JSON object (`Content-Type: …json`),
     * or a JSON list where one is read; a form (parsed by the server, or read here); or none.
     *
     * @return array{array<mixed>, bool}|UnreadableBody
     */
    public static function of(ServerRequestInterface $request, bool $list = false): array|UnreadableBody
    {
        $parsed = $request->getParsedBody();
        if (is_array($parsed)) {
            return [$parsed, true];
        }
        if (is_object($parsed)) {
            return [get_object_vars($parsed), true];
        }
        $type = strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0]));
        $stream = $request->getBody();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $text = '';
        while (!$stream->eof() && strlen($text) <= self::MOST) {
            $chunk = $stream->read(self::MOST + 1 - strlen($text));
            if ($chunk === '') {
                break;
            }
            $text .= $chunk;
        }
        if (strlen($text) > self::MOST) {
            return new UnreadableBody('the body is longer than ' . self::MOST . ' bytes');
        }
        if (trim($text) === '') {
            return [[], false];
        }
        if ($type === 'application/x-www-form-urlencoded') {
            parse_str($text, $fields);

            return [$fields, true];
        }
        if ($type !== 'application/json' && !str_ends_with($type, '+json')) {
            return new UnreadableBody($type === '' ? 'a body with no Content-Type: send JSON (application/json) or a form' : "a body of type $type: send JSON (application/json) or a form");
        }
        try {
            $data = json_decode($text, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return new UnreadableBody('the body is not JSON: ' . $e->getMessage());
        }
        if ($list) {
            return is_array($data) && array_is_list($data) ? [$data, false] : new UnreadableBody('the body is JSON, but not a list');
        }

        return is_array($data) && ($data === [] || !array_is_list($data)) ? [$data, false] : new UnreadableBody('the body is JSON, but not an object');
    }

    /**
     * A mapping's problems, by the path of each field (`*`: the whole input), each path after the
     * prefix given (a list's row: `2`; a key of digits only is an int, as PHP keeps it).
     *
     * @return array<array-key, string>
     */
    public static function problems(MappingError $error, string $prefix = ''): array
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
     * A problem's text, without the value sent: it may be a secret (a password), and an answer is
     * logged and shown in places a secret should not be. `Value *missing*` stays.
     */
    private static function text(NodeMessage $message): string
    {
        if ($message->sourceValue() === '*missing*') {
            return $message->toString();
        }
        $text = $message->withParameter('source_value', "\0")->toString();

        return str_replace(["Value \0", "\0"], ['The value sent', 'the value sent'], $text);
    }
}
