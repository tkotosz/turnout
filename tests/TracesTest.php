<?php

declare(strict_types=1);

namespace Turnout\Tests;

use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Export\PipelineExport;
use Turnout\Pipeline\Pipeline;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

/** Runs kept as files: every run or only failures, at most so many, read back by their pipeline. */
final class TracesTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/turnout-traces-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        // every run kept is a document its schema accepts
        foreach (glob("$this->folder/*/*.json") ?: [] as $file) {
            Documents::assertValidJson((string) file_get_contents($file));
        }
        foreach (glob("$this->folder/*/*.json") ?: [] as $file) {
            unlink($file);
        }
        foreach (glob("$this->folder/*") ?: [] as $folder) {
            rmdir($folder);
        }
        if (is_dir($this->folder)) {
            rmdir($this->folder);
        }
    }

    public function testARunIsKeptAsTheRecordersDocument(): void
    {
        $traces = new Traces($this->folder, Keep::Every);
        $check = self::check();

        self::assertSame('word', $traces->run('Check', $check, new Word('word'), 'a word'));

        $runs = $traces->runs('Check');
        self::assertCount(1, $runs);
        self::assertSame(
            [PipelineExport::of($check->describe())['version'], 'a word', 'value', false],
            [$runs[0]['version'], $runs[0]['label'], $runs[0]['outcome'], $runs[0]['failed']],
        );
        $trace = $traces->trace('Check', $runs[0]['id']);
        self::assertSame(['turnout.trace/1', 'Check'], [$trace['format'] ?? null, $trace['pipeline'] ?? null]);
    }

    public function testFailuresOnlyKeepsTheRunsWhereSomethingBroke(): void
    {
        $traces = new Traces($this->folder, Keep::Failures);
        $check = self::check();

        $traces->run('Check', $check, new Word('word'));
        $traces->run('Check', $check, new Word('extraordinarily'));   // a word too long, answered: the flow working
        $traces->run('Check', $check, new Word(''), 'an empty word');   // a step threw: something broke

        $runs = $traces->runs('Check');
        self::assertCount(1, $runs);
        self::assertSame(['an empty word', true], [$runs[0]['label'], $runs[0]['failed']]);
    }

    public function testEveryRunIsKeptUpToTheMostOldestRemovedFirst(): void
    {
        $traces = new Traces($this->folder, Keep::Every, most: 2);
        foreach (['one', 'two', 'three'] as $word) {
            $traces->run('Check', self::check(), new Word($word), $word);
        }

        $runs = $traces->runs('Check');
        self::assertSame(['three', 'two'], array_column($runs, 'label'), 'newest first');
    }

    public function testAnExceptionLeavingTheRunIsKeptThenThrownOn(): void
    {
        $exception = new LogicException('the claim was wrong');
        $pipeline = Pipeline::for(Word::class, 'Wrong claim')
            // @phpstan-ignore noThrow.arrowFunction (a wrong claim, on purpose)
            ->pipe(#[NoThrow] static fn (Word $w): string => throw $exception)
            ->pipeError(#[NoThrow] static fn (BrokenPipe $e): string => 'broken');
        $traces = new Traces($this->folder, Keep::Failures);

        try {
            $traces->run('Wrong claim', $pipeline, new Word('x'));
            self::fail('thrown on');
        } catch (LogicException $thrown) {
            self::assertSame($exception, $thrown);
        }
        self::assertSame(
            ['thrown', 'LogicException'],
            [
                $traces->runs('Wrong claim')[0]['outcome'] ?? null,
                $traces->runs('Wrong claim')[0]['result']['type'] ?? null,
            ],
        );
    }

    public function testThePipelinesDocumentIsKeptOncePerVersionItRanOn(): void
    {
        $traces = new Traces($this->folder, Keep::Every);
        $check = self::check();
        $longer = $check->pipe(static fn (string $s): string => strtoupper($s));

        $traces->run('Check', $check, new Word('one'));
        $traces->run('Check', $check, new Word('two'));
        $traces->run('Check', $longer, new Word('three'));

        $documents = glob("$this->folder/_pipelines/*.json") ?: [];
        $versions = [
            PipelineExport::of($check->describe())['version'],
            PipelineExport::of($longer->describe())['version'],
        ];
        sort($versions);
        self::assertSame(
            array_map(static fn (string $v): string => "check-$v.json", $versions),
            array_map(basename(...), $documents),
        );
        self::assertCount(3, $traces->runs('Check'), 'the documents are not runs');
    }

    public function testThePipelinesDocumentGivesFilesRelativeToTheProject(): void
    {
        new Traces($this->folder, Keep::Every, root: dirname(__DIR__))->run('Check', self::check(), new Word('one'));
        new Traces("$this->folder/elsewhere", Keep::Every)->run('Check', self::check(), new Word('one'));

        $document = (string) file_get_contents((glob("$this->folder/_pipelines/*.json") ?: [''])[0]);
        self::assertSame('tests/TracesTest.php', self::firstFile($document));
        self::assertStringNotContainsString(dirname(__DIR__), $document, 'no path from the machine\'s root');
        $named = (string) file_get_contents((glob("$this->folder/elsewhere/_pipelines/*.json") ?: [''])[0]);
        self::assertSame('TracesTest.php', self::firstFile($named), 'with no root: the name only');
        foreach (glob("$this->folder/elsewhere/*/*.json") ?: [] as $file) {
            unlink($file);
        }
        foreach (glob("$this->folder/elsewhere/*") ?: [] as $folder) {
            rmdir($folder);
        }
        rmdir("$this->folder/elsewhere");
    }

    public function testWhereAStepThrewIsKeptRelativeToTheProject(): void
    {
        $line = __LINE__ + 2;
        $pipeline = Pipeline::for(Word::class, 'Store')
            ->pipe(static fn (Word $w): string => throw new RuntimeException('the store is down'))
            ->pipeError(#[NoThrow] static fn (BrokenPipe $e): string => 'broken');

        new Traces($this->folder, Keep::Every, root: dirname(__DIR__))->run('Store', $pipeline, new Word('x'));
        new Traces("$this->folder/elsewhere", Keep::Every)->run('Store', $pipeline, new Word('x'));

        $kept = (string) file_get_contents((glob("$this->folder/store/*.json") ?: [''])[0]);
        self::assertSame(['file' => 'tests/TracesTest.php', 'line' => $line], self::firstThrownAt($kept));
        self::assertStringNotContainsString(dirname(__DIR__), $kept, 'no path from the machine\'s root');
        $named = (string) file_get_contents((glob("$this->folder/elsewhere/store/*.json") ?: [''])[0]);
        self::assertSame(
            ['file' => 'TracesTest.php', 'line' => $line],
            self::firstThrownAt($named),
            'with no root: the name only, as the pipeline\'s document gives its files',
        );
        foreach (glob("$this->folder/elsewhere/*/*.json") ?: [] as $file) {
            unlink($file);
        }
        foreach (glob("$this->folder/elsewhere/*") ?: [] as $folder) {
            rmdir($folder);
        }
        rmdir("$this->folder/elsewhere");
    }

    public function testValuesKeptAreMaskedWhereNamedLikeASecret(): void
    {
        $traces = new Traces($this->folder, Keep::Every, values: true, secrets: ['word']);
        $traces->run('Check', self::check(), new Word('one'));

        $trace = $traces->trace('Check', $traces->runs('Check')[0]['id'] ?? '');
        self::assertSame(
            ['@' => 'Word', 'value' => 'one'],
            $trace['input']['full'] ?? null,
            'the words given: not "value"',
        );
        $masked = new Traces("$this->folder-b", Keep::Every, values: true, secrets: ['value']);
        $masked->run('Check', self::check(), new Word('one'));
        $trace = $masked->trace('Check', $masked->runs('Check')[0]['id'] ?? '');
        self::assertSame(['@' => 'Word', 'value' => '***'], $trace['input']['full'] ?? null);
        foreach (glob("$this->folder-b/*/*.json") ?: [] as $file) {
            unlink($file);
        }
        foreach (glob("$this->folder-b/*") ?: [] as $folder) {
            rmdir($folder);
        }
        rmdir("$this->folder-b");
    }

    public function testARunWithNoLabelOfItsOwnGetsTheDefaultOne(): void
    {
        // what a test suite knows of the scenario running, and the runs do not
        $current = new class {
            public ?string $scenario = 'Check › A word is kept';
        };
        $traces = new Traces($this->folder, Keep::Every, label: static fn (): ?string => $current->scenario);

        $traces->run('Check', self::check(), new Word('one'));
        $traces->run('Check', self::check(), new Word('two'), 'its own');
        $traces->run('Check', self::check(), new Word('three'), static fn (): ?string => null);
        $current->scenario = null;
        $traces->run('Check', self::check(), new Word('four'));

        self::assertSame(
            [null, 'Check › A word is kept', 'its own', 'Check › A word is kept'],
            array_column($traces->runs('Check'), 'label'),
            'newest first; a function giving no label gets the default one too',
        );
    }

    public function testTheDefaultLabelIsAskedOnceTheRunHasEnded(): void
    {
        $asked = [];
        $traces = new Traces($this->folder, Keep::Every, label: static function () use (&$asked): string {
            $asked[] = 'asked';

            return 'the default';
        });
        $pipeline = Pipeline::for(Word::class, 'Check')
            ->tee(static function (Word $w) use (&$asked): void {
                $asked[] = 'ran';
            });

        $traces->run('Check', $pipeline, new Word('word'));
        $traces->run('Check', $pipeline, new Word('word'), 'its own');

        self::assertSame(['ran', 'asked', 'ran'], $asked, 'not asked for a run with a label of its own');
    }

    public function testNoDocumentForARunNotKept(): void
    {
        new Traces($this->folder, Keep::Failures)->run('Check', self::check(), new Word('fine'));

        self::assertSame([], glob("$this->folder/_pipelines/*.json") ?: []);
    }

    public function testAnIdOutsideTheFolderIsRefused(): void
    {
        self::assertNull(new Traces($this->folder)->trace('Check', '../../etc/passwd'));
        $traces = new Traces($this->folder, Keep::Every);
        $traces->run('Check', self::check(), new Word('word'));
        $id = $traces->runs('Check')[0]['id'] ?? '';
        self::assertNotNull($traces->trace('Check', $id));
        self::assertNull($traces->trace('Check', "../check/$id"), 'though it leads to a run kept');
    }

    /** The file of a document's first stage. */
    private static function firstFile(string $document): mixed
    {
        $read = json_decode($document, true);

        return is_array($read) && is_array($read['stages'] ?? null) && is_array($read['stages'][0] ?? null)
            ? $read['stages'][0]['file'] ?? null
            : null;
    }

    /** Where the exception of a kept run's first `failed` event was thrown. */
    private static function firstThrownAt(string $trace): mixed
    {
        $read = json_decode($trace, true);
        foreach (is_array($read) && is_array($read['events'] ?? null) ? $read['events'] : [] as $event) {
            if (is_array($event) && ($event['event'] ?? null) === 'failed' && is_array($event['value'] ?? null)) {
                return $event['value']['at'] ?? null;
            }
        }

        return null;
    }

    /** @return Pipeline<Word, string, never> */
    private static function check(): Pipeline
    {
        return Pipeline::for(Word::class, 'Check')
            ->pipe(static fn (Word $w): string|Long => match (true) {
                $w->value === '' => throw new RuntimeException('empty'),
                strlen($w->value) > 10 => new Long(),
                default => $w->value,
            })
            ->pipeError(static fn (Long $e): string => 'too long')
            ->pipeError(#[NoThrow] static fn (BrokenPipe $e): string => 'broken');
    }
}
