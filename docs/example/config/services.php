<?php

declare(strict_types=1);

use Example\Domain\ApiTokens;
use Example\Domain\Note;
use Example\Domain\Notes;
use Example\Domain\Order;
use Example\Domain\Orders;
use Example\Domain\Passwords;
use Example\Domain\Team;
use Example\Domain\Teams;
use Example\Domain\Users;
use Example\Infrastructure\InMemoryApiTokens;
use Example\Infrastructure\InMemoryNotes;
use Example\Infrastructure\InMemoryOrders;
use Example\Infrastructure\InMemoryPasswords;
use Example\Infrastructure\InMemoryTeams;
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

    // the rest kept in memory too, with a little to begin with: an application keeps them in a
    // database, and its passwords and API tokens as hashes, as these adapters do
    Orders::class => static fn (): Orders => new InMemoryOrders([
        new Order(7, 'ada', 'tea, 2 boxes'),
        new Order(8, 'alan', 'milk'),
    ]),
    Teams::class => static fn (): Teams => new InMemoryTeams([new Team(7)]),
    Passwords::class => static fn (): Passwords => InMemoryPasswords::of(['ada' => 'correct horse']),
    ApiTokens::class => static fn (): ApiTokens => InMemoryApiTokens::of(['t-ada' => 'ada']),
    Notes::class => static fn (): Notes => new InMemoryNotes([new Note(7, 'Buy tea.', '2026-12-11 10:00:00')]),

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
