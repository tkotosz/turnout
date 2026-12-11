<?php

declare(strict_types=1);

namespace Example\Application\ImportUsers\Component;

use Example\Application\ImportUsers\Data\Import;
use Example\Domain\NameTaken;
use Example\Domain\User;
use Example\Domain\Users;

/** Keeps the users in their order; a name taken stops the import there, the users before it kept. */
final readonly class AddAll
{
    public function __construct(private Users $users)
    {
    }

    /** @return list<User>|NameTaken */
    public function __invoke(Import $import): array|NameTaken
    {
        $added = [];
        foreach ($import->rows as $row) {
            $user = $this->users->add(new User($row->name, $row->email));
            if ($user instanceof NameTaken) {
                return $user;
            }
            $added[] = $user;
        }

        return $added;
    }
}
