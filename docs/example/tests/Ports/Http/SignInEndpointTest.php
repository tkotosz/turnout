<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Application\SignIn\Data\NameAndPassword;
use Example\Application\SignIn\SignIn;
use Example\Domain\WrongCredentials;
use Example\Presentation\Http\Session\SignInEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** The endpoint on its own: the name and password read, a session started, each answer. */
final class SignInEndpointTest extends TestCase
{
    public function testSignedInASessionCookieIsSet(): void
    {
        $signIn = StandIn::giving('ada');

        $answer = self::send(Requests::form('/session', ['name' => 'ada', 'password' => 'correct horse']), $signIn);

        self::assertEquals(new NameAndPassword('ada', 'correct horse'), $signIn->received());
        self::assertSame(204, Responses::status($answer));
        self::assertNotNull(Responses::cookie($answer, 'session'));
    }

    public function testWrongCredentialsAre401WithNoCookie(): void
    {
        $answer = self::send(
            Requests::form('/session', ['name' => 'ada', 'password' => 'wrong']),
            StandIn::giving(new WrongCredentials('ada')),
        );

        self::assertSame(401, Responses::status($answer));
        self::assertNull(Responses::cookie($answer, 'session'));
    }

    private static function send(ServerRequestInterface $request, StandIn $signIn): mixed
    {
        return TestContainer::create()->get(Pipelines::class)
            ->with([SignIn::class => $signIn])
            ->run(SignInEndpoint::class, $request);
    }
}
