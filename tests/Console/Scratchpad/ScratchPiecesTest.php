<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Scratchpad;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Turnout\Console\Tools\Scratchpad\ScratchPieces;
use Turnout\Viewer\ScratchPiece;

/** The pieces of code the scratchpad keeps, a file each. */
final class ScratchPiecesTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/turnout-pieces-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob("$this->folder/*") ?: []);
        @rmdir($this->folder);
    }

    public function testAPieceIsKeptAsAPhpFileAndLoadedAsItWasSaved(): void
    {
        $pieces = new ScratchPieces($this->folder);

        $pieces->save('visit', "run(Visit::class, new Visitor('ada'))");

        self::assertSame(
            "<?php\n\nrun(Visit::class, new Visitor('ada'))",
            file_get_contents("$this->folder/visit.php"),
        );
        self::assertSame("run(Visit::class, new Visitor('ada'))", $pieces->load('visit'));
        self::assertNull($pieces->load('nothing'));
    }

    public function testSavedAgainItReplacesTheOneKeptBefore(): void
    {
        $pieces = new ScratchPieces($this->folder);

        $pieces->save('visit', '1');
        $pieces->save('visit', '2');

        self::assertSame('2', $pieces->load('visit'));
        self::assertCount(1, $pieces->saved());
    }

    public function testThePieceSavedLastComesFirst(): void
    {
        $pieces = new ScratchPieces($this->folder);
        $pieces->save('older', '1');
        $pieces->save('newer', '2');
        $pieces->save('same-second', '3');
        touch("$this->folder/older.php", 1_000);
        touch("$this->folder/newer.php", 3_000);
        touch("$this->folder/same-second.php", 3_000);

        self::assertEquals(
            [
                new ScratchPiece('newer', 3_000),
                new ScratchPiece('same-second', 3_000),
                new ScratchPiece('older', 1_000),
            ],
            $pieces->saved(),
            'of two saved in the same second, by name',
        );
    }

    public function testTheOldestAreRemovedPastTheNumberKept(): void
    {
        $pieces = new ScratchPieces($this->folder, 2);
        $pieces->save('first', '1');
        touch("$this->folder/first.php", 1_000);
        $pieces->save('second', '2');
        touch("$this->folder/second.php", 2_000);

        $pieces->save('third', '3');

        self::assertSame(['third', 'second'], array_column($pieces->saved(), 'name'));
        self::assertFileDoesNotExist("$this->folder/first.php");
    }

    public function testAPieceEditedInAnEditorIsLoadedAfterItsOpeningTag(): void
    {
        $pieces = new ScratchPieces($this->folder);
        $pieces->save('visit', '1');

        file_put_contents("$this->folder/visit.php", "<?php\ndeclare(strict_types=1);\n");

        self::assertSame("declare(strict_types=1);\n", $pieces->load('visit'));
    }

    public function testOnlyFilesNamedAsPiecesAreListedOrLoaded(): void
    {
        $pieces = new ScratchPieces($this->folder);
        $pieces->save('visit.v2', '1');
        file_put_contents("$this->folder/.hidden.php", '<?php 2');
        file_put_contents("$this->folder/notes.txt", '3');

        self::assertSame(['visit.v2'], array_column($pieces->saved(), 'name'));
        self::assertSame('1', $pieces->load('visit.v2'));
        self::assertNull($pieces->load('.hidden'));
        self::assertNull($pieces->load('../visit'));
    }

    public function testANameThatIsNotAPiecesIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ScratchPieces($this->folder)->save('../outside', '1');
    }
}
