<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Routing;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Turnout\Http\Routing\Pattern;

/** A route's pattern: what it matches, the parameters it reads with their types, what it refuses. */
final class PatternTest extends TestCase
{
    /** @return iterable<string, array{string, string, array<string, string|int>|null}> */
    public static function paths(): iterable
    {
        yield 'the root' => ['/', '/', []];
        yield 'the root, an empty path' => ['/', '', []];
        yield 'a literal' => ['/users', '/users', []];
        yield 'another literal' => ['/users', '/orders', null];
        yield 'a trailing slash is another path' => ['/users', '/users/', null];
        yield 'a segment more' => ['/users', '/users/ada', null];
        yield 'a string' => ['/users/{name}', '/users/ada', ['name' => 'ada']];
        yield 'a string, decoded' => ['/users/{name}', '/users/ada%20lovelace', ['name' => 'ada lovelace']];
        yield 'a string with an encoded slash: one segment' => ['/files/{name}', '/files/a%2Fb', ['name' => 'a/b']];
        yield 'an empty segment is no value' => ['/users/{name}', '/users/', null];
        yield 'a literal, decoded' => ["/caf\u{e9}", '/caf%C3%A9', []];
        yield 'an int' => ['/orders/{id:int}', '/orders/42', ['id' => 42]];
        yield 'a negative int' => ['/moves/{by:int}', '/moves/-3', ['by' => -3]];
        yield 'zero' => ['/orders/{id:int}', '/orders/0', ['id' => 0]];
        yield 'not an int' => ['/orders/{id:int}', '/orders/abc', null];
        yield 'an int with leading zeros' => ['/orders/{id:int}', '/orders/007', null];
        yield 'an int with a plus' => ['/orders/{id:int}', '/orders/+7', null];
        yield 'an int beyond PHP\'s' => ['/orders/{id:int}', '/orders/99999999999999999999', null];
        yield 'a decimal' => ['/orders/{id:int}', '/orders/4.2', null];
        yield 'both' => ['/users/{name}/orders/{id:int}', '/users/ada/orders/7', ['name' => 'ada', 'id' => 7]];
        yield 'string said' => ['/users/{name:string}', '/users/7', ['name' => '7']];
    }

    /** @param array<string, string|int>|null $parameters */
    #[DataProvider('paths')]
    public function testAPathMatchesWithItsParametersTyped(string $pattern, string $path, ?array $parameters): void
    {
        self::assertSame($parameters, Pattern::of($pattern)->match($path));
    }

    public function testItNamesItsParametersAndTheirTypes(): void
    {
        self::assertSame(
            ['name' => 'string', 'id' => 'int'],
            Pattern::of('/users/{name}/orders/{id:int}')->parameters(),
        );
        self::assertSame([], Pattern::of('/')->parameters());
    }

    /** @return iterable<string, array{string, string}> */
    public static function wrong(): iterable
    {
        yield 'not from the root' => ['users', 'starts with /'];
        yield 'part of a segment' => ['/files/{name}.json', 'a whole segment'];
        yield 'a brace alone' => ['/users/{name', 'a whole segment'];
        yield 'an unknown type' => ['/orders/{id:uuid}', 'a string or an int, not "uuid"'];
        yield 'a name twice' => ['/a/{x}/b/{x}', 'named twice'];
        yield 'a name starting with a digit' => ['/a/{1x}', 'letters, digits and _'];
        yield 'no name' => ['/a/{}', 'letters, digits and _'];
    }

    #[DataProvider('wrong')]
    public function testAPatternThatIsNotOneIsRefusedSayingWhy(string $pattern, string $why): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($why);

        Pattern::of($pattern);
    }
}
