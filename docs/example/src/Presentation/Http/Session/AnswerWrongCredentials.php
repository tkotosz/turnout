<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Session;

use Example\Domain\WrongCredentials;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 401: the name or the password is wrong, not saying which. */
final readonly class AnswerWrongCredentials
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(WrongCredentials $e): ResponseInterface
    {
        return $this->respond->problem(401, 'Unauthorized', 'The name or the password is wrong.');
    }
}
