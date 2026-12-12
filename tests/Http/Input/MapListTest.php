<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Input;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Input\InvalidInput;
use Turnout\Http\Input\MapList;
use Turnout\Http\Input\UnreadableBody;
use Turnout\Http\Routing\Matched;

/** A body that is a JSON list is read into a list of objects, problems by row and field. */
final class MapListTest extends TestCase
{
    public function testEachRowIsMappedOntoTheConstructor(): void
    {
        $rows = MapList::of(Row::class)(new Matched(
            self::json('[{"name": "tea", "quantity": 2}, {"name": "milk"}]'),
            'POST /rows',
            [],
        ));

        self::assertEquals([new Row('tea', 2), new Row('milk')], $rows);
        self::assertSame([], MapList::of(Row::class)(self::json('[]')));
    }

    public function testAFormsTextIsReadAsTheTypesAskButJsonIsTakenAsItIs(): void
    {
        $factory = new Psr17Factory();
        $form = $factory->createServerRequest('POST', '/rows')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody($factory->createStream('0%5Bname%5D=tea&0%5Bquantity%5D=2'));

        self::assertEquals([new Row('tea', 2)], MapList::of(Row::class)($form));
        $json = self::json('[{"name": "tea", "quantity": "2"}]');
        self::assertInstanceOf(InvalidInput::class, MapList::of(Row::class)($json));
    }

    public function testProblemsAreByRowAndField(): void
    {
        $invalid = MapList::of(Row::class)(self::json('[{"name": "tea"}, {"name": "", "quantity": -1}, "milk"]'));

        self::assertInstanceOf(InvalidInput::class, $invalid);
        self::assertSame(['1.name', '1.quantity', 2], array_keys($invalid->errors), 'a key of digits is an int in PHP');
    }

    public function testAnObjectIsNotAList(): void
    {
        $unreadable = MapList::of(Row::class)(self::json('{"name": "tea"}'));

        self::assertInstanceOf(UnreadableBody::class, $unreadable);
        self::assertSame('the body is JSON, but not a list', $unreadable->reason);
    }

    public function testItSaysWhatItGivesAndHasATitle(): void
    {
        $map = MapList::of(Row::class);

        self::assertSame(
            'list<' . Row::class . '>|' . InvalidInput::class . '|' . UnreadableBody::class,
            $map->outputType(),
        );
        self::assertSame('Read a list of Row', (string) $map);
    }

    private static function json(string $body): ServerRequestInterface
    {
        $factory = new Psr17Factory();

        return $factory->createServerRequest('POST', '/rows')
            ->withHeader('Content-Type', 'application/json')
            ->withBody($factory->createStream($body));
    }
}
