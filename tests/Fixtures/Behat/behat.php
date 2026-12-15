<?php

declare(strict_types=1);

use Behat\Config\Config;
use Behat\Config\Profile;
use Behat\Config\Suite;
use Turnout\Tests\Fixtures\Behat\ExampleContext;
use Turnout\Tests\Fixtures\Behat\MemberContext;
use Turnout\Tests\Fixtures\Behat\TestContainer;
use Turnout\Tests\Fixtures\Behat\VisitContext;

return new Config()->withProfile(
    new Profile('default')->withSuite(
        new Suite('visits', [
            'services' => TestContainer::class . '::create',
            'autowire' => true,
        ])->withContexts(ExampleContext::class, VisitContext::class),
    )->withSuite(
        new Suite('members', [
            'services' => TestContainer::class . '::create',
            'autowire' => true,
        ])->withContexts(MemberContext::class),
    ),
);
