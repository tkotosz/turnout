<?php

declare(strict_types=1);

use Example\Domain\Users;
use Example\Presentation\Http\Auth\Member;
use Example\Presentation\Http\Auth\MemberByToken;
use Example\Infrastructure\InMemoryUsers;
use Example\Presentation\Cli\Cli;
use Example\Presentation\Http\Api;
use Turnout\Application;
use Turnout\Console\Commands;
use Turnout\Http\Auth\InMemorySessions;
use Turnout\Http\Auth\SessionCookie;
use Turnout\Http\Auth\Sessions;

// What autowiring can't handle: every other class is created from its constructor.
return [
    // the application the kernel runs, and the console commands vendor/bin/turnout lists
    Application::class => Api::class,
    Commands::class => Cli::class,

    // where users are kept: in memory here; an application keeps them in a database
    Users::class => InMemoryUsers::class,

    // the API tokens and whose they are: an application keeps a hash of each, in a database
    MemberByToken::class => static fn (): MemberByToken => new MemberByToken(['t-ada' => new Member('ada', [7])]),

    // the sessions of signed-in browsers, and the cookie carrying a session's id
    Sessions::class => InMemorySessions::class,
    SessionCookie::class => static fn (): SessionCookie => SessionCookie::named('session'),
];
