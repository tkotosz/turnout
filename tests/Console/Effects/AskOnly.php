<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Effects;

use Generator;
use Turnout\Console\Outcome;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\Effects;

/** A step that asks a question and reports nothing: no step of its command can be asked to stop. */
final readonly class AskOnly
{
    /** @return Generator<int, ConfirmDeletion, mixed, Outcome> */
    #[Effects]
    public function __invoke(DeleteInput $input): Generator
    {
        $sure = yield from Ask::for(new ConfirmDeletion([$input->names]));

        return Outcome::text($sure === true ? 'yes' : 'no');
    }
}
