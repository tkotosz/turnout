<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Presentation\Http\People\ListPeopleEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

final class ListPeopleEndpointTest extends TestCase
{
    public function testTheTypeTheClientAcceptsMostIsGiven(): void
    {
        $csv = Responses::of(self::accepting('text/csv'));
        self::assertSame('text/csv', $csv->getHeaderLine('Content-Type'));
        self::assertSame("name,born\nAda,1815\nGrace,1906", (string) $csv->getBody());

        $json = Responses::of(self::accepting('text/*;q=0.5, application/json'));
        self::assertSame('application/json', $json->getHeaderLine('Content-Type'));
        self::assertSame('Accept', $json->getHeaderLine('Vary'));
    }

    public function testATypeThereIsNotIs406ListingThoseThereAre(): void
    {
        $answer = self::accepting('image/png');

        self::assertSame(406, Responses::status($answer));
        self::assertSame(['application/json', 'text/csv'], Responses::problem($answer)['available']);
    }

    private static function accepting(string $accept): mixed
    {
        return TestContainer::create()->get(Pipelines::class)
            ->run(ListPeopleEndpoint::class, Requests::get('/people')->withHeader('Accept', $accept));
    }
}
