<?php

declare(strict_types=1);

namespace Example\Tests\Unit\Application\RemoveUsers;

use Example\Application\RemoveUsers\Component\RemoveMatching;
use Example\Application\RemoveUsers\Data\ConfirmRemoval;
use Example\Application\RemoveUsers\Data\Prefix;
use Example\Application\RemoveUsers\Data\Removed;
use Example\Application\RemoveUsers\Error\NotConfirmed;
use Example\Domain\User;
use Example\Infrastructure\InMemoryUsers;
use PHPUnit\Framework\TestCase;
use Turnout\Pipeline\Answer;
use Turnout\Pipeline\AnswersBy;
use Turnout\Pipeline\Pipeline;

/** A step that asks, run with its answers written out: no console, no request. */
final class RemoveMatchingTest extends TestCase
{
    public function testItRemovesTheUsersOnceConfirmedAndNothingOtherwise(): void
    {
        $users = new InMemoryUsers();
        $users->add(new User('ada', 'ada@example.com'));
        $users->add(new User('alan', 'alan@example.com'));
        $remove = Pipeline::for(Prefix::class)->pipe(new RemoveMatching($users));
        $no = new AnswersBy(Answer::to(ConfirmRemoval::class, static fn (ConfirmRemoval $q): bool => false));
        $yes = new AnswersBy(Answer::to(ConfirmRemoval::class, static fn (ConfirmRemoval $q): bool => true));

        self::assertEquals(new NotConfirmed(['ada', 'alan']), $remove->run(new Prefix('a'), null, $no));
        self::assertEquals(new NotConfirmed(['ada', 'alan']), $remove(new Prefix('a')), 'nobody to answer');
        self::assertCount(2, $users->all());
        self::assertEquals(new Removed(['ada', 'alan']), $remove->run(new Prefix('a'), null, $yes));
        self::assertEquals([new ConfirmRemoval(['ada', 'alan'])], $yes->asked());
        self::assertSame([], $users->all());
    }
}
