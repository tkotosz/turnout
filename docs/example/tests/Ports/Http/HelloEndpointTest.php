<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Presentation\Http\Hello\HelloEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

final class HelloEndpointTest extends TestCase
{
    public function testItGreetsTheNameInThePath(): void
    {
        $answer = TestContainer::create()->get(Pipelines::class)
            ->run(HelloEndpoint::class, Requests::get('/hello/ada'));

        self::assertSame(200, Responses::status($answer));
        self::assertSame('Hello, ada!', (string) Responses::of($answer)->getBody());
    }

    public function testAnotherPathIsNotItsToAnswer(): void
    {
        $answer = TestContainer::create()->get(Pipelines::class)
            ->run(HelloEndpoint::class, Requests::get('/goodbye'));

        self::assertInstanceOf(NotAccepted::class, $answer);
    }
}
