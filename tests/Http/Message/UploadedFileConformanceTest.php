<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Message;

use Http\Psr7Test\UploadedFileIntegrationTest;
use Turnout\Http\Message\Stream;
use Turnout\Http\Message\UploadedFile;

/** The PSR-7 conformance tests (php-http/psr7-integration-tests) on Turnout's messages; URIs, streams and uploaded files from its factory (phpunit.xml.dist). */
final class UploadedFileConformanceTest extends UploadedFileIntegrationTest
{
    public function createSubject(): UploadedFile
    {
        return new UploadedFile(Stream::of('writing to tempfile'), 19);
    }
}
