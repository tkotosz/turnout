<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Message;

use Http\Psr7Test\UriIntegrationTest;
use Turnout\Http\Message\Uri;

/** The PSR-7 conformance tests (php-http/psr7-integration-tests) on Turnout's messages; URIs, streams and uploaded files from its factory (phpunit.xml.dist). */
final class UriConformanceTest extends UriIntegrationTest
{
    public function createUri($uri): Uri
    {
        return new Uri($uri);
    }
}
