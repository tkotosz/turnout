<?php

declare(strict_types=1);

namespace Turnout\Http;

use Http\Discovery\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;
use Turnout\Trace\Traces;

/**
 * A front controller in one call: the request PHP received, answered by the application (a
 * `Handler`), the response sent (`Emitter`).
 */
final class Server
{
    /**
     * @param Pipeline<ServerRequestInterface, ResponseInterface, never> $app
     * @param Traces|null $traces keeps the request's run (see `Handler`)
     * @param Observer|null $observer told about every stage of the run (see `Handler`)
     * @param ServerRequestInterface|null $request the request to answer; when not given, the one PHP
     *                                             received, read from its globals with the PSR-7
     *                                             implementation installed (found by php-http/discovery)
     * @param AnswersQuestions|null $questions the application, when its steps ask questions (see `Handler`)
     * @param Cors|null $cors the cross-origin requests allowed (see `Handler`)
     */
    public static function serve(
        Pipeline $app,
        ?Traces $traces = null,
        ?Observer $observer = null,
        ?ServerRequestInterface $request = null,
        ?AnswersQuestions $questions = null,
        ?Cors $cors = null,
    ): void {
        $request ??= new Psr17Factory()->createServerRequestFromGlobals();

        Emitter::emit(new Handler($app, $observer, $traces, $questions, $cors)->handle($request));
    }
}
