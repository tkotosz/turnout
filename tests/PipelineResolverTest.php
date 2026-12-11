<?php

declare(strict_types=1);

namespace Turnout\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tkotosz\Container\Container;
use Turnout\PipelineResolver;
use Turnout\Pipeline\Pipeline;
use Turnout\Tests\Fixtures\Project\SayHello;
use Turnout\Tests\Fixtures\Project\Salutation;

/** A pipeline's classes made by the container: the resolver the kernel uses, asked for like any service. */
final class PipelineResolverTest extends TestCase
{
    public function testTheClassesAPipelineNamesAreMadeByTheContainer(): void
    {
        $container = new Container([Salutation::class => new Salutation('Hi')]);

        $pipeline = $container->get(PipelineResolver::class)->resolve(new SayHello()());

        self::assertSame([], $pipeline->unresolved());
        self::assertSame('Hi, ada!', self::body($pipeline(self::request('/hello/ada'))));
    }

    public function testAClassMakingAPipelineIsResolvedWhereItIsNamed(): void
    {
        $container = new Container([Salutation::class => new Salutation('Hi')]);
        $outer = Pipeline::for(ServerRequestInterface::class, 'Outer')->pipe(SayHello::class);

        $pipeline = $container->get(PipelineResolver::class)->resolve($outer);

        self::assertSame([], $pipeline->unresolved());
        self::assertSame('Hi, alan!', self::body($pipeline(self::request('/hello/alan'))));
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

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('The container gives no object for ' . SayHello::class);
        new PipelineResolver($container)->resolve(Pipeline::for(ServerRequestInterface::class)->pipe(SayHello::class));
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
