<?php

declare(strict_types=1);

use Example\Domain\Users;
use Example\Presentation\Http\Auth\Member;
use Example\Presentation\Http\Auth\MemberByToken;
use Example\Infrastructure\InMemoryUsers;
use Example\Presentation\Cli\Cli;
use Example\Presentation\Http\Api;
use Turnout\Application;
use Tkotosz\Container\Container;
use Turnout\Console\Commands;
use Turnout\Environment;
use Turnout\Http\Auth\InMemorySessions;
use Turnout\Http\Auth\SessionCookie;
use Turnout\Http\Auth\Sessions;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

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

    // the runs kept, to replay in the viewer (vendor/bin/turnout view): in development (APP_ENV=dev)
    // every run, with its values, secrets masked; elsewhere the failed runs only, without values.
    // At most 200 a pipeline, the oldest removed first; files given relative to the project
    Traces::class => static fn (Container $c): Traces => $c->get(Environment::class)->isDevelopment()
        ? new Traces(dirname(__DIR__) . '/var/traces', Keep::Every, values: true, root: dirname(__DIR__))
        : new Traces(dirname(__DIR__) . '/var/traces', Keep::Failures, root: dirname(__DIR__)),
];
