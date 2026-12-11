<?php

declare(strict_types=1);

namespace Turnout\Http\Input;

use Psr\Http\Message\ServerRequestInterface;

/**
 * What `MapRequest` and `MapList` share: a request's body read into fields.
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
        $type = strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0]));
        $parsed = $request->getParsedBody();
        $parsed = is_object($parsed) ? get_object_vars($parsed) : $parsed;
        // a form PHP parsed (into $_POST), or fields a middleware parsed; a request built from
        // PHP's globals carries the empty $_POST for any other body (JSON): that one is read here
        $form = $type === 'application/x-www-form-urlencoded' || $type === 'multipart/form-data';
        if (is_array($parsed) && ($form || $parsed !== [])) {
            return [$parsed, true];
        }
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
            return new UnreadableBody(
                $type === ''
                    ? 'a body with no Content-Type: send JSON (application/json) or a form'
                    : "a body of type $type: send JSON (application/json) or a form",
            );
        }
        try {
            $data = json_decode($text, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return new UnreadableBody('the body is not JSON: ' . $e->getMessage());
        }
        if ($list) {
            return is_array($data) && array_is_list($data)
                ? [$data, false]
                : new UnreadableBody('the body is JSON, but not a list');
        }

        return is_array($data) && ($data === [] || !array_is_list($data))
            ? [$data, false]
            : new UnreadableBody('the body is JSON, but not an object');
    }
}
