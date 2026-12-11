<?php

declare(strict_types=1);

namespace Example\Presentation\Http\RemoveUsers;

use Example\Application\RemoveUsers\Data\ConfirmRemoval;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\Answer;

/**
 * The use case's question answered from the request: yes when it sends the token of exactly the
 * users found; none sent, not answered.
 */
final readonly class ConfirmFromRequest
{
    /** @return list<Answer<*>> */
    #[NoThrow]
    public function __invoke(RemoveRequest $request): array
    {
        $confirm = $request->confirm;

        return [
            Answer::to(
                ConfirmRemoval::class,
                static fn (ConfirmRemoval $question): ?bool => $confirm === null
                    ? null
                    : hash_equals(ConfirmationToken::of($question->names), $confirm),
            ),
        ];
    }
}
