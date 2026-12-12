<?php

declare(strict_types=1);

namespace Turnout\Tests\Testing;

use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\UploadedFileInterface;
use Turnout\Http\Respond;
use Turnout\Pipeline\NotAccepted;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/** Requests built and responses read for tests. */
final class HelpersTest extends TestCase
{
    public function testRequestsAreBuiltWithWhatTheyCarry(): void
    {
        $json = Requests::json('/users', ['name' => 'ada'], 'PUT');
        self::assertSame(
            ['PUT', '/users', 'application/json', '{"name":"ada"}'],
            [
                $json->getMethod(),
                $json->getUri()->getPath(),
                $json->getHeaderLine('Content-Type'),
                (string) $json->getBody(),
            ],
        );

        $form = Requests::form('/session', ['name' => 'ada']);
        self::assertSame(['POST', ['name' => 'ada']], [$form->getMethod(), $form->getParsedBody()]);

        $signedIn = Requests::withCookie(Requests::withToken(Requests::get('/users'), 't-ada'), 'session', 'a b');
        self::assertSame(
            ['Bearer t-ada', ['session' => 'a b'], 'session=a%20b'],
            [
                $signedIn->getHeaderLine('Authorization'),
                $signedIn->getCookieParams(),
                $signedIn->getHeaderLine('Cookie'),
            ],
        );

        $upload = Requests::withUpload(
            Requests::form('/avatar', ['name' => 'ada']),
            'picture',
            'png!',
            'ada.png',
            'image/png',
        );
        $file = $upload->getUploadedFiles()['picture'] ?? null;
        self::assertSame(['name' => 'ada'], $upload->getParsedBody());
        self::assertInstanceOf(UploadedFileInterface::class, $file);
        self::assertSame(
            ['ada.png', 'image/png', 'png!'],
            [$file->getClientFilename(), $file->getClientMediaType(), (string) $file->getStream()],
        );

        $matched = Requests::matched(Requests::get('/users/ada'), ['name' => 'ada']);
        self::assertSame(['GET /users/ada', ['name' => 'ada']], [$matched->route, $matched->params]);
    }

    public function testCookiesAndFilesAreAddedBesideThoseThere(): void
    {
        $two = Requests::withCookie(Requests::withCookie(Requests::get('/'), 'a', '1'), 'b', '2');
        $one = Requests::withUpload(Requests::form('/', []), 'one', '1', '1.txt');
        $files = Requests::withUpload($one, 'two', '2', '2.txt');

        self::assertSame(['a' => '1', 'b' => '2'], $two->getCookieParams());
        self::assertSame(['one', 'two'], array_keys($files->getUploadedFiles()));
        $json = Requests::json('/', ['url' => '/a/b']);
        self::assertSame('{"url":"/a/b"}', (string) $json->getBody(), 'slashes as they are');
    }

    public function testResponsesAreReadAndAnAnswerThatIsNoneSaysWhatItIs(): void
    {
        $respond = new Respond();
        $problem = $respond->problem(409, 'Email taken', 'ada@example.com is taken.');

        self::assertSame(201, Responses::status($respond->json(201, ['name' => 'ada'])));
        self::assertSame(['name' => 'ada'], Responses::json($respond->json(201, ['name' => 'ada'])));
        self::assertSame(
            ['title' => 'Email taken', 'status' => 409, 'detail' => 'ada@example.com is taken.'],
            Responses::problem($problem),
        );
        self::assertSame(
            'a b',
            Responses::cookie(
                $respond->empty()->withAddedHeader('Set-Cookie', 'session=a%20b; Path=/; HttpOnly'),
                'session',
            ),
        );
        self::assertNull(Responses::cookie($respond->empty(), 'session'));

        $this->expectExceptionObject(
            new LogicException('Not a response: Turnout\Pipeline\NotAccepted (an error left unanswered?)'),
        );
        Responses::status(new NotAccepted());
    }
}
