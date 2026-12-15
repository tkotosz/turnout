<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use Turnout\Console\Tools\ProjectClasses;

/** The classes of a project's own namespaces, which `turnout shell` imports and loads. */
final class ProjectClassesTest extends TestCase
{
    private string $project;

    private string $namespace;

    protected function setUp(): void
    {
        $this->namespace = 'Shelled' . bin2hex(random_bytes(4));
        $this->project = sys_get_temp_dir() . "/turnout-classes-$this->namespace";
        foreach (['src/Domain/Deep', 'src/Other', 'lib', 'legacy', 'tests'] as $folder) {
            mkdir("$this->project/$folder", recursive: true);
        }
        file_put_contents("$this->project/composer.json", (string) json_encode([
            'autoload' => ['psr-4' => [
                "$this->namespace\\" => 'src/',
                "$this->namespace\\Lib\\" => ['missing/', 'lib/'],
                // the global namespace, and a path that is not one: left alone
                '' => 'legacy/',
                "$this->namespace\\Odd\\" => 3,
            ]],
            'autoload-dev' => ['psr-4' => ["$this->namespace\\Tests\\" => 'tests/']],
        ]));
        $this->write('src/Domain/Visitor.php', 'Domain', 'final readonly class Visitor {}');
        $this->write('src/Domain/Name.php', 'Domain', 'interface Name {}');
        $this->write('src/Domain/Deep/Down.php', 'Domain\\Deep', 'final class Down {}');
        $this->write('src/Domain/Countable.php', 'Domain', 'interface Countable {}');
        $this->write('src/Domain/Misnamed.php', 'Domain', 'final class Elsewhere {}');
        $this->write('legacy/Old.php', 'Legacy', 'final class Old {}');
        $this->write('src/Other/Name.php', 'Other', 'enum Name {}');
        $this->write('src/Other/DateTime.php', 'Other', 'abstract class DateTime {}');
        $this->write('src/Other/helpers.php', 'Other', 'function helper(): void {}');
        $this->write('src/Other/Notes.txt', 'Other', 'class Notes {}');
        $this->write('lib/Clock.php', 'Lib', 'trait Clock {}');
        $this->write('tests/VisitorTest.php', 'Tests', 'final class VisitorTest {}');
    }

    protected function tearDown(): void
    {
        foreach (glob("$this->project/{,*/,*/*/,*/*/*/}*.*", GLOB_BRACE) ?: [] as $file) {
            unlink($file);
        }
        foreach (['src/Domain/Deep', 'src/Domain', 'src/Other', 'src', 'lib', 'legacy', 'tests', ''] as $folder) {
            rmdir("$this->project/$folder");
        }
    }

    public function testTheClassesOfTheNamespacesComposerJsonMapsToFolders(): void
    {
        self::assertSame(
            [
                "$this->namespace\\Domain\\Countable",
                "$this->namespace\\Domain\\Deep\\Down",
                "$this->namespace\\Domain\\Name",
                "$this->namespace\\Domain\\Visitor",
                "$this->namespace\\Lib\\Clock",
                "$this->namespace\\Other\\DateTime",
                "$this->namespace\\Other\\Name",
            ],
            ProjectClasses::of($this->project)->classes(),
            'a file declaring no class of its name left out; the tests\' namespaces too',
        );
    }

    public function testEachImportedByItsShortNameButThoseTwoClassesHaveOrPhpHas(): void
    {
        self::assertSame(
            "use $this->namespace\\Domain\\Deep\\Down; use $this->namespace\\Domain\\Visitor; "
            . "use $this->namespace\\Lib\\Clock;",
            ProjectClasses::of($this->project)->uses(),
        );
    }

    public function testNoneWithoutComposerJson(): void
    {
        $classes = ProjectClasses::of("$this->project/src");

        self::assertSame([], $classes->classes());
        self::assertSame('', $classes->uses());
    }

    public function testLoadedWhenWarmedTheOnesThatCannotBeLeftOut(): void
    {
        $this->write('src/Domain/Broken.php', 'Domain', 'final class Broken extends NotThere {}');
        $autoload = function (string $class): void {
            $prefix = "$this->namespace\\";
            if (str_starts_with($class, $prefix)) {
                $path = str_replace('\\', '/', substr($class, strlen($prefix)));
                $file = str_starts_with($path, 'Lib/') ? 'lib/' . substr($path, 4) : "src/$path";
                if (is_file("$this->project/$file.php")) {
                    require "$this->project/$file.php";
                }
            }
        };
        spl_autoload_register($autoload);
        try {
            $classes = ProjectClasses::of($this->project);

            self::assertSame(7, $classes->warm(), 'all but Broken');
            self::assertTrue(class_exists("$this->namespace\\Domain\\Visitor", false));
            self::assertSame(0, $classes->warm(), 'loaded already');
        } finally {
            spl_autoload_unregister($autoload);
        }
    }

    /** A file of the project, in a namespace under the project's. */
    private function write(string $file, string $namespace, string $code): void
    {
        file_put_contents("$this->project/$file", "<?php\n\nnamespace $this->namespace\\$namespace;\n\n$code\n");
    }
}
