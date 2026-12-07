<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Message;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\UploadedFileInterface;
use Turnout\Http\Message\HttpFactory;

/** The request PHP received, read from its globals as a front controller reads it. */
final class FromGlobalsTest extends TestCase
{
    public function testAFormPostedOverHttps(): void
    {
        $request = HttpFactory::fromGlobals(
            server: [
                'REQUEST_METHOD' => 'POST',
                'REQUEST_URI' => '/users?page=2',
                'QUERY_STRING' => 'page=2',
                'SERVER_PROTOCOL' => 'HTTP/1.0',
                'HTTPS' => 'on',
                'HTTP_HOST' => 'example.com:8443',
                'HTTP_ACCEPT_LANGUAGE' => 'en',
                'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
                'CONTENT_LENGTH' => '10',
            ],
            query: ['page' => '2'],
            post: ['name' => 'ada'],
            cookies: ['session' => 'abc'],
            files: [],
        );

        self::assertSame(['POST', 'https://example.com:8443/users?page=2', '1.0'], [$request->getMethod(), (string) $request->getUri(), $request->getProtocolVersion()]);
        self::assertSame(['example.com:8443', 'en', 'application/x-www-form-urlencoded', '10'], [
            $request->getHeaderLine('Host'),
            $request->getHeaderLine('Accept-Language'),
            $request->getHeaderLine('Content-Type'),
            $request->getHeaderLine('Content-Length'),
        ]);
        self::assertSame([['name' => 'ada'], ['page' => '2'], ['session' => 'abc']], [$request->getParsedBody(), $request->getQueryParams(), $request->getCookieParams()]);
        self::assertSame('POST', $request->getServerParams()['REQUEST_METHOD'] ?? null);
    }

    public function testAJsonBodyIsNotParsed(): void
    {
        $request = HttpFactory::fromGlobals(server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/', 'HTTP_HOST' => 'localhost', 'CONTENT_TYPE' => 'application/json'], query: [], post: ['ignored' => 'yes'], cookies: [], files: []);

        self::assertNull($request->getParsedBody(), 'only a form is parsed; the application reads a JSON body itself');
        self::assertSame('http://localhost/', (string) $request->getUri());
    }

    public function testUploadedFilesKeepTheShapeOfTheForm(): void
    {
        $request = HttpFactory::fromGlobals(
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/', 'HTTP_HOST' => 'localhost', 'CONTENT_TYPE' => 'multipart/form-data; boundary=x'],
            query: [],
            post: [],
            cookies: [],
            files: [
                'avatar' => ['name' => 'ada.png', 'type' => 'image/png', 'tmp_name' => '/tmp/php1', 'error' => UPLOAD_ERR_OK, 'size' => 123],
                'photos' => [
                    'name' => ['one.jpg', 'two.jpg'],
                    'type' => ['image/jpeg', 'image/jpeg'],
                    'tmp_name' => ['/tmp/php2', '/tmp/php3'],
                    'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE],
                    'size' => [10, 0],
                ],
            ],
        );
        $files = $request->getUploadedFiles();

        self::assertInstanceOf(UploadedFileInterface::class, $files['avatar']);
        self::assertSame(['ada.png', 'image/png', 123], [$files['avatar']->getClientFilename(), $files['avatar']->getClientMediaType(), $files['avatar']->getSize()]);
        self::assertIsArray($files['photos']);
        self::assertCount(2, $files['photos']);
        self::assertInstanceOf(UploadedFileInterface::class, $files['photos'][1]);
        self::assertSame(['two.jpg', UPLOAD_ERR_NO_FILE], [$files['photos'][1]->getClientFilename(), $files['photos'][1]->getError()]);
    }
}
