<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Answer;

use Example\Domain\UserNotFound;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 404: the user a route names is not kept. */
final readonly class AnswerNoSuchUser
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(UserNotFound $e): ResponseInterface
    {
        return $this->respond->problem(404, 'No such user', "There is no user named $e->name.");
    }
}
