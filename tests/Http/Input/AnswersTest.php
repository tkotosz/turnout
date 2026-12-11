<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Input;

use PHPUnit\Framework\TestCase;
use Turnout\Http\Input\BadRequest;
use Turnout\Http\Input\InvalidInput;
use Turnout\Http\Input\UnprocessableInput;
use Turnout\Http\Input\UnreadableBody;

/** A body that cannot be read is answered with 400; one that is not what it should be, with 422 and its problems. */
final class AnswersTest extends TestCase
{
    public function testAnUnreadableBodyIsABadRequest(): void
    {
        $response = new BadRequest()(new UnreadableBody('the body is not JSON: Syntax error'));

        self::assertSame(
            [400, 'application/problem+json'],
            [$response->getStatusCode(), $response->getHeaderLine('Content-Type')],
        );
        self::assertSame(
            ['title' => 'Bad Request', 'status' => 400, 'detail' => 'the body is not JSON: Syntax error'],
            json_decode((string) $response->getBody(), true),
        );
        self::assertSame('Bad request', (string) new BadRequest());
    }

    public function testInvalidInputIsUnprocessableWithItsProblemsByField(): void
    {
        $response = new UnprocessableInput()(new InvalidInput(['email' => 'Value *missing* is not a valid string.']));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(
            [
                'title' => 'Unprocessable Content',
                'status' => 422,
                'detail' => 'The request is not what it should be: see errors, by field.',
                'errors' => ['email' => 'Value *missing* is not a valid string.'],
            ],
            json_decode((string) $response->getBody(), true),
        );
        self::assertSame('Unprocessable input', (string) new UnprocessableInput());
    }
}
