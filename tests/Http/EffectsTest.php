<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Effects;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Handler;
use Turnout\Http\Respond;

final class EffectsTest extends TestCase
{
    public function testAQuestionIsAnsweredFromTheRequestWhereItRunsOrIsTheStepsOwnError(): void
    {
        $factory = new Psr17Factory();
        $app = new App(new Respond($factory, $factory));
        $handler = new Handler($app->pipeline());

        self::assertSame(
            [428, '{"confirm":["ada","alan"]}'],
            self::read($handler->handle($factory->createServerRequest('POST', '/'))),
        );
        self::assertSame(
            [428, '{"confirm":["ada","alan"]}'],
            self::read($handler->handle(
                $factory->createServerRequest('POST', '/')->withQueryParams(['confirm' => 'ada']),
            )),
            'not what was shown',
        );
        self::assertSame(
            [200, '{"deleted":["ada","alan"]}'],
            self::read($handler->handle(
                $factory->createServerRequest('POST', '/')->withQueryParams(['confirm' => 'ada,alan']),
            )),
        );
    }

    /** @return array{int, string} */
    private static function read(ResponseInterface $response): array
    {
        return [$response->getStatusCode(), (string) $response->getBody()];
    }
}
