<?php

declare(strict_types=1);

namespace Turnout\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Turnout\Http\Routing\RouteLabel;
use Turnout\Pipeline\Answers;
use Turnout\Pipeline\AnswersBy;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;
use Turnout\Trace\Observers;
use Turnout\Trace\Traces;

/**
 * An application written as one pipeline, run for every request: a PSR-15 request handler, for
 * any PSR-7 implementation and any server speaking PSR-15 (a front controller, a worker). The
 * pipeline answers every request with a response: PHPStan refuses one with an error left
 * unanswered (`Pipeline<ServerRequestInterface, ResponseInterface, never>`).
 *
 * Around the pipeline, what is about every response rather than one route's flow: a conditional
 * `GET` answered 304 when the client has the response already (`NotModified`), and, when given,
 * the cross-origin requests allowed (`Cors`).
 */
final readonly class Handler implements RequestHandlerInterface
{
    /**
     * @param Pipeline<ServerRequestInterface, ResponseInterface, never> $app
     * @param Observer|null $observer told about every stage of every request's run (one that keeps
     *                                no state of a run: a logger, metrics)
     * @param Traces|null $traces keeps each request's run (every one, or the failures), under the
     *                            application's name, labeled with the route it took
     *                            (`GET /users/{name}`), never its path
     * @param AnswersQuestions|null $questions the application, when its steps ask questions: the
     *                                         answers it reads from each request
     * @param Cors|null $cors the cross-origin requests allowed: a preflight answered without
     *                        running the application, every response given its CORS headers
     */
    public function __construct(
        private Pipeline $app,
        private ?Observer $observer = null,
        private ?Traces $traces = null,
        private ?AnswersQuestions $questions = null,
        private ?Cors $cors = null,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $preflight = $this->cors?->preflight($request);
        if ($preflight !== null) {
            return $preflight;
        }
        $response = new NotModified()->answer($request, $this->answered($request));

        return $this->cors === null ? $response : $this->cors->answer($request, $response);
    }

    /** The application's answer to the request, its run kept when traces are given. */
    private function answered(ServerRequestInterface $request): ResponseInterface
    {
        $answers = $this->questions === null ? null : new AnswersBy(...$this->questions->answers($request));
        $response = $this->traces === null
            ? $this->app->run($request, $this->observer, $answers)
            : $this->traced($this->traces, $request, $answers);
        // @phpstan-ignore instanceof.alwaysTrue (the type says a response; checked for code PHPStan did not see)
        if (!$response instanceof ResponseInterface) {
            throw new \LogicException(sprintf(
                'The application %s ended with %s, not a response: %s',
                $this->app->describe()->name,
                get_debug_type($response),
                // @phpstan-ignore instanceof.alwaysFalse (as above: for code PHPStan did not see)
                $response instanceof \Generator
                    ? 'its last step gave a generator that never ran; '
                        . 'if it yields effects (questions), mark its __invoke() #[Effects]'
                    : 'an error no handler answers',
            ));
        }

        return $response;
    }

    /** @return ResponseInterface what the application's type says (checked by handle()) */
    private function traced(Traces $traces, ServerRequestInterface $request, ?Answers $answers): mixed
    {
        $route = new RouteLabel();

        return $traces->run(
            $this->app->describe()->name,
            $this->app,
            $request,
            label: static fn (): string => $route->of($request),
            observer: $this->observer === null ? $route : new Observers($route, $this->observer),
            answers: $answers,
        );
    }
}
