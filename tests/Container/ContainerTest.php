<?php

declare(strict_types=1);

namespace Turnout\Tests\Container;

use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Turnout\Container\CannotBuild;
use Turnout\Container\Container;
use Turnout\Container\NotFound;
use Turnout\Tests\Fixtures\Services\Broken;
use Turnout\Tests\Fixtures\Services\Chicken;
use Turnout\Tests\Fixtures\Services\Clock;
use Turnout\Tests\Fixtures\Services\Database;
use Turnout\Tests\Fixtures\Services\Greeter;
use Turnout\Tests\Fixtures\Services\Mailer;
use Turnout\Tests\Fixtures\Services\OutboxMailer;
use Turnout\Tests\Fixtures\Services\Quiet;
use Turnout\Tests\Fixtures\Services\Reports;
use Turnout\Tests\Fixtures\Services\Signup;

/** Each class built from its constructor, or as a definition says; once; and a failure naming its chain. */
final class ContainerTest extends TestCase
{
    public function testAClassIsBuiltFromItsConstructorItsTextLeftToItsDefault(): void
    {
        $greeter = new Container()->get(Greeter::class);

        self::assertInstanceOf(Clock::class, $greeter->clock);
        self::assertSame('Hello', $greeter->greeting);
    }

    public function testEachEntryIsBuiltOnce(): void
    {
        $container = new Container();

        self::assertSame($container->get(Clock::class), $container->get(Greeter::class)->clock);
        self::assertSame($container->get(Greeter::class), $container->get(Greeter::class));
    }

    public function testADefinitionNamingAClassBuildsThatClass(): void
    {
        $container = new Container([Mailer::class => OutboxMailer::class]);

        self::assertInstanceOf(OutboxMailer::class, $container->get(Signup::class)->mailer);
        self::assertSame($container->get(OutboxMailer::class), $container->get(Mailer::class), 'one entry, under both names');
    }

    public function testAClosureIsCalledOnceWithTheContainer(): void
    {
        $calls = 0;
        $container = new Container([Database::class => static function (Container $c) use (&$calls): Database {
            $calls++;

            return new Database('sqlite::memory:' . ($c->has(Clock::class) ? '' : '?'));
        }]);

        $container->get(Reports::class);
        $container->get(Database::class);

        self::assertSame(['sqlite::memory:', 1], [$container->get(Database::class)->dsn, $calls]);
    }

    public function testAnObjectIsTheEntryAsItIs(): void
    {
        $greeter = new Greeter(new Clock(), 'Hi');

        self::assertSame($greeter, new Container([Greeter::class => $greeter])->get(Greeter::class));
    }

    public function testAParameterTheContainerCanNotGiveTakesItsDefaultOrNull(): void
    {
        $container = new Container();

        self::assertNull($container->get(Quiet::class)->mailer, 'null, for no mailer');
        self::assertNotNull(new Container([Mailer::class => OutboxMailer::class])->get(Quiet::class)->mailer, 'the mailer, once there is one');
    }

    public function testHasTellsWhatItCanBuild(): void
    {
        $container = new Container([Mailer::class => OutboxMailer::class]);

        self::assertTrue($container->has(Greeter::class), 'a class built from its constructor');
        self::assertTrue($container->has(Mailer::class), 'an interface with a definition');
        self::assertTrue($container->has(Signup::class), 'a class taking it');
        self::assertFalse($container->has(Database::class), 'a text with no default');
        self::assertFalse($container->has(Reports::class), 'a class taking that');
        self::assertFalse(new Container()->has(Mailer::class), 'an interface with no definition');
        self::assertFalse($container->has('nothing'), 'not a class');
    }

    public function testAParameterGivenNothingIsAnErrorNamingTheChain(): void
    {
        $this->expectException(CannotBuild::class);
        $this->expectExceptionMessage('Cannot build Turnout\Tests\Fixtures\Services\Reports → Turnout\Tests\Fixtures\Services\Database: its parameter $dsn (string) has no default value: give the class a definition (config/services.php)');

        new Container()->get(Reports::class);
    }

    public function testAnInterfaceWithNoDefinitionIsNotFound(): void
    {
        $this->expectException(NotFound::class);
        $this->expectExceptionMessage('Nothing for Turnout\Tests\Fixtures\Services\Mailer: an interface is built from a definition (config/services.php)');

        new Container()->get(Mailer::class);
    }

    public function testAnInterfaceAClassNeedsWithNoDefinitionIsAnErrorNamingTheChain(): void
    {
        $this->expectException(CannotBuild::class);
        $this->expectExceptionMessage('Nothing for Turnout\Tests\Fixtures\Services\Signup → Turnout\Tests\Fixtures\Services\Mailer: an interface is built from a definition (config/services.php)');

        new Container()->get(Signup::class);
    }

    public function testACycleIsAnErrorNamingIt(): void
    {
        $this->expectException(CannotBuild::class);
        $this->expectExceptionMessage('Cannot build Turnout\Tests\Fixtures\Services\Chicken → Turnout\Tests\Fixtures\Services\Egg → Turnout\Tests\Fixtures\Services\Chicken: it needs itself');

        new Container()->get(Chicken::class);
    }

    public function testAConstructorThatFailsIsAnErrorNamingTheChain(): void
    {
        try {
            new Container()->get(Broken::class);
            self::fail('built');
        } catch (CannotBuild $e) {
            self::assertSame('Cannot build Turnout\Tests\Fixtures\Services\Broken: its constructor failed: no connection', $e->getMessage());
            self::assertInstanceOf(\RuntimeException::class, $e->getPrevious());
        }
    }

    public function testADefinitionGivingAnotherClassIsAnError(): void
    {
        $this->expectException(CannotBuild::class);
        $this->expectExceptionMessage('Cannot build Turnout\Tests\Fixtures\Services\Mailer: its definition gives Turnout\Tests\Fixtures\Services\Clock');

        new Container([Mailer::class => static fn (): Clock => new Clock()])->get(Mailer::class);
    }

    public function testItsErrorsAreThoseOfPsr11(): void
    {
        self::assertInstanceOf(NotFoundExceptionInterface::class, new NotFound());
        self::assertInstanceOf(ContainerExceptionInterface::class, new CannotBuild());
    }
}
