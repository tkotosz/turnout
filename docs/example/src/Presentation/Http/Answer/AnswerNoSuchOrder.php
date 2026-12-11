<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Answer;

use Example\Domain\OrderNotFound;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 404: the order a route names is not kept (or not the user's). */
final readonly class AnswerNoSuchOrder
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(OrderNotFound $e): ResponseInterface
    {
        return $this->respond->problem(404, 'No such order', "There is no order $e->id.");
    }
}
