<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Presentation\Http\Notes\NoteEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

final class NoteEndpointTest extends TestCase
{
    public function testAClientWithTheVersionGets304(): void
    {
        $endpoint = TestContainer::create()->get(Pipelines::class)->resolve(NoteEndpoint::class);

        $first = Responses::of($endpoint(Requests::get('/notes/7')));
        $etag = $first->getHeaderLine('ETag');
        $again = Responses::of($endpoint(Requests::get('/notes/7')->withHeader('If-None-Match', $etag)));

        self::assertSame(200, $first->getStatusCode());
        self::assertSame(304, $again->getStatusCode());
        self::assertSame('', (string) $again->getBody());
    }
}
