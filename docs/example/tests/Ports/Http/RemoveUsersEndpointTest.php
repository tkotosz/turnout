<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Domain\User;
use Example\Domain\Users;
use Example\Presentation\Http\RemoveUsers\ConfirmationToken;
use Example\Presentation\Http\RemoveUsers\RemoveUsersEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

final class RemoveUsersEndpointTest extends TestCase
{
    public function testTheFirstRequestIsAskedToConfirmTheSecondSendingTheTokenRemoves(): void
    {
        $container = TestContainer::create();
        $users = $container->get(Users::class);
        $users->add(new User('ada', 'ada@example.com'));
        $users->add(new User('alan', 'alan@example.com'));
        $users->add(new User('grace', 'grace@example.com'));
        $endpoint = $container->get(Pipelines::class)->resolve(RemoveUsersEndpoint::class);

        $asked = $endpoint(Requests::json('/users/remove', ['prefix' => 'a']));
        $token = ConfirmationToken::of(['ada', 'alan']);

        self::assertSame(428, Responses::status($asked));
        self::assertSame(['ada', 'alan'], Responses::problem($asked)['users']);
        self::assertSame($token, Responses::problem($asked)['confirm']);

        $removed = $endpoint(Requests::json('/users/remove', ['prefix' => 'a', 'confirm' => $token]));

        self::assertSame(200, Responses::status($removed));
        self::assertSame(['grace'], array_map(static fn (User $u): string => $u->name, $users->all()));
    }

    public function testAnotherSetThanTheOneShownIsAskedAboutAgain(): void
    {
        $container = TestContainer::create();
        $users = $container->get(Users::class);
        $users->add(new User('ada', 'ada@example.com'));
        $users->add(new User('alan', 'alan@example.com'));
        $endpoint = $container->get(Pipelines::class)->resolve(RemoveUsersEndpoint::class);

        // the 428 showed ada alone; alan has joined since
        $shown = ConfirmationToken::of(['ada']);
        $again = $endpoint(Requests::json('/users/remove', ['prefix' => 'a', 'confirm' => $shown]));

        self::assertSame(428, Responses::status($again));
        self::assertSame(['ada', 'alan'], Responses::problem($again)['users']);
        self::assertCount(2, $users->all());
    }

    public function testAConfirmationThatIsNoTokenIsAnswered422(): void
    {
        $endpoint = TestContainer::create()->get(Pipelines::class)->resolve(RemoveUsersEndpoint::class);

        $answer = $endpoint(Requests::json('/users/remove', ['prefix' => 'a', 'confirm' => ['ada']]));

        self::assertSame(422, Responses::status($answer));
    }
}
