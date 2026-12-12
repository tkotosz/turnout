<?php

declare(strict_types=1);

namespace Turnout\Tests\Trace;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Stream;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use stdClass;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipeline\Trace\Recorder;
use Turnout\Trace\HttpMessages;

/** What a run keeps of requests and responses: their data, the body left where it was. */
final class HttpMessagesTest extends TestCase
{
    public function testARequestIsItsMethodPathQueryHeadersAndBody(): void
    {
        $http = new Psr17Factory();
        $request = $http->createServerRequest('POST', 'https://example.com/users?page=2')
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', ['application/json', 'text/html'])
            ->withQueryParams(['page' => '2'])
            ->withBody($http->createStream('{"name":"ada","password":"p4ss"}'));
        $request->getBody()->seek(5);

        self::assertSame([
            'method' => 'POST',
            'path' => '/users',
            'query' => ['page' => '2'],
            'headers' => [
                'Host' => 'example.com',
                'Content-Type' => 'application/json',
                'Accept' => 'application/json, text/html',
            ],
            'body' => ['name' => 'ada', 'password' => 'p4ss'],
        ], new HttpMessages()->describe($request));
        self::assertSame(5, $request->getBody()->tell(), 'the body left where it was');
        self::assertSame(
            ['name' => 'ada'],
            new HttpMessages()->describe($request->withParsedBody(['name' => 'ada']))['body'] ?? null,
            'a parsed body as it was parsed',
        );
    }

    public function testAResponseIsItsStatusHeadersAndBody(): void
    {
        $http = new Psr17Factory();
        $response = $http->createResponse(201)
            ->withHeader('Location', '/users/ada')
            ->withBody($http->createStream('created'));

        self::assertSame(
            ['status' => 201, 'headers' => ['Location' => '/users/ada'], 'body' => 'created'],
            new HttpMessages()->describe($response),
        );
        self::assertNull(new HttpMessages()->describe(new stdClass()), 'not a message: not one it knows');
    }

    public function testABodyReadOnceOnlyIsNotRead(): void
    {
        $pipe = fopen('php://temp', 'r+');
        self::assertIsResource($pipe);
        fwrite($pipe, 'abc');
        $body = Stream::create($pipe);
        $response = new Psr17Factory()->createResponse()->withBody(new NotSeekable($body));

        self::assertSame(
            '(a body that can be read once only: not kept)',
            new HttpMessages()->describe($response)['body'] ?? null,
        );
    }

    public function testInARunSecretsInThemAreMasked(): void
    {
        $http = new Psr17Factory();
        $request = $http->createServerRequest('POST', '/login')
            ->withHeader('Authorization', 'Bearer t0ken')
            ->withHeader('Cookie', 'session=abc')
            ->withCookieParams(['session' => 'abc'])
            ->withParsedBody(['email' => 'ada@example.com', 'password' => 'p4ss']);
        $pipeline = Pipeline::for(ServerRequestInterface::class, 'Login')
            ->pipe(static fn (ServerRequestInterface $r): string => 'ok');
        $recorder = new Recorder($pipeline, true, [new HttpMessages()]);
        $trace = $recorder->trace($request, $pipeline->run($request, $recorder));

        self::assertSame([
            '@' => 'ServerRequest',
            'method' => 'POST',
            'path' => '/login',
            'headers' => ['Authorization' => '***', 'Cookie' => '***'],
            'cookies' => '***',
            'body' => ['email' => 'ada@example.com', 'password' => '***'],
        ], $trace['input']['full'] ?? null);
        self::assertSame(
            'ServerRequest(method: "POST", path: "/login", headers: array(2), …)',
            $trace['input']['text'] ?? null,
        );
    }
}
