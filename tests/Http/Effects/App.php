<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Effects;

use Generator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Answer;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipeline\Progress;

/** An application whose step asks, answered from the request (`?confirm=` the names shown) where it runs. */
final readonly class App
{
    public function __construct(private Respond $respond)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, never> */
    public function pipeline(): Pipeline
    {
        $respond = $this->respond;
        $delete = Pipeline::for(ServerRequestInterface::class, 'Delete')->pipe(
            /** @return Generator<int, ConfirmDeletion|Progress, mixed, ResponseInterface|NotConfirmed> */
            #[Effects] static function (ServerRequestInterface $r) use ($respond): Generator {
                $names = ['ada', 'alan'];
                $sure = yield from Ask::for(new ConfirmDeletion($names));
                if ($sure !== true) {
                    return new NotConfirmed($names);
                }
                yield new Progress(2, 2);

                return $respond->json(200, ['deleted' => $names]);
            },
        );

        return Pipeline::for(ServerRequestInterface::class, 'App')
            ->pipe(Pipeline::answering(self::confirmed(...), $delete))
            ->pipeError(static fn (NotConfirmed $e): ResponseInterface => $respond->json(428, ['confirm' => $e->names]))
            ->pipeError(new ServerError());
    }

    /**
     * The request's answers: the deletion confirmed when `?confirm=` names exactly what was shown.
     *
     * @return list<Answer<*>>
     */
    private static function confirmed(ServerRequestInterface $request): array
    {
        $confirm = $request->getQueryParams()['confirm'] ?? null;

        return [
            Answer::to(
                ConfirmDeletion::class,
                static fn (ConfirmDeletion $q): ?bool => is_string($confirm)
                    ? explode(',', $confirm) === $q->names
                    : null,
            ),
        ];
    }
}
