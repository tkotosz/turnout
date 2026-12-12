<?php

declare(strict_types=1);

namespace Turnout\Testing;

use JsonException;
use LogicException;
use Psr\Http\Message\ResponseInterface;

/**
 * Reading what an application, an endpoint or a step answered, for tests: checked to be a
 * response (anything else, an error left unanswered say, is a `LogicException` naming it), then
 * its status, its JSON, its problem, a cookie it set.
 *
 *     self::assertSame(409, Responses::status($endpoint($request)));
 *     self::assertSame('Email taken', Responses::problem($response)['title']);
 */
final class Responses
{
    private function __construct()
    {
    }

    /** The answer, as a response. @throws \LogicException when it is not one */
    public static function of(mixed $answer): ResponseInterface
    {
        if (!$answer instanceof ResponseInterface) {
            throw new LogicException(sprintf(
                'Not a response: %s%s',
                get_debug_type($answer),
                is_object($answer) ? ' (an error left unanswered?)' : '',
            ));
        }

        return $answer;
    }

    /** @throws LogicException when it is not a response */
    public static function status(mixed $answer): int
    {
        return self::of($answer)->getStatusCode();
    }

    /**
     * The body read as JSON.
     *
     * @throws LogicException when it is not a response
     * @throws JsonException when the body is not JSON
     */
    public static function json(mixed $answer): mixed
    {
        return json_decode((string) self::of($answer)->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * The problem it answers with (RFC 9457): its members, `title` and `status` among them.
     *
     * @return array<string, mixed>
     * @throws LogicException when it is not a response, or not a problem
     * @throws JsonException when the body is not JSON
     */
    public static function problem(mixed $answer): array
    {
        $response = self::of($answer);
        if (!str_starts_with($response->getHeaderLine('Content-Type'), 'application/problem+json')) {
            throw new LogicException(
                "Not a problem: {$response->getStatusCode()} {$response->getHeaderLine('Content-Type')}",
            );
        }
        $problem = self::json($response);
        if (!is_array($problem)) {
            throw new LogicException('Not a problem: its body is no JSON object');
        }
        /** @var array<string, mixed> $problem an object's members, by name */
        return $problem;
    }

    /**
     * The value of a cookie it sets (`Set-Cookie`), or null.
     *
     * @throws LogicException when it is not a response
     */
    public static function cookie(mixed $answer, string $name): ?string
    {
        foreach (self::of($answer)->getHeader('Set-Cookie') as $line) {
            [$pair] = explode(';', $line, 2);
            if (str_starts_with($pair, "$name=")) {
                return rawurldecode(substr($pair, strlen($name) + 1));
            }
        }

        return null;
    }
}
