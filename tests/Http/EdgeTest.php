<?php

declare(strict_types=1);

namespace Turnout\Tests\Http;

use InvalidArgumentException;
use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Throwable;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Http\Handler;
use Turnout\Http\Middleware;
use Turnout\Http\Respond;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Description\StepDescription;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;

/** An application as a pipeline at the HTTP edge: a PSR-15 handler, a middleware, responses. */
final class EdgeTest extends TestCase
{
    public function testTheHandlerAnswersEveryRequestWithItsPipeline(): void
    {
        $factory = new Psr17Factory();
        $respond = new Respond($factory, $factory);
        $app = Pipeline::for(ServerRequestInterface::class, 'App')
            ->pipe(
                static fn (ServerRequestInterface $r): ResponseInterface|NoSuchPage => $r->getUri()->getPath() === '/'
                    ? $respond->text(200, 'welcome')
                    : new NoSuchPage(),
            )
            ->pipeError(static fn (NoSuchPage $e): ResponseInterface => $respond->text(404, 'no such page'))
            ->pipeError(new ServerError($respond->text(500, 'something broke')));
        $handler = new Handler($app);

        self::assertInstanceOf(RequestHandlerInterface::class, $handler);
        self::assertSame([200, 'welcome'], self::read($handler->handle($factory->createServerRequest('GET', '/'))));
        self::assertSame(
            [404, 'no such page'],
            self::read($handler->handle($factory->createServerRequest('GET', '/nowhere'))),
        );
    }

    public function testTheHandlersObserverIsToldAboutEveryRun(): void
    {
        $factory = new Psr17Factory();
        $observer = new class implements Observer {
            public int $started = 0;

            public function started(StepDescription $step, mixed $input): void
            {
                $this->started++;
            }

            public function gave(StepDescription $step, mixed $output): void
            {
            }

            public function failed(StepDescription $step, Throwable $exception): void
            {
            }
        };
        $noContent = $factory->createResponse(204);
        $app = Pipeline::for(ServerRequestInterface::class)
            ->pipe(#[NoThrow] static fn (ServerRequestInterface $r): ResponseInterface => $noContent);
        $handler = new Handler($app, $observer);

        $handler->handle($factory->createServerRequest('GET', '/'));
        $handler->handle($factory->createServerRequest('GET', '/'));

        self::assertSame(2, $observer->started);
    }

    public function testAnApplicationEndingWithoutAResponseIsRefused(): void
    {
        $factory = new Psr17Factory();
        $app = Pipeline::for(ServerRequestInterface::class, 'Unanswered')
            ->pipe(static fn (ServerRequestInterface $r): NoSuchPage => new NoSuchPage());
        // @phpstan-ignore argument.type (an error left unanswered, on purpose: PHPStan refuses it, the handler too)
        $handler = new Handler($app);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            'The application Unanswered ended with Turnout\Tests\Http\NoSuchPage, not a response: '
            . 'an error no handler answers',
        );
        $handler->handle($factory->createServerRequest('GET', '/'));
    }

    public function testTheMiddlewareAnswersWhatItTakesAndHandsOnTheRest(): void
    {
        $factory = new Psr17Factory();
        $respond = new Respond($factory, $factory);
        $users = Pipeline::for(ServerRequestInterface::class, 'Users')
            ->pipe(
                static fn (ServerRequestInterface $r): ServerRequestInterface|NotAccepted
                    => str_starts_with($r->getUri()->getPath(), '/users') ? $r : new NotAccepted('not /users'),
            )
            ->pipe(static fn (ServerRequestInterface $r): ResponseInterface => $respond->text(200, 'the users'))
            ->pipeError(new ServerError($respond->text(500, 'something broke')));
        $next = new class ($respond) implements RequestHandlerInterface {
            public function __construct(private readonly Respond $respond)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->respond->text(200, 'the rest of the application');
            }
        };
        $middleware = new Middleware($users);

        self::assertSame(
            [200, 'the users'],
            self::read($middleware->process($factory->createServerRequest('GET', '/users'), $next)),
        );
        self::assertSame(
            [200, 'the rest of the application'],
            self::read($middleware->process($factory->createServerRequest('GET', '/orders'), $next)),
        );
    }

    public function testAServerErrorAnswersABrokenPipeWithTheResponsePreparedForIt(): void
    {
        $factory = new Psr17Factory();
        $respond = new Respond($factory, $factory);
        $app = Pipeline::for(ServerRequestInterface::class, 'Fragile')
            ->pipe(static fn (ServerRequestInterface $r): ResponseInterface => throw new RuntimeException(
                'the database is down',
            ))
            ->pipeError(new ServerError($respond->text(500, 'something broke')));

        self::assertSame(
            [500, 'something broke'],
            self::read(new Handler($app)->handle($factory->createServerRequest('GET', '/'))),
        );
    }

    public function testRespondMakesEachKindOfResponse(): void
    {
        $factory = new Psr17Factory();
        $respond = new Respond($factory, $factory);

        $text = $respond->text(404, 'no such page');
        self::assertSame(
            [404, 'text/plain; charset=utf-8', 'no such page'],
            [$text->getStatusCode(), $text->getHeaderLine('Content-Type'), (string) $text->getBody()],
        );
        $html = $respond->html(200, '<p>hi</p>');
        self::assertSame(
            ['text/html; charset=utf-8', '<p>hi</p>'],
            [$html->getHeaderLine('Content-Type'), (string) $html->getBody()],
        );
        $json = $respond->json(201, ['name' => 'ada', 'url' => '/users/ada']);
        self::assertSame(
            [201, 'application/json', '{"name":"ada","url":"/users/ada"}'],
            [$json->getStatusCode(), $json->getHeaderLine('Content-Type'), (string) $json->getBody()],
        );
        self::assertSame([204, ''], self::read($respond->empty()));
        $redirect = $respond->redirect('/users/ada');
        self::assertSame([303, '/users/ada'], [$redirect->getStatusCode(), $redirect->getHeaderLine('Location')]);
    }

    public function testAProblemIsAnsweredAsRfc9457Has(): void
    {
        $factory = new Psr17Factory();
        $respond = new Respond($factory, $factory);

        $problem = $respond->problem(
            422,
            'Your request is not valid',
            'Two fields are wrong.',
            'https://example.com/problems/invalid',
            '/users',
            ['errors' => ['name' => 'too short', 'email' => 'not an address']],
        );
        self::assertSame(
            [422, 'application/problem+json'],
            [$problem->getStatusCode(), $problem->getHeaderLine('Content-Type')],
        );
        self::assertSame(
            '{"type":"https://example.com/problems/invalid","title":"Your request is not valid","status":422,'
            . '"detail":"Two fields are wrong.","instance":"/users",'
            . '"errors":{"name":"too short","email":"not an address"}}',
            (string) $problem->getBody(),
        );
        // the default type (about:blank) left out, as are the members not given
        self::assertSame('{"title":"Not Found","status":404}', (string) $respond->problem(404, 'Not Found')->getBody());
    }

    public function testAnExtensionMemberNamedLikeAStandardOneIsRefused(): void
    {
        $factory = new Psr17Factory();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            "A problem's own members are given as its arguments, not as extensions: status, detail",
        );

        new Respond($factory, $factory)->problem(404, 'Not Found', extensions: ['status' => 200, 'detail' => 'x']);
    }

    /** @return array{int, string} */
    private static function read(ResponseInterface $response): array
    {
        return [$response->getStatusCode(), (string) $response->getBody()];
    }
}
