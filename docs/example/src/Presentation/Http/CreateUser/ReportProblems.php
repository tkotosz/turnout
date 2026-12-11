<?php

declare(strict_types=1);

namespace Example\Presentation\Http\CreateUser;

use Example\Application\CreateUser\Error\Problem;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;
use Turnout\Pipeline\Invalid;

/** 422: every problem of a new user at once, by field. */
final readonly class ReportProblems
{
    public function __construct(private Respond $respond)
    {
    }

    /** @param Invalid<Problem> $invalid every problem by the field's name */
    public function __invoke(Invalid $invalid): ResponseInterface
    {
        $errors = array_map(static fn (Problem $problem): string => $problem->what, $invalid->errors);

        return $this->respond->problem(422, 'Not a user', extensions: ['errors' => $errors]);
    }
}
