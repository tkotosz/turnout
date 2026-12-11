<?php

declare(strict_types=1);

namespace Turnout\Tests\Docs;

/**
 * The code of the documentation: every ```php block of README.md and docs/*.md, written as files
 * (each in a namespace of its own) to var/docs/, with the output a ```text block right after it
 * shows. A block right after `<!-- file: docs/example/… -->` is a copy of that file of the example
 * application (README.md can't include it, as the pages do): it is compared with the file, not run.
 */
final class Snippets
{
    public const string FOLDER = 'var/docs';

    /** @return list<array{name: string, page: string, copyOf: ?string, code: string, output: ?string}> */
    public static function all(): array
    {
        $root = dirname(__DIR__, 2);
        $snippets = [];
        foreach ([$root . '/README.md', ...glob($root . '/docs/*.md') ?: []] as $page) {
            preg_match_all(
                '/(?:<!-- file: (\S+) -->\n)?```php\n(.*?)```(?:\s*```text\n(.*?)```)?/s',
                (string) file_get_contents($page),
                $found,
                PREG_SET_ORDER,
            );
            foreach ($found as $index => $block) {
                $snippets[] = [
                    'name' => basename($page, '.md') . '-' . ($index + 1),
                    'page' => $page,
                    'copyOf' => $block[1] !== '' ? $block[1] : null,
                    'code' => $block[2],
                    'output' => isset($block[3]) && $block[3] !== '' ? $block[3] : null,
                ];
            }
        }

        return $snippets;
    }

    /**
     * Writes into README.md each file it holds a copy of, as the file is now (`composer docs:sync`).
     *
     * @return list<string> the files whose copies changed
     */
    public static function syncCopies(): array
    {
        $root = dirname(__DIR__, 2);
        $readme = (string) file_get_contents("$root/README.md");
        $changed = [];
        $synced = preg_replace_callback(
            '/(<!-- file: (\S+) -->\n```php\n)(.*?)(```)/s',
            static function (array $block) use ($root, &$changed): string {
                $file = (string) file_get_contents("$root/$block[2]");
                if ($file !== $block[3]) {
                    $changed[] = $block[2];
                }

                return $block[1] . $file . $block[4];
            },
            $readme,
        );
        file_put_contents("$root/README.md", (string) $synced);

        return $changed;
    }

    /** Writes every snippet as a file, in a namespace of its own (blocks analysed together must not clash). */
    public static function write(): void
    {
        $folder = dirname(__DIR__, 2) . '/' . self::FOLDER;
        if (!is_dir($folder)) {
            mkdir($folder, 0o777, true);
        }
        array_map(unlink(...), glob("$folder/*.php") ?: []);
        foreach (self::all() as $snippet) {
            if ($snippet['copyOf'] !== null) {
                continue;
            }
            $namespace = 'Docs\\' . str_replace(['-', '.'], '_', ucfirst($snippet['name']));
            $code = str_contains($snippet['code'], "\nnamespace ")
                ? $snippet['code']
                : (string) preg_replace(
                    '/^(<\?php\n(?:\s*declare\(strict_types=1\);\n)?)/',
                    "$1\nnamespace $namespace;\n",
                    $snippet['code'],
                    1,
                );
            file_put_contents("$folder/{$snippet['name']}.php", $code);
        }
    }
}
