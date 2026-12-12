<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Input;

use PHPUnit\Framework\TestCase;
use Turnout\Http\Input\BadRequest;
use Turnout\Http\Input\InvalidInput;
use Turnout\Http\Input\UnprocessableInput;
use Turnout\Http\Input\UnreadableBody;
use Turnout\Http\Respond;

/** A body that cannot be read is answered with 400; one that is not what it should be, with 422 and its problems. */
final class AnswersTest extends TestCase
{
    public function testAnUnreadableBodyIsABadRequest(): void
    {
        $response = new BadRequest(new Respond())(new UnreadableBody('the body is not JSON: Syntax error'));

        self::assertSame(
            [400, 'application/problem+json'],
            [$response->getStatusCode(), $response->getHeaderLine('Content-Type')],
        );
        self::assertSame(
            ['title' => 'Bad Request', 'status' => 400, 'detail' => 'the body is not JSON: Syntax error'],
            json_decode((string) $response->getBody(), true),
        );
        self::assertSame('Bad request', (string) new BadRequest(new Respond()));
    }

    public function testInvalidInputIsUnprocessableWithItsProblemsByField(): void
    {
        $invalid = new InvalidInput(['email' => 'Value *missing* is not a valid string.']);
        $response = new UnprocessableInput(new Respond())($invalid);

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
        self::assertSame('Unprocessable input', (string) new UnprocessableInput(new Respond()));
    }
}
