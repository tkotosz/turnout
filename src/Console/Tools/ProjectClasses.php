<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

/**
 * A project's own classes, for `turnout shell`: those in the folders its `composer.json` maps to
 * namespaces (`autoload`, PSR-4; not `autoload-dev`). The shell imports them (`uses()`), so a
 * class is typed by its short name, and loads them when it starts (`warm()`), so `ls`, `doc`,
 * `show` and completion know them. A file is taken for a class when it declares one of its name;
 * any other file is left alone.
 */
final readonly class ProjectClasses
{
    /** @param array<string, list<string>> $folders each namespace (`App\`) → its folders */
    private function __construct(private array $folders)
    {
    }

    /** The namespaces the project's `composer.json` maps to folders; none without one. */
    public static function of(string $root): self
    {
        $composer = json_decode((string) @file_get_contents("$root/composer.json"), true);
        $mapped = is_array($composer) ? Fields::map(Fields::map($composer, 'autoload') ?? [], 'psr-4') ?? [] : [];
        $folders = [];
        foreach ($mapped as $namespace => $paths) {
            $paths = is_array($paths) ? $paths : [$paths];
            foreach ($paths as $path) {
                if (is_string($namespace) && $namespace !== '' && is_string($path)) {
                    $folders[$namespace][] = rtrim("$root/$path", '/');
                }
            }
        }

        return new self($folders);
    }

    /**
     * The `use` statements importing the classes, each by its short name: all but those whose short
     * name another class of the project has, or a class or interface of PHP's own (`DateTime`,
     * `Countable`), which are typed in full. '' when there are none.
     */
    public function uses(): string
    {
        $classes = [];
        foreach ($this->classes() as $class) {
            $classes[strtolower(basename(str_replace('\\', '/', $class)))][] = $class;
        }
        $uses = '';
        foreach ($classes as $short => $named) {
            // PHP's own are loaded always
            $php = class_exists($short, false) || interface_exists($short, false);
            if (count($named) === 1 && !$php) {
                $uses .= "use {$named[0]}; ";
            }
        }

        return rtrim($uses);
    }

    /** Loads the classes in the project's folders: how many were not loaded yet. */
    public function warm(): int
    {
        $before = self::declared();
        foreach ($this->classes() as $class) {
            try {
                // its file loaded, whatever it declares: a class, an interface, a trait, an enum
                class_exists($class);
            } catch (Throwable) {
                // a class that cannot be loaded (a parent not installed): not offered
            }
        }

        return self::declared() - $before;
    }

    /** @return list<string> the classes the folders hold */
    public function classes(): array
    {
        $classes = [];
        foreach ($this->folders as $namespace => $folders) {
            foreach ($folders as $folder) {
                if (!is_dir($folder)) {
                    continue;
                }
                $files = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS),
                );
                /** @var SplFileInfo $file */
                foreach ($files as $file) {
                    $name = $file->getBasename('.php');
                    if ($file->getExtension() === 'php' && self::declares((string) $file->getRealPath(), $name)) {
                        $relative = substr($file->getPath(), strlen($folder) + 1);
                        $classes[] = $namespace . ($relative === '' ? '' : str_replace('/', '\\', $relative) . '\\')
                            . $name;
                    }
                }
            }
        }
        sort($classes);

        return $classes;
    }

    /** Whether the file declares a class, an interface, a trait or an enum of the name. */
    private static function declares(string $file, string $name): bool
    {
        return preg_match(
            '/^\s*(?:(?:final|abstract|readonly)\s+)*(?:class|interface|trait|enum)\s+'
                . preg_quote($name, '/') . '\b/m',
            (string) file_get_contents($file),
        ) === 1;
    }

    private static function declared(): int
    {
        return count(get_declared_classes()) + count(get_declared_interfaces()) + count(get_declared_traits());
    }
}
