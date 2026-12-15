<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Shell\App;

use Generator;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Progress;

/** Someone's visits forgotten, once it is sure: what was done. */
final readonly class ForgetVisits
{
    public function __construct(private Visits $visits)
    {
    }

    /** @return Generator<int, SureToForget|Progress, mixed, string> */
    #[Effects]
    public function __invoke(Visitor $visitor): Generator
    {
        $sure = yield from Ask::for(new SureToForget($visitor->name));
        if ($sure !== true) {
            return "kept {$visitor->name}";
        }
        yield new Progress(1, 1, 'Forgetting');
        $this->visits->forget($visitor->name);

        return "forgot {$visitor->name}";
    }
}
