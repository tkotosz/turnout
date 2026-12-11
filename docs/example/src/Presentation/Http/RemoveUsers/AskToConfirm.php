<?php

declare(strict_types=1);

namespace Example\Presentation\Http\RemoveUsers;

use Example\Application\RemoveUsers\Error\NotConfirmed;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** Not confirmed: 428, the users that match and a token for them, to send back with the same request. */
final readonly class AskToConfirm
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(NotConfirmed $e): ResponseInterface
    {
        return $this->respond->problem(
            428,
            'Confirm the removal',
            'Send the request again with "confirm" set to the token given.',
            extensions: ['users' => $e->names, 'confirm' => ConfirmationToken::of($e->names)],
        );
    }
}
