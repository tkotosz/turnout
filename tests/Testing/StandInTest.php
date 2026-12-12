<?php

declare(strict_types=1);

namespace Turnout\Tests\Testing;

use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tkotosz\Container\Container;
use Turnout\Http\Respond;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;
use Turnout\Tests\Fixtures\Project\SayHello;

/** A stand-in for a class that makes a pipeline: what the test says it gives, the input it got kept. */
final class StandInTest extends TestCase
{
    public function testItStandsInForTheClassNamedAndKeepsWhatItWasGiven(): void
    {
        $standIn = StandIn::giving('stood in');
        $request = self::request('/hello/ada');

        $answer = self::pipelines()->with([SayHello::class => $standIn])->run(self::outer(), $request);

        self::assertSame('stood in', $answer);
        self::assertSame($request, $standIn->received());
    }

    public function testADomainErrorItGivesGoesOnTheErrorTrack(): void
    {
        $error = new Refused();
        $pipeline = self::pipelines()->with([SayHello::class => StandIn::giving($error)])->resolve(self::outer());

        self::assertSame($error, $pipeline(self::request('/hello/ada')));
    }

    public function testAClassNamedDirectlyIsStoodInForToo(): void
    {
        $standIn = StandIn::giving('stood in');

        self::assertSame(
            'stood in',
            self::pipelines()->with([SayHello::class => $standIn])->run(SayHello::class, self::request('/hello/ada')),
        );
    }

    public function testAPipelineGivenStandsInAsItIs(): void
    {
        $pipeline = Pipeline::for(ServerRequestInterface::class)->pipe(
            static fn (ServerRequestInterface $r): ResponseInterface => new Respond()->text(200, 'by hand'),
        );

        $answer = self::pipelines()->with([SayHello::class => $pipeline])->run(self::outer(), self::request('/'));

        self::assertInstanceOf(ResponseInterface::class, $answer);
        self::assertSame('by hand', (string) $answer->getBody());
    }

    public function testStandInsGivenAgainAreAddedToThoseGivenBefore(): void
    {
        $pipelines = self::pipelines()
            ->with([SayHello::class => StandIn::giving('stood in')])
            ->with([Refused::class => StandIn::giving('another')]);

        self::assertSame('stood in', $pipelines->run(self::outer(), self::request('/hello/ada')));
    }

    public function testAStandInThatNeverRanHasNothingToTell(): void
    {
        $this->expectExceptionObject(
            new LogicException('The stand-in never ran: the way in didn\'t reach the use case'),
        );
        StandIn::giving('stood in')->received();
    }

    /** @return Pipeline<ServerRequestInterface, mixed, DomainError> the route, named by class, inside a pipeline */
    private static function outer(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Outer')->pipe(SayHello::class);
    }

    private static function pipelines(): Pipelines
    {
        return new Container()->get(Pipelines::class);
    }

    private static function request(string $path): ServerRequestInterface
    {
        return new Psr17Factory()->createServerRequest('GET', $path);
    }
}
