<?php

declare(strict_types=1);

namespace Example\Tests\EndToEnd;

use Example\Domain\NameTaken;
use Example\Domain\User;
use Example\Domain\UserNotFound;
use Example\Domain\Users;
use PHPUnit\Framework\TestCase;
use Turnout\Kernel;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Trace\Traces;

/** An exception in a step: the application's last handler, ServerError, answers it. */
final class ServerErrorTest extends TestCase
{
    public function testAnExceptionInAStepIsAnswered500(): void
    {
        $down = new class implements Users {
            public function find(string $name): User|UserNotFound
            {
                throw new \RuntimeException('the database is down');
            }

            public function add(User $user): User|NameTaken
            {
                throw new \RuntimeException('the database is down');
            }
        };
        $kernel = Kernel::boot(dirname(__DIR__, 2), [Users::class => $down, Traces::class => null]);

        $answer = $kernel->handle(Requests::get('/users/ada'));

        self::assertSame(500, Responses::status($answer));
        self::assertSame(['title' => 'Something broke', 'status' => 500], Responses::problem($answer));
    }
}
