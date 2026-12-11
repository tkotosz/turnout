<?php

declare(strict_types=1);

namespace Turnout\Http\Input;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/**
 * 422: a request that is not what it is mapped onto (`InvalidInput`). Answered with a problem
 * listing every field's problem by its path: `{"errors": {"email": "…"}}`.
 */
final readonly class UnprocessableInput
{
    public function __construct(private Respond $respond = new Respond())
    {
    }

    public function __invoke(InvalidInput $e): ResponseInterface
    {
        return $this->respond->problem(
            422,
            'Unprocessable Content',
            'The request is not what it should be: see errors, by field.',
            extensions: ['errors' => $e->errors],
        );
    }

    /** its title, for people reading the flow */
    public function __toString(): string
    {
        return 'Unprocessable input';
    }
}
