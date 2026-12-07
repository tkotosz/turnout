<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Message;

use Http\Psr7Test\ResponseIntegrationTest;
use Turnout\Http\Message\Response;

/** The PSR-7 conformance tests (php-http/psr7-integration-tests) on Turnout's messages; URIs, streams and uploaded files from its factory (phpunit.xml.dist). */
final class ResponseConformanceTest extends ResponseIntegrationTest
{
    public function createSubject(): Response
    {
        return new Response();
    }
}
