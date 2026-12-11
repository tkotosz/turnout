<?php

declare(strict_types=1);

namespace Turnout\Http\Negotiation;

use Tkotosz\NoThrow\NoThrow;

/**
 * An `Accept` header (RFC 9110, 12.5.1): the media types a client takes, each with its weight
 * (`q`, 0 to 1; 0: not at all). `best()` picks, from what the application can give, the one the
 * client takes most: its weight is that of the most specific range matching it (`text/csv` over
 * `text/*` over `*\/*`); on a tie, the application's order decides. No header takes anything.
 */
final readonly class Accept
{
    /** @param list<array{string, string, float}> $ranges type, subtype, weight */
    #[NoThrow]
    private function __construct(private array $ranges)
    {
    }

    /** The header's value (an empty one: anything). A range that is not one is left out. */
    #[NoThrow]
    public static function of(string $header): self
    {
        if (trim($header) === '') {
            return new self([['*', '*', 1.0]]);
        }
        $ranges = [];
        foreach (explode(',', $header) as $part) {
            $parameters = array_map(trim(...), explode(';', $part));
            $type = strtolower(array_shift($parameters));
            if (
                preg_match('#^([a-z0-9!\#$&^_.+\-]+|\*)/([a-z0-9!\#$&^_.+\-]+|\*)$#', $type, $match) !== 1
                || ($match[1] === '*' && $match[2] !== '*')
            ) {
                continue;
            }
            $weight = 1.0;
            foreach ($parameters as $parameter) {
                if (preg_match('/^q\s*=\s*(0(\.\d{0,3})?|1(\.0{0,3})?)$/i', $parameter, $q) === 1) {
                    $weight = (float) $q[1];
                }
            }
            $ranges[] = [$match[1], $match[2], $weight];
        }

        return new self($ranges);
    }

    /**
     * Of the types given (in the application's order of preference), the one the client takes
     * most; null when it takes none.
     *
     * @param list<string> $available
     */
    #[NoThrow]
    public function best(array $available): ?string
    {
        $best = null;
        $most = 0.0;
        foreach ($available as $type) {
            $weight = $this->weight($type);
            if ($weight > $most) {
                [$best, $most] = [$type, $weight];
            }
        }

        return $best;
    }

    /** The weight the client gives a type: that of the most specific range matching it; 0 for none. */
    #[NoThrow]
    public function weight(string $type): float
    {
        $parts = explode('/', strtolower(trim(explode(';', $type)[0])), 2);
        if (count($parts) !== 2) {
            return 0.0;
        }
        $found = -1;
        $weight = 0.0;
        foreach ($this->ranges as [$main, $sub, $q]) {
            $specific = match (true) {
                $main === $parts[0] && $sub === $parts[1] => 2,
                $main === $parts[0] && $sub === '*' => 1,
                $main === '*' => 0,
                default => -1,
            };
            if ($specific > $found) {
                [$found, $weight] = [$specific, $q];
            }
        }

        return $weight;
    }
}
