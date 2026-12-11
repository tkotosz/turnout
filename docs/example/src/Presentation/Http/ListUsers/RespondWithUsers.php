<?php

declare(strict_types=1);

namespace Example\Presentation\Http\ListUsers;

use Example\Domain\User;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 200: the users, in the type chosen; the answer varies by Accept. */
final readonly class RespondWithUsers
{
    public function __construct(private Respond $respond)
    {
    }

    /** @param array{type: string, users: list<User>} $listing */
    public function __invoke(array $listing): ResponseInterface
    {
        $rows = array_map(
            static fn (User $user): array => ['name' => $user->name, 'email' => $user->email],
            $listing['users'],
        );
        if ($listing['type'] === 'text/csv') {
            $lines = array_map(static fn (array $row): string => "{$row['name']},{$row['email']}", $rows);
            $csv = $this->respond->text(200, "name,email\n" . implode("\n", $lines));

            return $csv->withHeader('Content-Type', 'text/csv')->withHeader('Vary', 'Accept');
        }

        return $this->respond->json(200, $rows)->withHeader('Vary', 'Accept');
    }
}
