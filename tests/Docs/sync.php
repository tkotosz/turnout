<?php

declare(strict_types=1);

// composer docs:sync: README.md's copies of the example application's files, made as the files are.

use Turnout\Tests\Docs\Snippets;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$changed = Snippets::syncCopies();
echo $changed === []
    ? "README.md's copies are as their files.\n"
    : 'Copied into README.md: ' . implode(', ', $changed) . "\n";
