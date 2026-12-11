<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Application\GetNote\GetNote;
use Example\Domain\Note;
use Example\Presentation\Http\Notes\NoteEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** The endpoint on its own: 304 before the use case runs, when the client has the version. */
final class NoteEndpointTest extends TestCase
{
    public function testAClientWithTheVersionGets304AndTheUseCaseNeverRuns(): void
    {
        $note = new Note(7, 'Buy tea.', '2026-12-11 10:00:00');
        $first = Responses::of(self::send(Requests::get('/notes/7'), StandIn::giving($note)));
        $getNote = StandIn::giving($note);

        $again = self::send(
            Requests::get('/notes/7')->withHeader('If-None-Match', $first->getHeaderLine('ETag')),
            $getNote,
        );

        self::assertSame(200, $first->getStatusCode());
        self::assertSame(304, Responses::status($again));
        $this->expectExceptionMessage('never ran');
        $getNote->received();
    }

    private static function send(ServerRequestInterface $request, StandIn $getNote): mixed
    {
        return TestContainer::create()->get(Pipelines::class)
            ->with([GetNote::class => $getNote])
            ->run(NoteEndpoint::class, $request);
    }
}
