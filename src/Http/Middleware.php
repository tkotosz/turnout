<?php

declare(strict_types=1);

namespace Turnout\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;

/**
 * A pipeline mounted in a PSR-15 middleware stack (an existing application, one route at a time):
 * it answers the requests it takes, and hands the others to the next handler. A request it does
 * not take is one it gives `NotAccepted` for, as a choice of `Pipeline::choose()` does.
 */
final readonly class Middleware implements MiddlewareInterface
{
    /**
     * @param Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted> $app
     * @param Observer|null $observer told about every stage of every request's run
     */
    public function __construct(
        private Pipeline $app,
        private ?Observer $observer = null,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $answer = $this->app->run($request, $this->observer);

        return $answer instanceof NotAccepted ? $handler->handle($request) : $answer;
    }
}
