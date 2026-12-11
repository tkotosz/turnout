<?php

declare(strict_types=1);

namespace Example\Presentation\Http\People;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Negotiation\Negotiated;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;

/** 200: the people, in the type chosen; the answer varies by Accept. */
final readonly class RespondWithPeople
{
    private const array PEOPLE = [['name' => 'Ada', 'born' => 1815], ['name' => 'Grace', 'born' => 1906]];

    public function __construct(private Respond $respond)
    {
    }

    /** @param Negotiated<Matched<array{}>> $people */
    public function __invoke(Negotiated $people): ResponseInterface
    {
        if ($people->type === 'text/csv') {
            $rows = array_map(
                static fn (array $person): string => "{$person['name']},{$person['born']}",
                self::PEOPLE,
            );
            $csv = $this->respond->text(200, "name,born\n" . implode("\n", $rows));

            return $csv->withHeader('Content-Type', 'text/csv')->withHeader('Vary', 'Accept');
        }

        return $this->respond->json(200, self::PEOPLE)->withHeader('Vary', 'Accept');
    }
}
