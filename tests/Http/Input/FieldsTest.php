<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Input;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Input\Fields;
use Turnout\Http\Input\UnreadableBody;

/** A request's body read into fields: JSON or a form, up to a size, from its start. */
final class FieldsTest extends TestCase
{
    public function testTheTypeIsReadInAnyCaseWithItsParameters(): void
    {
        self::assertSame(
            [['name' => 'ada'], false],
            Fields::of(self::request(' Application/JSON ; charset=utf-8', '{"name":"ada"}')),
        );
    }

    public function testABodyReadAlreadyIsReadFromItsStart(): void
    {
        $request = self::request('application/json', '{"name":"ada"}');
        $request->getBody()->getContents();

        self::assertSame([['name' => 'ada'], false], Fields::of($request));
    }

    public function testAnEmptyBodyIsNoFieldsEvenWithSpacesOnly(): void
    {
        self::assertSame([[], false], Fields::of(self::request('application/json', '')));
        self::assertSame([[], false], Fields::of(self::request('application/json', "  \n")));
    }

    public function testABodyUpToTheMostIsRead(): void
    {
        $form = 'a=' . str_repeat('x', Fields::MOST - 2);

        $fields = Fields::of(self::request('application/x-www-form-urlencoded', $form));

        self::assertIsArray($fields);
        $read = $fields[0]['a'] ?? null;
        self::assertIsString($read);
        self::assertSame(Fields::MOST - 2, strlen($read));
        self::assertEquals(
            new UnreadableBody('the body is longer than ' . Fields::MOST . ' bytes'),
            Fields::of(self::request('application/x-www-form-urlencoded', "{$form}x")),
        );
    }

    public function testJsonIsReadDeepEnough(): void
    {
        $nested = static fn (int $arrays): string
            => '{"a":' . str_repeat('[', $arrays) . '1' . str_repeat(']', $arrays) . '}';

        self::assertIsArray(Fields::of(self::request('application/json', $nested(62))), '64 levels deep');
        self::assertInstanceOf(UnreadableBody::class, Fields::of(self::request('application/json', $nested(63))));
    }

    private static function request(string $type, string $body): ServerRequestInterface
    {
        $http = new Psr17Factory();

        return $http->createServerRequest('POST', '/')
            ->withHeader('Content-Type', $type)
            ->withBody($http->createStream($body));
    }
}
