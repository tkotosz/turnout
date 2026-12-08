<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Input;

use CuyZ\Valinor\Mapper\Http\FromQuery;

/** What a sign-up sends: mapped from a route parameter, the query and the body. */
final readonly class SignUp
{
    /**
     * @param non-empty-string $email
     * @param int<1, 120> $age
     * @param list<Row> $rows
     */
    public function __construct(
        public int $team,
        public string $email,
        public string $password,
        public int $age,
        public array $rows = [],
        #[FromQuery] public bool $notify = false,
    ) {
    }
}
