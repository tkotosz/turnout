<?php

declare(strict_types=1);

namespace Turnout\Tests\Http;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\AnswerUnchanged;
use Turnout\Http\Handler;
use Turnout\Http\IfChanged;
use Turnout\Http\NoSuchRoute;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Http\ServerError;
use Turnout\Http\Unchanged;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** A step of the application's own reading the version with what it needs, as one made by the container would. */
final readonly class IfNoteChanged
{
    /** @param array<int, string> $versions each note's version, by its id */
    public function __construct(private array $versions)
    {
    }

    /**
     * @param Matched<array{id: int}> $matched
     * @return Matched<array{id: int}>|Unchanged
     */
    public function __invoke(Matched $matched): Matched|Unchanged
    {
        return IfChanged::check($matched, $this->versions[$matched->params['id']] ?? null);
    }
}

/** Answering 304 before the work: a step after the route compares the client's ETag with a cheap version. */
final class IfChangedTest extends TestCase
{
    /** @var array<int, string> */
    private array $versions = [7 => 'v1'];

    private int $work = 0;

    public function testTheClientHavingTheVersionIsAnswered304BeforeTheWork(): void
    {
        $handler = new Handler($this->app(IfChanged::by(fn (Matched $m): ?string => $this->versions[(int) $m->params['id']] ?? null)));
        $first = $handler->handle(self::request('GET', '/notes/7'));
        $etag = $first->getHeaderLine('ETag');

        self::assertSame([200, Respond::etag('v1'), 1], [$first->getStatusCode(), $etag, $this->work]);

        $again = $handler->handle(self::request('GET', '/notes/7')->withHeader('If-None-Match', $etag));
        $head = $handler->handle(self::request('HEAD', '/notes/7')->withHeader('If-None-Match', "W/$etag"));
        self::assertSame([304, '', $etag, 'private, no-cache'], [$again->getStatusCode(), (string) $again->getBody(), $again->getHeaderLine('ETag'), $again->getHeaderLine('Cache-Control')]);
        self::assertSame(304, $head->getStatusCode(), 'a HEAD, compared weakly');
        self::assertSame(1, $this->work, 'the work was not done again');

        $this->versions[7] = 'v2';
        $changed = $handler->handle(self::request('GET', '/notes/7')->withHeader('If-None-Match', $etag));
        self::assertSame([200, Respond::etag('v2'), 2], [$changed->getStatusCode(), $changed->getHeaderLine('ETag'), $this->work], 'a new version: answered in full');
    }

    public function testNoVersionGoesOnForTheRouteToAnswerAsItWould(): void
    {
        $handler = new Handler($this->app(new IfNoteChanged($this->versions)));

        self::assertSame(404, $handler->handle(self::request('GET', '/notes/8')->withHeader('If-None-Match', '*'))->getStatusCode());
        self::assertSame(304, $handler->handle(self::request('GET', '/notes/7')->withHeader('If-None-Match', '*'))->getStatusCode(), 'a step of its own, by IfChanged::check()');
    }

    /**
     * The notes API: its route, the version compared, the work (counted), the answer.
     *
     * @param callable(Matched<array{id: int}>): (Matched<array{id: int}>|Unchanged) $ifChanged
     * @return Pipeline<ServerRequestInterface, ResponseInterface, never>
     */
    private function app(callable $ifChanged): Pipeline
    {
        $respond = new Respond();
        $work = &$this->work;
        $versions = &$this->versions;

        return Pipeline::for(ServerRequestInterface::class, 'Notes')
            ->pipe(Route::get('/notes/{id:int}'))
            ->pipe($ifChanged)
            // typed as the route gives it: IfChanged keeps the parameters' types
            ->pipe(static function (Matched $matched) use (&$work, &$versions, $respond): ResponseInterface {
                ++$work;
                $id = $matched->params['id'];
                $version = $versions[$id] ?? null;

                return $version === null
                    ? $respond->problem(404, 'Not Found')
                    : $respond->cached($respond->json(200, ['id' => $id]), version: $version);
            })
            ->pipeError(new AnswerUnchanged())
            ->pipeError(static fn (NotAccepted $e): ResponseInterface => $respond->problem(404, 'Not Found'))
            ->pipeError(new ServerError());
    }

    private static function request(string $method, string $path): ServerRequestInterface
    {
        return new Psr17Factory()->createServerRequest($method, $path);
    }
}
