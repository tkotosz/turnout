<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

/** One of the two users a comparison names: `/compare/<first>/<second>`. */
final readonly class FindCompared
{
    /** @param 0|1 $which the first or the second */
    public function __construct(private Users $users, private int $which)
    {
    }

    public function __invoke(Request $request): User|UserNotFound
    {
        $names = explode('/', substr($request->path, strlen('/compare/')));

        return $this->users->find($names[$this->which] ?? '');
    }
}
