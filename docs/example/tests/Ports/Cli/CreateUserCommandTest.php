<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Cli;

use Example\Application\CreateUser\CreateUser;
use Example\Application\CreateUser\Data\NewUser;
use Example\Application\CreateUser\Error\Problem;
use Example\Domain\NameTaken;
use Example\Domain\User;
use Example\Presentation\Cli\CreateUser\CreateUserCommand;
use Example\Presentation\Cli\CreateUser\CreateUserInput;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Console\Outcome;
use Turnout\Pipeline\Invalid;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

/** The command on its own, on input objects: the use case replaced by a stand-in, each outcome. */
final class CreateUserCommandTest extends TestCase
{
    public function testTheInputBecomesTheCommandAndTheUserMadeIsSaid(): void
    {
        $createUser = StandIn::giving(new User('ada', 'ada@example.com'));

        $outcome = self::command(new CreateUserInput('ada', 'ada@example.com'), $createUser);

        self::assertEquals(new NewUser('ada', 'ada@example.com'), $createUser->received());
        self::assertEquals(Outcome::success('Created ada (ada@example.com).'), $outcome);
    }

    public function testEveryProblemIsAUsageErrorByField(): void
    {
        $problems = new Invalid(['name' => new Problem('at least 2 characters')]);

        $outcome = self::command(new CreateUserInput('a', 'a@example.com'), StandIn::giving($problems));

        self::assertEquals(Outcome::invalid(['name' => 'at least 2 characters']), $outcome);
    }

    public function testANameTakenIsAFailure(): void
    {
        $outcome = self::command(new CreateUserInput('ada', 'ada@example.com'), StandIn::giving(new NameTaken('ada')));

        self::assertEquals(Outcome::failure('ada is taken.'), $outcome);
    }

    private static function command(CreateUserInput $input, StandIn $createUser): mixed
    {
        return TestContainer::create()->get(Pipelines::class)
            ->with([CreateUser::class => $createUser])
            ->run(CreateUserCommand::class, $input);
    }
}
