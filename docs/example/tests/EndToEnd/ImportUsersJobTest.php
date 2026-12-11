<?php

declare(strict_types=1);

namespace Example\Tests\EndToEnd;

use Example\Application\ImportUsers\Data\Import;
use Example\Application\ImportUsers\Data\Row;
use Example\Domain\User;
use Example\Presentation\Jobs\ImportUsersJob;
use PHPUnit\Framework\TestCase;
use Turnout\Kernel;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

/** The job, made by the booted application's container: its run kept as a request's is. */
final class ImportUsersJobTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/traces-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob("$this->folder/*/*.json") ?: []);
        array_map(rmdir(...), glob("$this->folder/*") ?: []);
        rmdir($this->folder);
    }

    public function testEachImportIsRunAndKept(): void
    {
        $container = Kernel::boot(dirname(__DIR__, 2), [
            Traces::class => new Traces($this->folder, Keep::Every),
        ])->container();

        $imported = $container->get(ImportUsersJob::class)->handle(new Import([
            new Row('ada', 'ada@example.com'),
            new Row('alan', 'alan@example.org'),
        ]));

        self::assertEquals([new User('ada', 'ada@example.com'), new User('alan', 'alan@example.org')], $imported);
        self::assertSame('2 users', new Traces($this->folder)->runs('Import users job')[0]['label'] ?? null);
    }
}
