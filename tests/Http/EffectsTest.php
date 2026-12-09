<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Effects;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\AnswersQuestions;
use Turnout\Http\Handler;
use Turnout\Http\Respond;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Answer;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Effect;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipeline\Progress;

/** @implements Effect<bool> */
final readonly class ConfirmDeletion implements Effect
{
    /** @param list<string> $names */
    public function __construct(public array $names)
    {
    }
}

final readonly class NotConfirmed implements DomainError
{
    /** @param list<string> $names */
    public function __construct(public array $names)
    {
    }
}

/** An application whose step asks, answered from the request: `?confirm=` the names shown. */
final readonly class App implements AnswersQuestions
{
    public function __construct(private Respond $respond)
    {
    }

    public function answers(ServerRequestInterface $request): array
    {
        $confirm = $request->getQueryParams()['confirm'] ?? null;

        return [
            Answer::to(ConfirmDeletion::class, static fn (ConfirmDeletion $q): ?bool => is_string($confirm) ? explode(',', $confirm) === $q->names : null),
        ];
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, never> */
    public function pipeline(): Pipeline
    {
        $respond = $this->respond;

        return Pipeline::for(ServerRequestInterface::class, 'App')
            ->pipe(
                /** @return \Generator<int, ConfirmDeletion|Progress, mixed, ResponseInterface|NotConfirmed> */
                #[Effects] static function (ServerRequestInterface $r) use ($respond): \Generator {
                    $names = ['ada', 'alan'];
                    $sure = yield from Ask::for(new ConfirmDeletion($names));
                    if ($sure !== true) {
                        return new NotConfirmed($names);
                    }
                    yield new Progress(2, 2);

                    return $respond->json(200, ['deleted' => $names]);
                },
            )
            ->pipeError(static fn (NotConfirmed $e): ResponseInterface => $respond->json(428, ['confirm' => $e->names]))
            ->pipeError(new ServerError());
    }
}

final class EffectsTest extends TestCase
{
    public function testAQuestionIsAnsweredFromTheRequestOrIsTheStepsOwnError(): void
    {
        $factory = new Psr17Factory();
        $app = new App(new Respond($factory, $factory));
        $handler = new Handler($app->pipeline(), questions: $app);

        self::assertSame([428, '{"confirm":["ada","alan"]}'], self::read($handler->handle($factory->createServerRequest('POST', '/'))));
        self::assertSame([428, '{"confirm":["ada","alan"]}'], self::read($handler->handle($factory->createServerRequest('POST', '/')->withQueryParams(['confirm' => 'ada']))), 'not what was shown');
        self::assertSame([200, '{"deleted":["ada","alan"]}'], self::read($handler->handle($factory->createServerRequest('POST', '/')->withQueryParams(['confirm' => 'ada,alan']))));
        self::assertSame(428, new Handler($app->pipeline())->handle($factory->createServerRequest('POST', '/')->withQueryParams(['confirm' => 'ada,alan']))->getStatusCode(), 'an application not answering: nothing answers');
    }

    /** @return array{int, string} */
    private static function read(ResponseInterface $response): array
    {
        return [$response->getStatusCode(), (string) $response->getBody()];
    }
}
