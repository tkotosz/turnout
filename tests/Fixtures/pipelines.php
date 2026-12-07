<?php

declare(strict_types=1);

// The pipelines a test serves and exports: what an application's pipelines.php returns.

use Turnout\Pipeline\Pipeline;
use Turnout\Tests\Long;
use Turnout\Tests\Word;

require __DIR__ . '/../../vendor/autoload.php';

return [
    'Check' => Pipeline::for(Word::class, 'Check')
        ->pipe(static fn (Word $w): string|Long => strlen($w->value) > 10 ? new Long() : $w->value)
        ->pipeError(static fn (Long $e): string => 'too long'),
];
