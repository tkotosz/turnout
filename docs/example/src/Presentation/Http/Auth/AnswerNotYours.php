<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Auth;

use Example\Domain\NotYourOrder;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 403: the order is someone else's. */
final readonly class AnswerNotYours
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(NotYourOrder $e): ResponseInterface
    {
        return $this->respond->problem(403, 'Forbidden', 'This order is not yours.');
    }
}
