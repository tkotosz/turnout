<?php

declare(strict_types=1);

namespace Turnout\Http;

use Psr\Http\Message\ServerRequestInterface;
use Turnout\Pipeline\Answer;

/**
 * An application whose steps ask questions (steps marked #[Effects], see the library's "Steps that
 * yield effects"): it says how each is answered from the request, as it comes. A question the
 * request does not answer gives null, and the step that asked gives its own error (answered, for
 * example, with 428 and what the client is to confirm). Progress is not answered over HTTP.
 *
 *     public function answers(ServerRequestInterface $request): array
 *     {
 *         return [
 *             Answer::to(
 *                 ConfirmDeletion::class,
 *                 fn (ConfirmDeletion $q): ?bool => Confirmed::by($request)?->names === $q->names,
 *             ),
 *         ];
 *     }
 */
interface AnswersQuestions
{
    /** @return list<Answer<*>> */
    public function answers(ServerRequestInterface $request): array;
}
