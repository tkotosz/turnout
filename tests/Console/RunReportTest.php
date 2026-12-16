<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use Turnout\Console\Tools\RunReport;

/** `turnout runs` and `turnout run`'s text, from runs (`turnout.trace/1`) written here by hand. */
final class RunReportTest extends TestCase
{
    private const string ID = '20261215-120000-000000-ab12';

    public function testARunStageByStageNestedWithItsRailsTimesValuesAndWhereItThrew(): void
    {
        self::assertSame(
            <<<'TEXT'
            ✗ POST /users  Users API  20261215-120000-000000-ab12  3.00 ms  2026-12-15T12:00:00+00:00
            in: ServerRequest(method: "POST", path: "/users")
              ✓ Same origin  0.50 ms  ServerRequest(method: "POST", path: "/users")
              ⚡ Choose  2.10 ms  BrokenPipe: RuntimeException: the store is down
                ✗ Other endpoint › GET /other  0.10 ms  NotAccepted(reason: "not GET /other")
                · Sign up endpoint
                  ✓ POST /users  0.10 ms  Matched
                  ⚡ Sign up  1.50 ms  BrokenPipe: RuntimeException: the store is down
                    ✓ all  0.70 ms  ValidSignUp
                      ✓ name › CheckName  0.10 ms  UserName
                      · email
                        ✓ CheckEmail  0.10 ms  EmailAddress
                        ✓ Normalize  0.10 ms  EmailAddress
                    ⚡ SaveAccount  0.50 ms  RuntimeException: the store is down  src/SaveAccount.php:20
                      thrown at vendor/acme/store/src/Store.php:31, from src/SaveAccount.php:24
                      ? Sure(name: "ada") → true
                      … 2/3 Saving
              ✓ Something broke  0.20 ms  BrokenPipe: RuntimeException: the store is down → Response(status: 500)
            value: Response(status: 500)

            TEXT,
            RunReport::of(self::failedRun(), self::pipeline()),
        );
    }

    public function testAValueWholeAsKeptWhenAskedForCutOtherwiseOnOneLine(): void
    {
        $long = str_repeat('a', 130);
        $run = self::trace([
            'input' => ['type' => 'string', 'text' => "\"one\ntwo\"", 'full' => "one\ntwo"],
            'result' => [
                'type' => 'Long',
                'text' => "Long(text: \"$long\")",
                'full' => ['@' => 'Long', 'text' => $long],
            ],
            'events' => [],
        ]);

        $short = RunReport::of($run, null);
        $full = RunReport::of($run, null, true);

        self::assertStringContainsString("in: \"one\\ntwo\"\n", $short, 'a line break as \n');
        self::assertStringContainsString(
            'value: Long(text: "' . str_repeat('a', 107) . "…\n",
            $short,
            '120 characters at most',
        );
        self::assertStringContainsString("in: \"one\\ntwo\"\n", $full);
        self::assertStringContainsString('value: {"@":"Long","text":"' . $long . "\"}\n", $full);
    }

    public function testAValueCutPastAHundredAndTwentyCharactersMultibyteOnesToo(): void
    {
        $value = static function (string $text): string {
            $report = RunReport::of(self::trace(['result' => ['type' => 'é', 'text' => $text]]), null);
            preg_match('/^value: (.*)$/mu', $report, $line);

            return $line[1] ?? '';
        };

        self::assertSame(str_repeat('é', 120), $value(str_repeat('é', 120)));
        self::assertSame(str_repeat('é', 119) . '…', $value(str_repeat('é', 121)));
        self::assertSame('é: a\nb\nc\nd', $value("a\r\nb\nc\rd"), 'its type before it');
    }

    public function testInFullAsJsonItsSlashesAndCharactersAsTheyAre(): void
    {
        $run = self::trace(['result' => ['type' => 'string', 'text' => '"…"', 'full' => 'a/b é']]);

        self::assertStringEndsWith("value: \"a/b é\"\n", RunReport::of($run, null, true));
    }

    public function testOneLineAValueCutPastEightyCharacters(): void
    {
        $line = static fn (string $text): string => RunReport::summary(
            self::trace(['failed' => false, 'result' => ['type' => 'é', 'text' => $text]]),
            null,
        );

        self::assertStringContainsString(' value ' . str_repeat('é', 80) . '  3.00 ms', $line(str_repeat('é', 80)));
        self::assertStringContainsString(' value ' . str_repeat('é', 79) . '…  3.00 ms', $line(str_repeat('é', 81)));
    }

    public function testWithoutThePipelinesDocumentTheStagesByTheirIdsAndWithoutValuesTheirTypes(): void
    {
        $run = self::trace([
            'label' => null,
            'failed' => false,
            'input' => ['type' => 'Word'],
            'result' => ['type' => 'string'],
            'events' => [
                // of a stage not started: left out
                self::event('0', 'progress', ['type' => 'null'], 0.0),
                self::event('0', 'in', ['type' => 'Word'], 0.25),
                self::event('0', 'out', ['type' => 'string'], 1.0),
                self::event('1', 'in', ['type' => 'string'], 1.0),
                [
                    'stage' => '1',
                    'event' => 'progress',
                    'value' => ['type' => 'null'],
                    'progress' => ['done' => 4, 'total' => null, 'label' => null],
                    'ms' => 1.5,
                ],
            ],
        ]);

        self::assertSame(
            <<<'TEXT'
            ✓ Users API [example]  Users API  20261215-120000-000000-ab12  3.00 ms  2026-12-15T12:00:00+00:00
            (the pipeline's document of version 0123456789ab is not kept: stages by their ids)
            in: Word
              ✓ 0  0.75 ms  string
              · 1  did not end
                … 4
            value: string

            TEXT,
            RunReport::of($run, null, kind: 'example'),
        );
    }

    public function testAHandlerThatDidNotEndShowsWhatItTook(): void
    {
        $run = self::trace(['events' => [self::event('2', 'in', ['type' => 'Oops', 'error' => true], 1.0)]]);

        self::assertStringContainsString(
            "  · Something broke  did not end  Oops\n",
            RunReport::of($run, self::pipeline()),
        );
    }

    public function testOneLineAFailedRunTheStageThatBrokeAndTheValueItEndedWith(): void
    {
        self::assertSame(
            '✗ 20261215-120000-000000-ab12  POST /users  broke in SaveAccount: RuntimeException: the store is down'
            . ' → Response(status: 500)  3.00 ms',
            RunReport::summary(self::failedRun(), self::pipeline()),
        );
    }

    public function testOneLineHowARunEnded(): void
    {
        $error = self::trace([
            'outcome' => 'error',
            'result' => ['type' => 'InvalidName', 'error' => true, 'text' => 'too short'],
        ]);
        $thrown = self::trace([
            'label' => null,
            'outcome' => 'thrown',
            'result' => ['type' => 'RuntimeException', 'text' => 'boom'],
            'events' => [self::event('0', 'failed', ['type' => 'RuntimeException', 'text' => 'boom'], 1.0)],
        ]);
        $value = self::trace([
            'failed' => false,
            'ms' => 0.254,
            'result' => ['type' => 'Response', 'text' => "Response(status: 200, body: \"a\nb\")"],
        ]);
        $broken = ['type' => 'BrokenPipe: LogicException', 'error' => true, 'broken' => true];
        $brokenWithin = self::trace([
            'outcome' => 'error',
            'result' => $broken,
            'events' => [
                self::event('1', 'out', ['type' => 'Matched'], 0.5),
                self::event('0', 'out', $broken, 1.0),
            ],
        ]);

        self::assertSame(
            '✗ 20261215-120000-000000-ab12  POST /users  error InvalidName: too short  3.00 ms',
            RunReport::summary($error, null),
        );
        self::assertSame(
            '✗ 20261215-120000-000000-ab12  Users API [try]  broke in Same origin: RuntimeException: boom  3.00 ms',
            RunReport::summary($thrown, self::pipeline(), 'try'),
        );
        self::assertSame(
            '✓ 20261215-120000-000000-ab12  POST /users  value Response(status: 200, body: "a\nb")  0.25 ms',
            RunReport::summary($value, null),
        );
        self::assertSame(
            '✗ 20261215-120000-000000-ab12  POST /users  broke in 0: BrokenPipe: LogicException  3.00 ms',
            RunReport::summary($brokenWithin, null),
        );
    }

    public function testOneLineAnExceptionLeavingARunAndAValueCut(): void
    {
        $thrown = self::trace([
            'outcome' => 'thrown',
            'result' => ['type' => 'RuntimeException', 'text' => 'boom'],
        ]);
        $long = self::trace([
            'failed' => false,
            'result' => ['type' => 'Long', 'text' => 'Long(' . str_repeat('a', 100) . ')'],
        ]);

        self::assertSame(
            '✗ 20261215-120000-000000-ab12  POST /users  threw RuntimeException: boom  3.00 ms',
            RunReport::summary($thrown, null),
        );
        self::assertSame(
            '✓ 20261215-120000-000000-ab12  POST /users  value Long(' . str_repeat('a', 74) . '…  3.00 ms',
            RunReport::summary($long, null),
        );
    }

    /** @return array<string, mixed> */
    private static function failedRun(): array
    {
        $request = ['type' => 'ServerRequest', 'text' => 'ServerRequest(method: "POST", path: "/users")'];
        $at = [
            'file' => 'vendor/acme/store/src/Store.php',
            'line' => 31,
            'from' => ['file' => 'src/SaveAccount.php', 'line' => 24],
        ];
        $broken = [
            'type' => 'BrokenPipe: RuntimeException',
            'error' => true,
            'broken' => true,
            'at' => $at,
            'text' => 'the store is down',
        ];
        $email = ['type' => 'EmailAddress', 'text' => 'EmailAddress'];

        return self::trace([
            'input' => $request,
            'result' => ['type' => 'Response', 'text' => 'Response(status: 500)'],
            'events' => [
                self::event('0', 'in', $request, 0.0),
                self::event('0', 'out', $request, 0.5),
                self::event('1', 'in', $request, 0.6),
                self::event('1.0.0', 'in', $request, 0.7),
                self::event('1.0.0', 'out', [
                    'type' => 'NotAccepted',
                    'error' => true,
                    'text' => 'NotAccepted(reason: "not GET /other")',
                ], 0.8),
                self::event('1.1.0', 'in', $request, 0.9),
                self::event('1.1.0', 'out', ['type' => 'Matched'], 1.0),
                self::event('1.1.1', 'in', ['type' => 'Matched'], 1.1),
                self::event('1.1.1.0.0', 'in', ['type' => 'NewUser'], 1.2),
                self::event('1.1.1.0.0.name.0', 'in', ['type' => 'NewUser'], 1.3),
                self::event('1.1.1.0.0.name.0', 'out', ['type' => 'UserName', 'text' => 'UserName'], 1.4),
                self::event('1.1.1.0.0.email.0', 'in', ['type' => 'NewUser'], 1.5),
                self::event('1.1.1.0.0.email.0', 'out', $email, 1.6),
                self::event('1.1.1.0.0.email.1', 'in', $email, 1.7),
                self::event('1.1.1.0.0.email.1', 'out', $email, 1.8),
                self::event('1.1.1.0.0', 'out', ['type' => 'ValidSignUp'], 1.9),
                self::event('1.1.1.0.1', 'in', ['type' => 'ValidSignUp'], 2.0),
                [
                    'stage' => '1.1.1.0.1',
                    'event' => 'asked',
                    'value' => ['type' => 'Sure', 'text' => 'Sure(name: "ada")'],
                    'answer' => ['type' => 'bool', 'text' => 'true'],
                    'ms' => 2.1,
                ],
                [
                    'stage' => '1.1.1.0.1',
                    'event' => 'progress',
                    'value' => ['type' => 'null'],
                    'progress' => ['done' => 2, 'total' => 3, 'label' => 'Saving'],
                    'ms' => 2.2,
                ],
                // an event of a stage not open is left out
                self::event('9', 'progress', ['type' => 'null'], 2.3),
                self::event(
                    '1.1.1.0.1',
                    'failed',
                    ['type' => 'RuntimeException', 'at' => $at, 'text' => 'the store is down'],
                    2.5,
                ),
                self::event('1.1.1', 'out', $broken, 2.6),
                self::event('1', 'out', $broken, 2.7),
                self::event('2', 'in', $broken, 2.8),
                self::event('2', 'out', ['type' => 'Response', 'text' => 'Response(status: 500)'], 3.0),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private static function pipeline(): array
    {
        return [
            'format' => 'turnout.pipeline/1',
            'name' => 'Users API',
            'version' => '0123456789ab',
            'stages' => [
                ['id' => '0', 'kind' => 'step', 'title' => 'Same origin', 'file' => 'vendor/acme/SameOrigin.php'],
                [
                    'id' => '1',
                    'kind' => 'choose',
                    'title' => 'Choose',
                    'choices' => [
                        ['name' => 'Other endpoint', 'stages' => [['id' => '1.0.0', 'title' => 'GET /other']]],
                        [
                            'name' => 'Sign up endpoint',
                            'stages' => [
                                ['id' => '1.1.0', 'kind' => 'step', 'title' => 'POST /users'],
                                [
                                    'id' => '1.1.1',
                                    'kind' => 'pipeline',
                                    'title' => 'Sign up',
                                    'pipeline' => [
                                        'name' => 'Sign up',
                                        'stages' => [
                                            [
                                                'id' => '1.1.1.0.0',
                                                'kind' => 'all',
                                                'title' => 'all',
                                                'parts' => [
                                                    [
                                                        'name' => 'name',
                                                        'stages' => [
                                                            ['id' => '1.1.1.0.0.name.0', 'title' => 'CheckName'],
                                                        ],
                                                    ],
                                                    [
                                                        'name' => 'email',
                                                        'stages' => [
                                                            ['id' => '1.1.1.0.0.email.0', 'title' => 'CheckEmail'],
                                                            ['id' => '1.1.1.0.0.email.1', 'title' => 'Normalize'],
                                                        ],
                                                    ],
                                                    ['name' => 'none', 'stages' => []],
                                                ],
                                            ],
                                            [
                                                'id' => '1.1.1.0.1',
                                                'kind' => 'step',
                                                'title' => 'SaveAccount',
                                                'file' => 'src/SaveAccount.php',
                                                'line' => 20,
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                ['id' => '2', 'kind' => 'handler', 'title' => 'Something broke'],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private static function trace(array $fields): array
    {
        return $fields + [
            'format' => 'turnout.trace/1',
            'id' => self::ID,
            'pipeline' => 'Users API',
            'version' => '0123456789ab',
            'label' => 'POST /users',
            'at' => '2026-12-15T12:00:00+00:00',
            'ms' => 3.0,
            'outcome' => 'value',
            'failed' => true,
            'input' => ['type' => 'ServerRequest'],
            'result' => ['type' => 'Response'],
            'events' => [],
        ];
    }

    /**
     * @param array<string, mixed> $value
     * @return array<string, mixed>
     */
    private static function event(string $stage, string $event, array $value, float $ms): array
    {
        return ['stage' => $stage, 'event' => $event, 'value' => $value, 'ms' => $ms];
    }
}
