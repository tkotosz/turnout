<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Message;

use Http\Psr7Test\RequestIntegrationTest;
use Http\Psr7Test\ServerRequestIntegrationTest;
use Turnout\Http\Message\Request;
use Turnout\Http\Message\ServerRequest;

/** The PSR-7 conformance tests (php-http/psr7-integration-tests) on Turnout's messages; URIs, streams and uploaded files from its factory (phpunit.xml.dist). */
final class ServerRequestConformanceTest extends ServerRequestIntegrationTest
{
    public function createSubject(): ServerRequest
    {
        return new ServerRequest('GET', '/', serverParams: $_SERVER);
    }
}
