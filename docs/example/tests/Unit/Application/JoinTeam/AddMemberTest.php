<?php

declare(strict_types=1);

namespace Example\Tests\Unit\Application\JoinTeam;

use Example\Application\JoinTeam\Component\AddMember;
use Example\Application\JoinTeam\Data\Member;
use Example\Application\JoinTeam\Data\NewMember;
use Example\Domain\AlreadyMember;
use Example\Domain\Team;
use Example\Domain\TeamNotFound;
use Example\Infrastructure\InMemoryTeams;
use PHPUnit\Framework\TestCase;

/** The rules: no such team, or an email address in it already, and nothing changes. */
final class AddMemberTest extends TestCase
{
    public function testAMemberIsAddedOnce(): void
    {
        $teams = new InMemoryTeams([new Team(7)]);
        $add = new AddMember($teams);

        self::assertEquals(new Member(7, 'ada@example.com'), $add(new NewMember(7, 'ada@example.com', 'Ada', 36)));
        self::assertEquals(new AlreadyMember('ada@example.com'), $add(new NewMember(7, 'ada@example.com', 'Ada', 36)));
        self::assertEquals(new Team(7, ['ada@example.com']), $teams->find(7));
    }

    public function testNoSuchTeam(): void
    {
        $add = new AddMember(new InMemoryTeams());

        self::assertEquals(new TeamNotFound(9), $add(new NewMember(9, 'ada@example.com', 'Ada', 36)));
    }
}
