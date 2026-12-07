<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Message;

use Http\Psr7Test\RequestIntegrationTest;
use Turnout\Http\Message\Request;

/** The PSR-7 conformance tests (php-http/psr7-integration-tests) on Turnout's messages; URIs, streams and uploaded files from its factory (phpunit.xml.dist). */
final class RequestConformanceTest extends RequestIntegrationTest
{
    public function createSubject(): Request
    {
        return new Request('GET', '/');
    }
}
