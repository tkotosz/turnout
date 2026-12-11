<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Presentation\Http\Orders\AddRowsEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

final class AddRowsEndpointTest extends TestCase
{
    public function testAProblemIsByItsRow(): void
    {
        $answer = TestContainer::create()->get(Pipelines::class)->run(
            AddRowsEndpoint::class,
            Requests::json('/orders/7/rows', [
                ['product' => 'tea', 'quantity' => 2],
                ['product' => 'milk', 'quantity' => 0],
            ]),
        );

        self::assertSame(422, Responses::status($answer));
        self::assertSame(
            ['1.quantity' => 'The value given is not a valid positive integer.'],
            Responses::problem($answer)['errors'],
        );
    }

    public function testEachRowIsRead(): void
    {
        $answer = TestContainer::create()->get(Pipelines::class)->run(
            AddRowsEndpoint::class,
            Requests::json('/orders/7/rows', [['product' => 'tea', 'quantity' => 2], ['product' => 'milk']]),
        );

        self::assertSame(['rows' => 2], Responses::json($answer));
    }
}
