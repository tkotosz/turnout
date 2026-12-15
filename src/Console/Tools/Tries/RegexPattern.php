<?php

declare(strict_types=1);

namespace Turnout\Console\Tools\Tries;

use Turnout\Viewer\Placeholder;

/**
 * A regex step pattern (`/^"([^"]*)" visits$/`) read into the line it stands for: its text, in one
 * of the forms it takes, and a placeholder for each group that captures (named, or numbered as
 * PCRE numbers them). Read a piece at a time:
 *
 * - a group that captures is a placeholder; one that does not (`(?:a|an)`) is read in its first
 *   way of writing it; a lookaround or an option (`(?=…)`, `(?i)`) stands for nothing;
 * - a class (`[Tt]`) stands for its first character, an escaped character (`\.`) for itself, `\s`
 *   for a space, any other escape (`\d`) for nothing;
 * - anchors and counts (`^`, `$`, `?`, `*`, `+`, `{1,3}`) stand for nothing: the character before
 *   a count is written once;
 * - of a pattern's ways of writing the line (`a|b`), the first.
 */
final class RegexPattern
{
    /** a piece of a pattern: a group (its head, and what it holds, groups balanced), a class, an escape, a count, a character */
    private const string PIECE = '/(?<group>\((?<head>\?P?<(?<named>[A-Za-z_]\w*)>|\?\'(?<quoted>[A-Za-z_]\w*)\''
        . '|\?:|\?[^)(]?[=!]?[a-zA-Z-]*:?|)'
        . '(?<inside>(?:[^()\\\\\[]|\\\\.|\[\^?\]?(?:[^\]\\\\]|\\\\.)*\]|(?&group))*)\))'
        . '|(?<class>\[\^?\]?(?:[^\]\\\\]|\\\\.)*\])'
        . '|(?<escape>\\\\.)'
        . '|(?<count>\{\d*,?\d*\}|[?*+])'
        . '|(?<char>.)/s';

    /** @var list<string|Placeholder> */
    private array $parts = [];

    /** @var list<int|string> */
    private array $groups = [];

    private string $text = '';

    /** the groups that capture so far: PCRE numbers them in the order they open */
    private int $number = 0;

    private function __construct()
    {
    }

    /**
     * The line a pattern stands for, and the match giving each placeholder's value: a group's name,
     * or its number.
     *
     * @return array{non-empty-list<string|Placeholder>, list<int|string>}
     */
    public static function read(string $pattern): array
    {
        $read = new self();
        // without its delimiters and its options
        $read->readPieces(substr(rtrim($pattern, 'imsxADSUXJu'), 1, -1));
        if ($read->text !== '' || $read->parts === []) {
            $read->parts[] = $read->text;
        }

        return [$read->parts, $read->groups];
    }

    private function readPieces(string $pattern): void
    {
        foreach (self::pieces($pattern) as $piece) {
            if ($piece['group'] !== null) {
                $this->readGroup($piece);
            } elseif ($piece['class'] !== null) {
                $this->text .= preg_match('/^\[(\]|[^^\\\\])/', $piece['class'], $first) === 1 ? $first[1] : '';
            } elseif ($piece['escape'] !== null) {
                $character = $piece['escape'][1];
                $this->text .= $character === 's' ? ' ' : (ctype_alnum($character) ? '' : $character);
            } elseif ($piece['char'] === '|') {
                // another way of writing the line: the first is enough
                return;
            } elseif (!in_array($piece['char'], [null, '^', '$'], true)) {
                // a character as it is; an anchor or a count stands for nothing
                $this->text .= $piece['char'];
            }
        }
    }

    /** @param array<int|string, ?string> $group */
    private function readGroup(array $group): void
    {
        $name = self::name($group);
        $inside = $group['inside'] ?? '';
        // PCRE numbers a group, then the groups inside it
        $next = $this->number + self::capturing([$group]);
        if (self::captures($group)) {
            if ($this->text !== '') {
                $this->parts[] = $this->text;
                $this->text = '';
            }
            $this->parts[] = new Placeholder($name ?? (string) ($this->number + 1));
            $this->groups[] = $name ?? $this->number + 1;
        } elseif ($group['head'] === '?:') {
            $this->readPieces(self::firstWay($inside));
        }
        $this->number = $next;
    }

    /**
     * How many groups capture among pieces of a pattern, and inside them.
     *
     * @param list<array<int|string, ?string>> $pieces
     */
    private static function capturing(array $pieces): int
    {
        $count = 0;
        foreach ($pieces as $piece) {
            if ($piece['group'] !== null) {
                $count += (self::captures($piece) ? 1 : 0) + self::capturing(self::pieces($piece['inside'] ?? ''));
            }
        }

        return $count;
    }

    /**
     * Whether a group captures: one with a name (`(?P<name>`, `(?<name>`, `(?'name'`), or with no
     * `?` after its `(`.
     *
     * @param array<int|string, ?string> $group
     */
    private static function captures(array $group): bool
    {
        return self::name($group) !== null || $group['head'] === '';
    }

    /** @param array<int|string, ?string> $group */
    private static function name(array $group): ?string
    {
        return $group['named'] ?? $group['quoted'];
    }

    /** A group's first way of writing it: up to its first `|` outside the groups inside it. */
    private static function firstWay(string $inside): string
    {
        $first = '';
        foreach (self::pieces($inside) as $piece) {
            if ($piece['char'] === '|') {
                break;
            }
            $first .= $piece[0];
        }

        return $first;
    }

    /** @return list<array<int|string, ?string>> */
    private static function pieces(string $pattern): array
    {
        preg_match_all(self::PIECE, $pattern, $pieces, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        return $pieces;
    }
}
