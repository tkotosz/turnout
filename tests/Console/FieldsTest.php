<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use Turnout\Console\Tools\Fields;

/** A document's fields read as their types: missing, or of another type, they read as empty. */
final class FieldsTest extends TestCase
{
    public function testEachFieldReadAsItsType(): void
    {
        $data = [
            'name' => 'Visit',
            'line' => 22,
            'ms' => 0.5,
            'count' => 3,
            'errors' => ['InvalidName', 7, 'TooLong'],
            'pipeline' => ['name' => 'Visit'],
            'stages' => [['id' => '0'], 'not a stage', ['id' => '1']],
        ];

        self::assertSame('Visit', Fields::string($data, 'name'));
        self::assertSame(22, Fields::line($data, 'line'));
        self::assertSame(0.5, Fields::number($data, 'ms'));
        self::assertSame(3.0, Fields::number($data, 'count'));
        self::assertSame(['InvalidName', 'TooLong'], Fields::strings($data, 'errors'));
        self::assertSame(['name' => 'Visit'], Fields::map($data, 'pipeline'));
        self::assertTrue(Fields::flag(['failed' => true], 'failed'));
        self::assertFalse(Fields::flag(['failed' => false], 'failed', true));
        self::assertSame([['id' => '0'], ['id' => '1']], Fields::maps($data, 'stages'));
    }

    public function testAFieldMissingOrOfAnotherTypeReadsAsEmpty(): void
    {
        $data = ['name' => 22, 'line' => '22', 'ms' => '0.5', 'errors' => 'InvalidName', 'pipeline' => 'Visit'];

        foreach (['name', 'missing'] as $key) {
            self::assertSame('', Fields::string($data, $key));
        }
        foreach (['line', 'missing'] as $key) {
            self::assertNull(Fields::line($data, $key));
        }
        self::assertSame(0.0, Fields::number($data, 'ms'));
        self::assertSame([], Fields::strings($data, 'errors'));
        self::assertNull(Fields::map($data, 'pipeline'));
        self::assertSame([], Fields::maps($data, 'pipeline'));
        self::assertSame([], Fields::maps($data, 'missing'));
        self::assertFalse(Fields::flag(['failed' => 'yes'], 'failed'));
        self::assertFalse(Fields::flag([], 'failed'));
        self::assertTrue(Fields::flag([], 'breaks', true));
    }
}
