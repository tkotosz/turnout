<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Message;

use Http\Psr7Test\StreamIntegrationTest;
use Psr\Http\Message\StreamInterface;
use Turnout\Http\Message\Stream;

/** The PSR-7 conformance tests (php-http/psr7-integration-tests) on Turnout's messages; URIs, streams and uploaded files from its factory (phpunit.xml.dist). */
final class StreamConformanceTest extends StreamIntegrationTest
{
    /** @param StreamInterface|resource|string $data */
    public function createStream($data): StreamInterface
    {
        if ($data instanceof StreamInterface) {
            return $data;
        }

        return is_resource($data) ? new Stream($data) : Stream::of((string) $data);
    }
}
