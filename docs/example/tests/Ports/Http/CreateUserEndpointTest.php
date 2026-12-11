<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Application\CreateUser\CreateUser;
use Example\Application\CreateUser\Data\NewUser;
use Example\Application\CreateUser\Error\Problem;
use Example\Domain\NameTaken;
use Example\Domain\User;
use Example\Presentation\Http\CreateUser\CreateUserEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Pipeline\Invalid;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** The endpoint on its own: the body read into the command, and each answer. */
final class CreateUserEndpointTest extends TestCase
{
    public function testTheBodyIsReadIntoANewUserAndTheUserMadeIsAnsweredWith201(): void
    {
        $createUser = StandIn::giving(new User('ada', 'ada@example.com'));

        $answer = self::send(Requests::json('/users', ['name' => 'ada', 'email' => 'ada@example.com']), $createUser);

        self::assertEquals(new NewUser('ada', 'ada@example.com'), $createUser->received());
        self::assertSame(201, Responses::status($answer));
    }

    public function testEveryProblemIsAnsweredAtOnceWith422(): void
    {
        $problems = new Invalid([
            'name' => new Problem('at least 2 characters'),
            'email' => new Problem('an email address, with an @'),
        ]);

        $answer = self::send(Requests::json('/users', ['name' => 'a']), StandIn::giving($problems));

        self::assertSame(422, Responses::status($answer));
        self::assertSame(
            ['name' => 'at least 2 characters', 'email' => 'an email address, with an @'],
            Responses::problem($answer)['errors'],
        );
    }

    public function testANameTakenIsAnsweredWith409(): void
    {
        $answer = self::send(Requests::json('/users', ['name' => 'ada']), StandIn::giving(new NameTaken('ada')));

        self::assertSame(409, Responses::status($answer));
    }

    private static function send(ServerRequestInterface $request, StandIn $createUser): mixed
    {
        return TestContainer::create()->get(Pipelines::class)
            ->with([CreateUser::class => $createUser])
            ->run(CreateUserEndpoint::class, $request);
    }
}
