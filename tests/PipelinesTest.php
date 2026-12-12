<?php

declare(strict_types=1);

namespace Turnout\Tests;

use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tkotosz\Container\Container;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipelines;
use Turnout\Tests\Fixtures\Project\Salutation;
use Turnout\Tests\Fixtures\Project\SayHello;

/** A pipeline's classes made by the container, as the kernel does it: `Pipelines`, asked for like any service. */
final class PipelinesTest extends TestCase
{
    public function testTheClassesAPipelineNamesAreMadeByTheContainer(): void
    {
        $container = new Container([Salutation::class => new Salutation('Hi')]);

        $pipeline = $container->get(Pipelines::class)->resolve(new SayHello()());

        self::assertSame([], $pipeline->unresolved());
        self::assertSame('Hi, ada!', self::body($pipeline(self::request('/hello/ada'))));
    }

    public function testAClassMakingAPipelineIsResolvedWhereItIsNamed(): void
    {
        $container = new Container([Salutation::class => new Salutation('Hi')]);
        $outer = Pipeline::for(ServerRequestInterface::class, 'Outer')->pipe(SayHello::class);

        $pipeline = $container->get(Pipelines::class)->resolve($outer);

        self::assertSame([], $pipeline->unresolved());
        self::assertSame('Hi, alan!', self::body($pipeline(self::request('/hello/alan'))));
    }

    public function testAClassMakingAPipelineIsNamedAsWherePipelinesNameIt(): void
    {
        $container = new Container([Salutation::class => new Salutation('Hi')]);

        $pipeline = $container->get(Pipelines::class)->resolve(SayHello::class);

        self::assertSame('Hi, grace!', self::body($pipeline(self::request('/hello/grace'))));
    }

    public function testThePipelineAClassMakesIsRunOnTheInput(): void
    {
        $container = new Container([Salutation::class => new Salutation('Hi')]);

        $answer = $container->get(Pipelines::class)->run(SayHello::class, self::request('/hello/grace'));

        self::assertSame('Hi, grace!', self::body($answer));
    }

    public function testAPipelineBuiltByHandIsRunToo(): void
    {
        $container = new Container([Salutation::class => new Salutation('Hi')]);
        $byHand = Pipeline::for(ServerRequestInterface::class, 'By hand')->pipe(SayHello::class);

        $answer = $container->get(Pipelines::class)->run($byHand, self::request('/hello/linus'));

        self::assertSame('Hi, linus!', self::body($answer));
    }

    public function testAClassMakingNoPipelineIsAnError(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains(Salutation::class . ' makes no pipeline');
        // PHPStan reports it too, with tkotosz/turnout-phpstan; this is what happens when it runs anyway
        new Container()->get(Pipelines::class)->resolve(Salutation::class); // @phpstan-ignore turnout.className
    }

    public function testAContainerGivingNoObjectIsAnError(): void
    {
        $container = new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                return 'not an object';
            }

            public function has(string $id): bool
            {
                return true;
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The container gives no object for ' . SayHello::class);
        new Pipelines($container)->resolve(Pipeline::for(ServerRequestInterface::class)->pipe(SayHello::class));
    }

    private static function request(string $path): ServerRequestInterface
    {
        return new Psr17Factory()->createServerRequest('GET', $path);
    }

    private static function body(mixed $answer): string
    {
        self::assertInstanceOf(ResponseInterface::class, $answer);

        return (string) $answer->getBody();
    }
}
