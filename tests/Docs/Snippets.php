<?php

declare(strict_types=1);

namespace Turnout\Tests\Docs;

/**
 * The code of the documentation: every ```php block of README.md and docs/*.md, written as files
 * (each in a namespace of its own) to var/docs/, with the output a ```text block right after it
 * shows.
 */
final class Snippets
{
    public const string FOLDER = 'var/docs';

    /** @return list<array{name: string, page: string, code: string, output: ?string}> */
    public static function all(): array
    {
        $root = dirname(__DIR__, 2);
        $snippets = [];
        foreach ([$root . '/README.md', ...glob($root . '/docs/*.md') ?: []] as $page) {
            preg_match_all(
                '/```php\n(.*?)```(?:\s*```text\n(.*?)```)?/s',
                (string) file_get_contents($page),
                $found,
                PREG_SET_ORDER,
            );
            foreach ($found as $index => $block) {
                $snippets[] = [
                    'name' => basename($page, '.md') . '-' . ($index + 1),
                    'page' => $page,
                    'code' => $block[1],
                    'output' => isset($block[2]) && $block[2] !== '' ? $block[2] : null,
                ];
            }
        }

        return $snippets;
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
