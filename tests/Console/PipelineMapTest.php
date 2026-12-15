<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use Turnout\Console\Tools\MapEntry;
use Turnout\Console\Tools\PipelineMap;

/** `turnout map`'s text, from pipelines' documents (`turnout.pipeline/1`) written here by hand. */
final class PipelineMapTest extends TestCase
{
    public function testAnApplicationThenABlockPerRouteAUseCaseInlineOnceAndEachPlaceOnce(): void
    {
        $map = PipelineMap::of([self::application()]);

        self::assertSame(
            <<<'TEXT'
            My API  Api  src/Api.php:24
              choose (src/Api.php:27) [2 routes] ✗NoneAccepted
              answered: NoneAccepted→No such route ⚡

            POST /visits  VisitEndpoint  src/VisitEndpoint.php:28
              Visit (src/Visit.php:22) [CheckName ✗InvalidName (src/Check.php:16) › CountVisit ⚡ (src/Count.php:18)]
              › Respond ⚡ (src/Respond.php:9)
              answered: InvalidName, TooLong→AnswerInvalidName (src/Answer.php:5)

            GET /visits  AgainEndpoint  src/AgainEndpoint.php:12
              Visit
              answered: InvalidName, TooLong→AnswerInvalidName

            TEXT,
            $map,
        );
    }

    public function testWithoutFiles(): void
    {
        $map = PipelineMap::of([self::application()], files: false);

        self::assertSame(
            <<<'TEXT'
            My API  Api
              choose [2 routes] ✗NoneAccepted
              answered: NoneAccepted→No such route ⚡

            POST /visits  VisitEndpoint
              Visit [CheckName ✗InvalidName › CountVisit ⚡]
              › Respond ⚡
              answered: InvalidName, TooLong→AnswerInvalidName

            GET /visits  AgainEndpoint
              Visit
              answered: InvalidName, TooLong→AnswerInvalidName

            TEXT,
            $map,
        );
    }

    public function testAFilterKeepsTheBlocksWhoseRouteNameClassOrFileHoldsIt(): void
    {
        $blocks = static fn (string $filter): array => array_map(
            static fn (string $block): string => strtok($block, "\n") ?: '',
            explode("\n\n", PipelineMap::of([self::application()], $filter, false)),
        );

        self::assertSame(['GET /visits  AgainEndpoint'], $blocks('get '), 'its route, in any case');
        self::assertSame(['POST /visits  VisitEndpoint'], $blocks('App\\VisitEndpoint'), 'its class');
        self::assertSame(['POST /visits  VisitEndpoint'], $blocks('Visit endpoint'), 'its name');
        self::assertSame(['GET /visits  AgainEndpoint'], $blocks('src/AgainEndpoint.php'), 'its file');
        self::assertSame(['My API  Api'], $blocks('my api'), 'the application, by its name');
        self::assertSame(['My API  Api'], $blocks('App\\Api'), 'the application, by its class');
        self::assertSame([''], $blocks('nothing'));
    }

    public function testAUseCaseIsShownInlineWhereTheFirstBlockShownUsesIt(): void
    {
        $map = PipelineMap::of([self::application()], 'GET', false);

        self::assertSame(
            <<<'TEXT'
            GET /visits  AgainEndpoint
              Visit [CheckName ✗InvalidName › CountVisit ⚡]
              answered: InvalidName, TooLong→AnswerInvalidName

            TEXT,
            $map,
        );
    }

    public function testACommandsBlockWithPartsChoicesAHandlerHoldingAPipelineAndTheErrorsLeaving(): void
    {
        $invalid = ['errors' => ['InvalidValue']];
        $command = new MapEntry([
            'name' => 'Sign up command',
            'errors' => ['Invalid', 'Taken'],
            'stages' => [
                self::stage('0', 'validate all', [
                    'kind' => 'validateAll',
                    'errors' => ['Invalid'],
                    'parts' => [
                        ['name' => 'name', 'stages' => [self::stage('0.name.0', 'CheckName', $invalid)]],
                        ['name' => 'email', 'stages' => [self::stage('0.email.0', 'CheckEmail', $invalid)]],
                    ],
                ]),
                self::stage('1', 'choose', [
                    'kind' => 'choose',
                    'choices' => [
                        ['name' => 'Fast', 'stages' => [self::stage('1.0.0', 'Quick')]],
                        ['name' => 'Slow', 'stages' => [self::stage('1.1.0', 'Careful', ['breaks' => true])]],
                    ],
                ]),
                self::stage('2', 'Save', ['errors' => ['Taken'], 'breaks' => true, 'file' => 'vendor/acme/Save.php']),
                self::stage('3', 'Note a conflict', [
                    'kind' => 'handler',
                    'takes' => ['Taken'],
                    'errors' => ['Taken'],
                    'pipeline' => [
                        'madeBy' => 'App\\NoteConflict',
                        'stages' => [
                            self::stage('3.0.0', 'Log', ['kind' => 'tee', 'errors' => ['LogDown']]),
                            self::stage('3.0.1', 'Without log', [
                                'kind' => 'handler',
                                'takes' => ['LogDown'],
                                'errors' => ['Taken'],
                            ]),
                        ],
                    ],
                ]),
            ],
            // where the class making it says, not the document
            'file' => 'src/Elsewhere.php',
            'line' => 99,
        ], 'users:sign-up', 'App\\SignUpCommand', 'src/SignUpCommand.php', 20);

        self::assertSame(
            <<<'TEXT'
            users:sign-up  SignUpCommand  src/SignUpCommand.php:20
              validate all [name: CheckName ✗InvalidValue | email: CheckEmail ✗InvalidValue] ✗Invalid
              › choose [Fast: Quick | Slow: Careful ⚡]
              › Save ✗Taken ⚡
              answered: Taken→Note a conflict [Log ✗LogDown; answered: LogDown→Without log ✗Taken]
              leaves: Invalid, Taken

            TEXT,
            PipelineMap::of([$command]),
        );
    }

    public function testAPipelineOnItsOwnIsHeadedByItsNameAndTheClassMakingIt(): void
    {
        $alone = new MapEntry([
            'name' => 'Orders',
            'madeBy' => 'App\\Orders',
            'file' => 'src/Orders.php',
            'line' => 7,
            'stages' => [self::stage('0', 'Place', ['line' => 3, 'file' => 'src/Place.php'])],
        ]);
        $unnamed = new MapEntry([
            'name' => 'Check',
            'stages' => [self::stage('0', 'Word', ['file' => 'src/Word.php'])],
        ]);

        self::assertSame(
            "Orders  Orders  src/Orders.php:7\n  Place (src/Place.php:3)\n\nCheck\n  Word (src/Word.php)\n",
            PipelineMap::of([$alone, $unnamed]),
        );
    }

    public function testAPipelineThatIsARouteIsItsBlockAlone(): void
    {
        $route = new MapEntry([
            'name' => 'Hello',
            'errors' => ['NotAccepted'],
            'stages' => [self::route('0', 'GET /hello'), ['id' => '1', 'kind' => 'step', 'title' => 'Greet']],
        ]);

        self::assertSame("GET /hello  Hello\n  Greet ⚡\n", PipelineMap::of([$route]), 'not said NoThrow: may throw');
    }

    public function testRoutesHeldAtAnyLevelTheErrorsLeavingThemOnTheStageHoldingThem(): void
    {
        $users = [
            'name' => 'Users',
            'errors' => ['NotAccepted', 'Taken'],
            'stages' => [self::route('0.0.0', 'POST /users'), self::stage('0.0.1', 'Save', ['errors' => ['Taken']])],
        ];
        $group = new MapEntry([
            'name' => 'Group',
            'stages' => [
                self::stage('0', 'Users', [
                    'kind' => 'pipeline',
                    'errors' => ['NoneAccepted', 'Taken'],
                    'pipeline' => [
                        'name' => 'Users',
                        'stages' => [
                            self::stage('0.0.0', 'choose', [
                                'kind' => 'choose',
                                'errors' => ['NoneAccepted', 'Taken'],
                                'choices' => [$users],
                            ]),
                        ],
                    ],
                ]),
            ],
        ]);

        self::assertSame(
            "Group\n  Users [choose [1 route] ✗NoneAccepted ✗Taken]\n\n"
            . "POST /users  Users\n  Save ✗Taken\n  leaves: Taken\n",
            PipelineMap::of([$group]),
        );
    }

    private static function application(): MapEntry
    {
        $visit = [
            'madeBy' => 'App\\Visit',
            'name' => 'Visit',
            'file' => 'src/Visit.php',
            'line' => 22,
            'errors' => ['InvalidName'],
            'stages' => [
                self::stage('0.0.1.0.0', 'CheckName', [
                    'errors' => ['InvalidName'],
                    'file' => 'src/Check.php',
                    'line' => 16,
                ]),
                self::stage('0.0.1.0.1', 'CountVisit', ['breaks' => true, 'file' => 'src/Count.php', 'line' => 18]),
            ],
        ];
        $useCase = static fn (string $id): array => self::stage($id, 'Visit', [
            'kind' => 'pipeline',
            'errors' => ['InvalidName'],
            'breaks' => true,
            'file' => 'src/Visit.php',
            'line' => 22,
            'pipeline' => $visit,
        ]);
        $answer = static fn (string $id): array => self::stage($id, 'AnswerInvalidName', [
            'kind' => 'handler',
            'takes' => ['InvalidName', 'TooLong'],
            'file' => 'src/Answer.php',
            'line' => 5,
        ]);
        $visitEndpoint = [
            'madeBy' => 'App\\VisitEndpoint',
            'name' => 'Visit endpoint',
            'file' => 'src/VisitEndpoint.php',
            'line' => 28,
            'errors' => ['NotAccepted'],
            'stages' => [
                self::route('0.0.0', 'POST /visits'),
                $useCase('0.0.1'),
                self::stage('0.0.2', 'Respond', ['breaks' => true, 'file' => 'src/Respond.php', 'line' => 9]),
                $answer('0.0.3'),
            ],
        ];
        $againEndpoint = [
            'madeBy' => 'App\\AgainEndpoint',
            'name' => 'Again endpoint',
            'file' => 'src/AgainEndpoint.php',
            'line' => 12,
            'errors' => ['NotAccepted'],
            'stages' => [self::route('0.1.0', 'GET /visits'), $useCase('0.1.1'), $answer('0.1.2')],
        ];

        return new MapEntry([
            'name' => 'My API',
            'errors' => [],
            'stages' => [
                self::stage('0', 'choose', [
                    'kind' => 'choose',
                    'errors' => ['NoneAccepted'],
                    'breaks' => true,
                    'file' => 'src/Api.php',
                    'line' => 27,
                    'choices' => [$visitEndpoint, $againEndpoint],
                ]),
                self::stage('1', 'No such route', [
                    'kind' => 'handler',
                    'takes' => ['NoneAccepted'],
                    'breaks' => true,
                    'file' => 'vendor/tkotosz/turnout/src/Http/NoSuchRoute.php',
                    'line' => 21,
                ]),
            ],
        ], null, 'App\\Api', 'src/Api.php', 24);
    }

    /** @return array<string, mixed> */
    private static function route(string $id, string $title): array
    {
        return self::stage($id, $title, [
            'detail' => 'Turnout\\Http\\Routing\\Route',
            'errors' => ['NotAccepted'],
            'breaks' => true,
            'file' => 'vendor/tkotosz/turnout/src/Http/Routing/Route.php',
            'line' => 102,
        ]);
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private static function stage(string $id, string $title, array $fields = []): array
    {
        return $fields + [
            'id' => $id,
            'kind' => 'step',
            'title' => $title,
            'detail' => $title,
            'errors' => [],
            'breaks' => false,
        ];
    }
}
