<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Effects;

use Generator;
use Turnout\Console\Outcome;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Progress;

final readonly class Delete
{
    /** @return Generator<int, ConfirmDeletion|Progress, mixed, Outcome|NotConfirmed> */
    #[Effects]
    public function __invoke(DeleteInput $input): Generator
    {
        $names = explode(',', $input->names);
        $sure = yield from Ask::for(new ConfirmDeletion($names));
        if ($sure !== true) {
            return new NotConfirmed();
        }
        foreach ($names as $i => $name) {
            yield new Progress($i + 1, count($names), 'Deleting');
        }

        return Outcome::success('Deleted ' . implode(', ', $names));
    }
}
