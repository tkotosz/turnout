<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use stdClass;
use Throwable;
use Turnout\Console\Tools\ProjectDocuments;
use Turnout\Viewer\Document;

final class ProjectDocumentsTest extends TestCase
{
    private const string PIPELINES = __DIR__ . '/../Fixtures/pipelines.php';
    private const string PROJECT = __DIR__ . '/../Fixtures/Project';

    private string $traces;

    protected function setUp(): void
    {
        $this->traces = sys_get_temp_dir() . '/turnout-documents-' . bin2hex(random_bytes(4));
        mkdir("$this->traces/check", recursive: true);
        file_put_contents("$this->traces/check/run.json", '{"format":"turnout.trace/1"}');
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob("$this->traces/*/*.json") ?: []);
        array_map(rmdir(...), glob("$this->traces/*", GLOB_ONLYDIR) ?: []);
        rmdir($this->traces);
    }

    public function testGivesThePipelinesAFileReturnsExportedAsTheNewestAndTheRunsKept(): void
    {
        $documents = self::read(new ProjectDocuments('/work/app', self::PIPELINES, $this->traces));

        self::assertSame(['Check (exported)', "$this->traces/check/run.json"], array_keys($documents));
        $check = $documents['Check (exported)'];
        self::assertSame(PHP_INT_MAX, $check->modified);
        self::assertInstanceOf(stdClass::class, $check->data);
        self::assertSame(['turnout.pipeline/1', 'Check'], [$check->data->format, $check->data->name]);
        self::assertInstanceOf(stdClass::class, $check->data->types, 'its objects read as objects');
    }

    public function testGivesAProjectsApplicationAndCommands(): void
    {
        $documents = self::read(new ProjectDocuments(self::PROJECT, traces: $this->traces));

        self::assertSame(
            ['Hello API (exported)', 'Greet command (exported)', "$this->traces/check/run.json"],
            array_keys($documents),
        );
    }

    public function testGivesTheExampleRunsAProjectsTestsKeptAsExamples(): void
    {
        // the project, in a folder of its own holding var/examples/
        $root = "$this->traces/project";
        mkdir("$root/config", recursive: true);
        copy(self::PROJECT . '/config/services.php', "$root/config/services.php");
        $without = self::read(new ProjectDocuments($root, traces: $this->traces));
        mkdir("$root/var/examples/greet-command", recursive: true);
        file_put_contents("$root/var/examples/greet-command/run.json", '{"format":"turnout.trace/1"}');
        file_put_contents("$root/var/note.json", '{}');

        $documents = self::read(new ProjectDocuments($root, traces: $this->traces));
        unlink("$root/var/examples/greet-command/run.json");
        unlink("$root/var/note.json");
        unlink("$root/config/services.php");
        array_map(rmdir(...), ["$root/var/examples/greet-command", "$root/var/examples", "$root/var", "$root/config"]);

        self::assertArrayNotHasKey("$root/var/examples/greet-command/run.json", $without);
        self::assertTrue($documents["$root/var/examples/greet-command/run.json"]->example ?? null);
        self::assertFalse($documents["$root/var/note.json"]->example ?? null, 'only the examples\' folder');
        self::assertFalse($documents["$this->traces/check/run.json"]->example, 'a run kept is not an example');
    }

    public function testGivesTheRunsOfTheScenariosTriedAsExamples(): void
    {
        $root = "$this->traces/project";
        mkdir("$root/config", recursive: true);
        copy(self::PROJECT . '/config/services.php', "$root/config/services.php");
        mkdir("$root/var/tries/20261216-010203-000004-abcd/greet-command", recursive: true);
        $run = "$root/var/tries/20261216-010203-000004-abcd/greet-command/run.json";
        file_put_contents($run, '{"format":"turnout.trace/1"}');
        file_put_contents("$root/var/note.json", '{}');

        $documents = self::read(new ProjectDocuments($root, traces: $this->traces));
        unlink($run);
        unlink("$root/var/note.json");
        unlink("$root/config/services.php");
        array_map(rmdir(...), [
            dirname($run),
            dirname($run, 2),
            "$root/var/tries",
            "$root/var",
            "$root/config",
        ]);

        self::assertTrue($documents[$run]->example ?? null, 'made by the tests, on test data');
        self::assertFalse($documents["$root/var/note.json"]->example ?? null, 'only the tries\' folder');
    }

    public function testReadsNothingUntilTheDocumentsAreAskedFor(): void
    {
        $documents = new ProjectDocuments('/nowhere');

        try {
            self::read($documents);
            self::fail('a project that is not there');
        } catch (Throwable $exception) {
            self::assertStringContainsString('/nowhere', $exception->getMessage());
        }
    }

    /** @return array<string, Document> by file */
    private static function read(ProjectDocuments $documents): array
    {
        $read = [];
        foreach ($documents->documents() as $document) {
            $read[$document->file] = $document;
        }

        return $read;
    }
}
