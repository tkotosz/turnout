<?php

declare(strict_types=1);

namespace Turnout\Tests\Http;

use Generator;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Http\Respond;

/** Responses to save, files sent as they are read, bodies written as they come, responses clients may keep. */
final class RespondTest extends TestCase
{
    public function testADownloadIsSavedUnderItsNameAnASCIIOneBesideAUTF8One(): void
    {
        $respond = new Respond();
        $csv = $respond->download("name\nada\n", 'users.csv', 'text/csv');
        self::assertSame(
            [200, 'text/csv', 'attachment; filename="users.csv"', "name\nada\n"],
            [
                $csv->getStatusCode(),
                $csv->getHeaderLine('Content-Type'),
                $csv->getHeaderLine('Content-Disposition'),
                (string) $csv->getBody(),
            ],
        );
        self::assertSame(
            'attachment; filename="r_sum_.pdf"; filename*=UTF-8\'\'r%C3%A9sum%C3%A9.pdf',
            $respond->download('…', 'résumé.pdf', 'application/pdf')->getHeaderLine('Content-Disposition'),
        );
        self::assertStringStartsWith(
            'attachment; filename="a_b_.txt"; filename*=',
            $respond->download('x', 'a"b\\.txt')->getHeaderLine('Content-Disposition'),
            'quotes and backslashes made safe in the ASCII name',
        );
    }

    public function testAFileIsSentAsItIsReadShownOrDownloaded(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'turnout-respond-');
        file_put_contents($path, str_repeat('x', 10000));
        try {
            $shown = new Respond()->file($path, 'text/plain');
            $saved = new Respond()->file($path, 'text/plain', 'x.txt');

            self::assertSame(
                [200, '10000', '', 10000],
                [
                    $shown->getStatusCode(),
                    $shown->getHeaderLine('Content-Length'),
                    $shown->getHeaderLine('Content-Disposition'),
                    strlen((string) $shown->getBody()),
                ],
            );
            self::assertSame('attachment; filename="x.txt"', $saved->getHeaderLine('Content-Disposition'));
        } finally {
            unlink($path);
        }
        $this->expectException(RuntimeException::class);
        new Respond()->file('/nowhere/at/all', 'text/plain');
    }

    public function testAFolderIsNoFileToSend(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No file to send at ' . sys_get_temp_dir());

        new Respond()->file(sys_get_temp_dir(), 'text/plain');
    }

    public function testAStreamedBodyIsMadeAsItIsRead(): void
    {
        $made = [];
        $rows = (static function () use (&$made): Generator {
            foreach (['name', 'ada', 'alan'] as $row) {
                $made[] = $row;
                yield "$row\n";
            }
        })();
        $response = new Respond()->stream(200, $rows, 'text/csv');
        $body = $response->getBody();

        self::assertSame(
            [[], null, false],
            [$made, $body->getSize(), $body->isSeekable()],
            'nothing made before it is read',
        );
        self::assertSame('na', $body->read(2));
        self::assertSame(['name'], $made, 'made as far as it was read');
        self::assertSame("me\nada\nalan\n", $body->getContents());
        self::assertTrue($body->eof());
    }

    public function testACachedResponseHasAnETagFromItsBodyAndSaysHowLongToKeepIt(): void
    {
        $respond = new Respond();
        $user = $respond->cached($respond->json(200, ['name' => 'ada']));
        $again = $respond->cached($respond->json(200, ['name' => 'ada']));
        $other = $respond->cached($respond->json(200, ['name' => 'alan']), 60, private: false);

        self::assertMatchesRegularExpression('/^"[0-9a-f]{32}"$/', $user->getHeaderLine('ETag'));
        self::assertSame($user->getHeaderLine('ETag'), $again->getHeaderLine('ETag'), 'the same body, the same ETag');
        self::assertNotSame($user->getHeaderLine('ETag'), $other->getHeaderLine('ETag'));
        self::assertSame(
            ['private, no-cache', 'public, max-age=60'],
            [$user->getHeaderLine('Cache-Control'), $other->getHeaderLine('Cache-Control')],
        );
        self::assertSame('{"name":"ada"}', $user->getBody()->getContents(), 'the body still all there, from its start');
        $read = $respond->json(200, ['name' => 'ada']);
        $read->getBody()->getContents();
        self::assertSame(
            $user->getHeaderLine('ETag'),
            $respond->cached($read)->getHeaderLine('ETag'),
            'a body read already: its hash all the same',
        );
        self::assertSame(
            '',
            $respond->cached($respond->stream(200, ['a'], 'text/plain'))->getHeaderLine('ETag'),
            'a streamed body: no hash',
        );
    }
}
