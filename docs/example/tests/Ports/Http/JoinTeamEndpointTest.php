<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Application\JoinTeam\Data\Member;
use Example\Application\JoinTeam\Data\NewMember;
use Example\Application\JoinTeam\JoinTeam;
use Example\Presentation\Http\JoinTeam\JoinTeamEndpoint;
use Example\Tests\TestContainer;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

final class JoinTeamEndpointTest extends TestCase
{
    public function testTheRouteAndTheBodyAreReadIntoTheCommand(): void
    {
        $joinTeam = StandIn::giving(new Member(7, 'ada@example.com'));

        $answer = self::send(
            Requests::json('/teams/7/members', ['email' => 'ada@example.com', 'name' => 'Ada', 'age' => 36]),
            $joinTeam,
        );

        self::assertEquals(new NewMember(7, 'ada@example.com', 'Ada', 36), $joinTeam->received());
        self::assertSame(201, Responses::status($answer));
    }

    public function testAFormIsReadAsTheTypesAsk(): void
    {
        $joinTeam = StandIn::giving(new Member(7, 'ada@example.com'));

        self::send(
            Requests::form('/teams/7/members', ['email' => 'ada@example.com', 'name' => 'Ada', 'age' => '36']),
            $joinTeam,
        );

        self::assertEquals(new NewMember(7, 'ada@example.com', 'Ada', 36), $joinTeam->received());
    }

    public function testEveryProblemIsAnsweredWith422ByField(): void
    {
        $answer = self::send(
            Requests::json('/teams/7/members', ['email' => '', 'name' => 12345]),
            StandIn::giving(new Member(7, 'ada@example.com')),
        );

        self::assertSame(422, Responses::status($answer));
        self::assertSame([
            'email' => 'The value given is not a valid non-empty string.',
            'name' => 'The value given is not a valid string.',
            'age' => 'Value *missing* is not a valid integer between 1 and 120.',
        ], Responses::problem($answer)['errors']);
    }

    public function testABodyThatIsNotJsonIsAnsweredWith400(): void
    {
        $request = Requests::json('/teams/7/members', [])->withBody(new Psr17Factory()->createStream('{"email": '));

        $answer = self::send($request, StandIn::giving(new Member(7, 'ada@example.com')));

        self::assertSame(400, Responses::status($answer));
        // PHP's own words for what is wrong (8.6 adds where: "near location 1:11")
        $detail = Responses::problem($answer)['detail'];
        self::assertIsString($detail);
        self::assertStringStartsWith('the body is not JSON: Syntax error', $detail);
    }

    private static function send(ServerRequestInterface $request, StandIn $joinTeam): mixed
    {
        return TestContainer::create()->get(Pipelines::class)
            ->with([JoinTeam::class => $joinTeam])
            ->run(JoinTeamEndpoint::class, $request);
    }
}
