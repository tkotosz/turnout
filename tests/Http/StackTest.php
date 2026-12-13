<?php

declare(strict_types=1);

namespace Turnout\Tests\Http;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Turnout\Http\Middlewares;
use Turnout\Http\Stack;
use Turnout\Kernel;
use Turnout\Tests\Fixtures\Middleware\Inner;
use Turnout\Tests\Fixtures\Middleware\Listed;
use Turnout\Tests\Fixtures\Middleware\Outer;
use Turnout\Tests\Fixtures\Middleware\Refuse;
use Turnout\Tests\Fixtures\Middleware\Tag;

/** PSR-15 middleware in front of a handler, and around a project's application. */
final class StackTest extends TestCase
{
    private const string PROJECT = __DIR__ . '/../Fixtures/Project';

    public function testTheRequestGoesThroughTheMiddlewareInOrderThenToTheHandler(): void
    {
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200, ['x-handler-saw' => $request->getHeaderLine('x-passed')], 'answered');
            }
        };

        $response = new Stack([new Tag('a'), new Tag('b')], $handler)
            ->handle(new Psr17Factory()->createServerRequest('GET', '/'));

        self::assertSame('answered', (string) $response->getBody());
        self::assertSame('a, b', $response->getHeaderLine('x-handler-saw'));
        self::assertSame(['b', 'a'], $response->getHeader('x-seen'));
        self::assertSame(['-', 'a'], [$response->getHeaderLine('x-passed-a'), $response->getHeaderLine('x-passed-b')]);
    }

    public function testNoMiddlewareGivesTheHandlerTheRequest(): void
    {
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(204);
            }
        };

        $response = new Stack([], $handler)->handle(new Psr17Factory()->createServerRequest('GET', '/'));

        self::assertSame(204, $response->getStatusCode());
    }

    public function testAProjectsRequestsGoThroughTheMiddlewareItsServicesList(): void
    {
        $kernel = Kernel::boot(self::PROJECT, [Middlewares::class => new Listed([Outer::class, Inner::class])]);

        $response = $kernel->handle(new Psr17Factory()->createServerRequest('GET', '/hello/ada'));

        self::assertSame('Hello, ada!', (string) $response->getBody());
        self::assertSame(['inner', 'outer'], $response->getHeader('x-seen'));
    }

    public function testAMiddlewareMayAnswerItself(): void
    {
        $kernel = Kernel::boot(self::PROJECT, [Middlewares::class => new Listed([Outer::class, Refuse::class])]);

        $response = $kernel->handle(new Psr17Factory()->createServerRequest('GET', '/hello/ada'));

        self::assertSame(
            [503, 'closed', ['outer']],
            [$response->getStatusCode(), (string) $response->getBody(), $response->getHeader('x-seen')],
        );
    }
}
