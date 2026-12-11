<?php

declare(strict_types=1);

namespace Example\Tests\Ports\Http;

use Example\Application\ImportUsers\Data\Import;
use Example\Application\ImportUsers\Data\Row;
use Example\Application\ImportUsers\ImportUsers;
use Example\Domain\NameTaken;
use Example\Domain\User;
use Example\Presentation\Http\ImportUsers\ImportUsersEndpoint;
use Example\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** The endpoint on its own: a JSON list read row by row, each answer. */
final class ImportUsersEndpointTest extends TestCase
{
    public function testEachRowIsReadIntoTheImport(): void
    {
        $importUsers = StandIn::giving([new User('ada', 'ada@example.com'), new User('alan', 'alan@example.org')]);

        $answer = self::send(Requests::json('/users/import', [
            ['name' => 'ada', 'email' => 'ada@example.com'],
            ['name' => 'alan', 'email' => 'alan@example.org'],
        ]), $importUsers);

        self::assertEquals(
            new Import([new Row('ada', 'ada@example.com'), new Row('alan', 'alan@example.org')]),
            $importUsers->received(),
        );
        self::assertSame(['imported' => ['ada', 'alan']], Responses::json($answer));
    }

    public function testAProblemIsByItsRow(): void
    {
        $answer = self::send(Requests::json('/users/import', [
            ['name' => 'ada', 'email' => 'ada@example.com'],
            ['name' => 'alan', 'email' => ''],
        ]), StandIn::giving([]));

        self::assertSame(422, Responses::status($answer));
        self::assertSame(
            ['1.email' => 'The value given is not a valid non-empty string.'],
            Responses::problem($answer)['errors'],
        );
    }

    public function testANameTakenIs409(): void
    {
        $answer = self::send(
            Requests::json('/users/import', [['name' => 'ada', 'email' => 'ada@example.com']]),
            StandIn::giving(new NameTaken('ada')),
        );

        self::assertSame(409, Responses::status($answer));
    }

    private static function send(ServerRequestInterface $request, StandIn $importUsers): mixed
    {
        return TestContainer::create()->get(Pipelines::class)
            ->with([ImportUsers::class => $importUsers])
            ->run(ImportUsersEndpoint::class, $request);
    }
}
