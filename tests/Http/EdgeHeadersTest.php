<?php

declare(strict_types=1);

namespace Turnout\Tests\Http;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Http\Cors;
use Turnout\Http\Handler;
use Turnout\Http\NotModified;
use Turnout\Http\Respond;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

/** What the Handler does around every response: 304 for a client that has it, and CORS. */
final class EdgeHeadersTest extends TestCase
{
    private int $runs = 0;

    public function testAGetWhoseETagTheClientHasIs304WithNoBody(): void
    {
        $handler = new Handler($this->app());
        $first = $handler->handle(self::request('GET', '/user'));
        $etag = $first->getHeaderLine('ETag');

        $again = $handler->handle(self::request('GET', '/user')->withHeader('If-None-Match', $etag));
        $weak = $handler->handle(self::request('GET', '/user')->withHeader('If-None-Match', "\"other\", W/$etag"));
        $other = $handler->handle(self::request('GET', '/user')->withHeader('If-None-Match', '"other"'));
        $post = $handler->handle(self::request('POST', '/user')->withHeader('If-None-Match', $etag));

        self::assertSame([200, '{"name":"ada"}'], [$first->getStatusCode(), (string) $first->getBody()]);
        self::assertSame(
            [304, '', $etag, 'private, no-cache'],
            [
                $again->getStatusCode(),
                (string) $again->getBody(),
                $again->getHeaderLine('ETag'),
                $again->getHeaderLine('Cache-Control'),
            ],
        );
        self::assertSame(304, $weak->getStatusCode(), 'compared weakly, among several');
        self::assertSame(
            [200, 200],
            [$other->getStatusCode(), $post->getStatusCode()],
            'another ETag, or not a GET: answered in full',
        );
    }

    public function testNotModifiedIsAMiddlewareTooForAnotherFrameworksStack(): void
    {
        // the rest of the stack: the application run as it is, with nothing around it
        $rest = new class ($this->app()) implements RequestHandlerInterface {
            /** @param Pipeline<ServerRequestInterface, ResponseInterface, never> $app */
            public function __construct(private Pipeline $app)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->app->run($request);
            }
        };
        $etag = $rest->handle(self::request('GET', '/user'))->getHeaderLine('ETag');

        $again = new NotModified()->process(self::request('GET', '/user')->withHeader('If-None-Match', $etag), $rest);
        $other = new NotModified()->process(
            self::request('GET', '/user')->withHeader('If-None-Match', '"other"'),
            $rest,
        );
        self::assertSame(
            [[304, ''], 200],
            [[$again->getStatusCode(), (string) $again->getBody()], $other->getStatusCode()],
        );
    }

    public function testAPreflightFromAnAllowedOriginIsAnsweredWithoutRunningTheApplication(): void
    {
        $handler = new Handler(
            $this->app(),
            cors: new Cors(['https://app.example.com'], credentials: true, maxAge: 60),
        );
        $preflight = self::request('OPTIONS', '/user')->withHeader('Access-Control-Request-Method', 'POST');

        $allowed = $handler->handle($preflight->withHeader('Origin', 'https://app.example.com'));
        $other = $handler->handle($preflight->withHeader('Origin', 'https://evil.example'));

        self::assertSame(0, $this->runs, 'the application did not run');
        self::assertSame(
            [
                204,
                'https://app.example.com',
                'true',
                'GET, HEAD, POST, PUT, PATCH, DELETE',
                'Content-Type, Authorization',
                '60',
                'Origin',
            ],
            [
                $allowed->getStatusCode(),
                $allowed->getHeaderLine('Access-Control-Allow-Origin'),
                $allowed->getHeaderLine('Access-Control-Allow-Credentials'),
                $allowed->getHeaderLine('Access-Control-Allow-Methods'),
                $allowed->getHeaderLine('Access-Control-Allow-Headers'),
                $allowed->getHeaderLine('Access-Control-Max-Age'),
                $allowed->getHeaderLine('Vary'),
            ],
        );
        self::assertSame(
            [204, ''],
            [$other->getStatusCode(), $other->getHeaderLine('Access-Control-Allow-Origin')],
            'an origin not allowed: no CORS header',
        );
    }

    public function testAPreflightIsAnOptionsRequestInAnyCaseWithAnOriginAndAMethodAsked(): void
    {
        $made = [];
        $responses = new class ($made) implements ResponseFactoryInterface {
            /** @param list<int> $made */
            public function __construct(private array &$made)
            {
            }

            public function createResponse(int $code = 200, string $reasonPhrase = ''): ResponseInterface
            {
                $this->made[] = $code;

                return new Psr17Factory()->createResponse($code, $reasonPhrase);
            }
        };
        $cors = new Cors(['https://app.example.com'], responses: $responses);
        $asked = new Psr17Factory()->createServerRequest('options', '/user')
            ->withHeader('Origin', 'https://app.example.com')
            ->withHeader('Access-Control-Request-Method', 'POST');

        $preflight = $cors->preflight($asked);

        self::assertSame('600', $preflight?->getHeaderLine('Access-Control-Max-Age'), 'kept 10 minutes');
        self::assertSame([204], $made, 'made by the factory given');
        self::assertNull($cors->preflight($asked->withoutHeader('Origin')), 'no origin: not a preflight');
        self::assertNull($cors->preflight($asked->withoutHeader('Access-Control-Request-Method')), 'no method asked');
    }

    public function testEveryResponseToAnAllowedOriginSaysSoAndOthersNot(): void
    {
        $any = new Handler($this->app(), cors: new Cors('*', exposed: ['ETag']));
        $listed = new Handler($this->app(), cors: new Cors(['https://app.example.com']));
        $from = static fn (string $origin): ServerRequestInterface => self::request('GET', '/user')
            ->withHeader('Origin', $origin);

        $toAny = $any->handle($from('https://anyone.example'));
        self::assertSame(
            ['*', 'ETag', 'Origin', '{"name":"ada"}'],
            [
                $toAny->getHeaderLine('Access-Control-Allow-Origin'),
                $toAny->getHeaderLine('Access-Control-Expose-Headers'),
                $toAny->getHeaderLine('Vary'),
                (string) $toAny->getBody(),
            ],
        );
        self::assertSame(
            'https://app.example.com',
            $listed->handle($from('https://app.example.com'))->getHeaderLine('Access-Control-Allow-Origin'),
        );
        self::assertSame(
            '',
            $listed->handle($from('https://evil.example'))->getHeaderLine('Access-Control-Allow-Origin'),
        );
        self::assertSame(
            '',
            $listed->handle(self::request('GET', '/user'))->getHeaderLine('Vary'),
            'no Origin: not a cross-origin request',
        );
        self::assertSame(
            'https://anyone.example',
            new Handler($this->app(), cors: new Cors('*', credentials: true))
                ->handle($from('https://anyone.example'))
                ->getHeaderLine('Access-Control-Allow-Origin'),
            'with credentials the origin is named, never *',
        );
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, never> one user, cached */
    private function app(): Pipeline
    {
        $runs = &$this->runs;
        $respond = new Respond();

        return Pipeline::for(ServerRequestInterface::class, 'App')
            ->pipe(#[NoThrow] static function (ServerRequestInterface $r) use (&$runs): ServerRequestInterface {
                ++$runs;

                return $r;
            })
            ->pipe(static fn (ServerRequestInterface $r): ResponseInterface => $respond->cached(
                $respond->json(200, ['name' => 'ada']),
            ))
            ->pipeError(new ServerError());
    }

    private static function request(string $method, string $path): ServerRequestInterface
    {
        return new Psr17Factory()->createServerRequest($method, $path);
    }
}
