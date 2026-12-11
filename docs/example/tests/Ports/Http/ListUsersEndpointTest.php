<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Application\ListUsers\ListUsers;
use Example\Domain\User;
use Example\Presentation\Http\ListUsers\ListUsersEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** The endpoint on its own: the type chosen by Accept, the users written in it. */
final class ListUsersEndpointTest extends TestCase
{
    public function testTheTypeTheClientAcceptsMostIsGiven(): void
    {
        $users = StandIn::giving([new User('ada', 'ada@example.com'), new User('grace', 'grace@example.com')]);

        $csv = Responses::of(self::send(self::accepting('text/csv'), $users));
        self::assertSame('text/csv', $csv->getHeaderLine('Content-Type'));
        self::assertSame("name,email\nada,ada@example.com\ngrace,grace@example.com", (string) $csv->getBody());

        $json = Responses::of(self::send(self::accepting('text/*;q=0.5, application/json'), $users));
        self::assertSame('application/json', $json->getHeaderLine('Content-Type'));
        self::assertSame('Accept', $json->getHeaderLine('Vary'));
    }

    public function testATypeThereIsNotIs406ListingThoseThereAre(): void
    {
        $answer = self::send(self::accepting('image/png'), StandIn::giving([]));

        self::assertSame(406, Responses::status($answer));
        self::assertSame(['application/json', 'text/csv'], Responses::problem($answer)['available']);
    }

    private static function accepting(string $accept): ServerRequestInterface
    {
        return Requests::get('/users')->withHeader('Accept', $accept);
    }

    private static function send(ServerRequestInterface $request, StandIn $listUsers): mixed
    {
        return TestContainer::create()->get(Pipelines::class)
            ->with([ListUsers::class => $listUsers])
            ->run(ListUsersEndpoint::class, $request);
    }
}
