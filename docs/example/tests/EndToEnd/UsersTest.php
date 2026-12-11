<?php

declare(strict_types=1);

namespace Example\Tests\EndToEnd;

use PHPUnit\Framework\TestCase;
use Turnout\Kernel;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Trace\Traces;

/** The booted application: its own container and configuration, one request after another. */
final class UsersTest extends TestCase
{
    public function testAUserIsCreatedThenFound(): void
    {
        $kernel = Kernel::boot(dirname(__DIR__, 2), [Traces::class => null]);
        $ada = ['name' => 'ada', 'email' => 'ada@example.com'];

        self::assertSame(201, Responses::status($kernel->handle(Requests::json('/users', $ada))));
        self::assertSame(409, Responses::status($kernel->handle(Requests::json('/users', $ada))));
        self::assertSame(422, Responses::status($kernel->handle(Requests::json('/users', ['name' => 'bob']))));
        self::assertSame($ada, Responses::json($kernel->handle(Requests::get('/users/ada'))));
        self::assertSame(404, Responses::status($kernel->handle(Requests::get('/users/bob'))));
        self::assertSame(405, Responses::status($kernel->handle(Requests::to('DELETE', '/users/ada'))));
    }
}
