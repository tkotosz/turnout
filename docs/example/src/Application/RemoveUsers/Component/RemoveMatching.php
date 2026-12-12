<?php

declare(strict_types=1);

namespace Example\Application\RemoveUsers\Component;

use Example\Application\RemoveUsers\Data\ConfirmRemoval;
use Example\Application\RemoveUsers\Data\Prefix;
use Example\Application\RemoveUsers\Data\Removed;
use Example\Application\RemoveUsers\Error\NotConfirmed;
use Example\Domain\User;
use Example\Domain\Users;
use Generator;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Progress;

/**
 * Finds the users whose name starts with the prefix, asks to confirm removing exactly them, then
 * removes them one by one, reporting how far it is. Not confirmed: nothing removed.
 */
final readonly class RemoveMatching
{
    public function __construct(private Users $users)
    {
    }

    /** @return Generator<int, ConfirmRemoval|Progress, mixed, Removed|NotConfirmed> */
    #[Effects]
    public function __invoke(Prefix $prefix): Generator
    {
        $matching = array_filter(
            $this->users->all(),
            static fn (User $user): bool => str_starts_with($user->name, $prefix->prefix),
        );
        $names = array_values(array_map(static fn (User $user): string => $user->name, $matching));
        if ($names === []) {
            return new Removed([]);
        }
        $confirmed = yield from Ask::for(new ConfirmRemoval($names));
        if ($confirmed !== true) {
            return new NotConfirmed($names);
        }
        foreach ($names as $i => $name) {
            $this->users->remove($name);
            yield new Progress($i + 1, count($names), 'Removing users');
        }

        return new Removed($names);
    }
}
