<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Application\GetUser\Data\UserName;
use Example\Application\GetUser\GetUser;
use Example\Domain\User;
use Example\Domain\UserNotFound;
use Example\Presentation\Http\GetUser\GetUserEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** The endpoint on its own: the use case replaced by a stand-in giving what each test says. */
final class GetUserEndpointTest extends TestCase
{
    public function testTheUserFoundIsAnsweredWith200(): void
    {
        $getUser = StandIn::giving(new User('ada', 'ada@example.com'));

        $answer = self::send(Requests::get('/users/ada'), $getUser);

        self::assertEquals(new UserName('ada'), $getUser->received());
        self::assertSame(200, Responses::status($answer));
        self::assertSame(['name' => 'ada', 'email' => 'ada@example.com'], Responses::json($answer));
    }

    public function testNoSuchUserIsAnsweredWith404(): void
    {
        $answer = self::send(Requests::get('/users/bob'), StandIn::giving(new UserNotFound('bob')));

        self::assertSame(404, Responses::status($answer));
        self::assertSame('There is no user named bob.', Responses::problem($answer)['detail']);
    }

    private static function send(ServerRequestInterface $request, StandIn $getUser): mixed
    {
        return TestContainer::create()->get(Pipelines::class)
            ->with([GetUser::class => $getUser])
            ->run(GetUserEndpoint::class, $request);
    }
}
