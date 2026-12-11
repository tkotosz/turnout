<?php

declare(strict_types=1);

namespace Example\Tests\EndToEnd;

use PHPUnit\Framework\TestCase;
use Turnout\Kernel;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Trace\Traces;

/** A session from one request to the next, through the booted application. */
final class SessionTest extends TestCase
{
    public function testSignedInWithThePasswordUntilSignedOutAndNeverByAnotherSite(): void
    {
        $kernel = Kernel::boot(dirname(__DIR__, 2), [Traces::class => null]);

        $wrong = Requests::form('https://app.example/session', ['name' => 'ada', 'password' => 'wrong']);
        self::assertSame(401, $kernel->handle($wrong->withHeader('Origin', 'https://app.example'))->getStatusCode());

        $signIn = $kernel->handle(
            Requests::form('https://app.example/session', ['name' => 'ada', 'password' => 'correct horse'])
                ->withHeader('Origin', 'https://app.example'),
        );
        $session = Responses::cookie($signIn, 'session');
        self::assertSame(204, $signIn->getStatusCode());
        self::assertNotNull($session);

        $me = Requests::withCookie(Requests::get('https://app.example/me'), 'session', $session);
        self::assertSame('You are ada.', (string) $kernel->handle($me)->getBody());

        $signOut = Requests::withCookie(Requests::to('DELETE', 'https://app.example/session'), 'session', $session);
        self::assertSame(403, $kernel->handle($signOut->withHeader('Sec-Fetch-Site', 'cross-site'))->getStatusCode());

        $signedOut = $kernel->handle($signOut->withHeader('Sec-Fetch-Site', 'same-origin'));
        self::assertSame(204, $signedOut->getStatusCode());
        self::assertSame(
            'session=; Max-Age=0; Path=/; HttpOnly; Secure; SameSite=Lax',
            $signedOut->getHeaderLine('Set-Cookie'),
        );
        self::assertSame(401, $kernel->handle($me)->getStatusCode());
    }
}
