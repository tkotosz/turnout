<?php

declare(strict_types=1);

namespace Turnout\Console\Tools\Scratchpad;

use InvalidArgumentException;
use RuntimeException;
use Turnout\Viewer\ScratchPiece;
use Turnout\Viewer\Server;

/**
 * The pieces of code the viewer's scratchpad keeps, a file each in a folder (`var/scratch/<name>.php`,
 * the code after `<?php`, so an editor shows it as PHP): the newest kept, the older ones removed.
 * A piece's name is the viewer's (`Server::PIECE_NAME`): letters, digits, `.`, `_` and `-`.
 */
final readonly class ScratchPieces
{
    /** how many pieces are kept: the newest */
    public const int KEPT = 50;

    private const string OPENING = "<?php\n\n";

    /**
     * @param string $folder where the pieces are kept
     * @param int $kept how many pieces are kept
     */
    public function __construct(private string $folder, private int $kept = self::KEPT)
    {
    }

    /**
     * The pieces kept, the one saved last first (of two saved in the same second, by name).
     *
     * @return list<ScratchPiece>
     */
    public function saved(): array
    {
        clearstatcache();
        $pieces = [];
        foreach (glob("$this->folder/*.php") ?: [] as $file) {
            $name = basename($file, '.php');
            $saved = filemtime($file);
            if (self::named($name) && $saved !== false) {
                $pieces[] = new ScratchPiece($name, $saved);
            }
        }
        usort(
            $pieces,
            static fn (ScratchPiece $a, ScratchPiece $b): int => [$b->saved, $a->name] <=> [$a->saved, $b->name],
        );

        return $pieces;
    }

    /** The code of the piece kept under a name; null when there is none. */
    public function load(string $name): ?string
    {
        $file = "$this->folder/$name.php";
        if (!self::named($name) || !is_file($file)) {
            return null;
        }
        $code = (string) file_get_contents($file);

        // as it was saved; edited in an editor, after its opening tag
        return str_starts_with($code, self::OPENING)
            ? substr($code, strlen(self::OPENING))
            : (string) preg_replace('/^<\?php\s*/', '', $code);
    }

    /**
     * Keeps a piece of code under a name, replacing the one kept under it before; the oldest
     * removed past the number kept.
     *
     * @throws InvalidArgumentException when the name is not one a piece can have
     * @throws RuntimeException when the piece can't be written
     */
    public function save(string $name, string $code): void
    {
        if (!self::named($name)) {
            throw new InvalidArgumentException("Not a name for a piece of code: \"$name\"");
        }
        $written = (is_dir($this->folder) || @mkdir($this->folder, 0o777, true))
            && @file_put_contents("$this->folder/$name.php", self::OPENING . $code) !== false;
        if (!$written) {
            throw new RuntimeException("Can't keep the piece of code in $this->folder/$name.php");
        }
        foreach (array_slice($this->saved(), $this->kept) as $old) {
            @unlink("$this->folder/$old->name.php");
        }
    }

    private static function named(string $name): bool
    {
        return preg_match(Server::PIECE_NAME, $name) === 1;
    }
}
