<?php

declare(strict_types=1);

namespace Example\Presentation\Http\JoinTeam;

use Example\Domain\AlreadyMember;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 409: the email address is in the team already. */
final readonly class AnswerAlreadyMember
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(AlreadyMember $e): ResponseInterface
    {
        return $this->respond->problem(409, 'Already a member', "$e->email is in the team already.");
    }
}
