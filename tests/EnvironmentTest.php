<?php

declare(strict_types=1);

namespace Turnout\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use RuntimeException;
use Turnout\Environment;
use Turnout\Http\Respond;
use Turnout\Kernel;
use Turnout\Log\StreamLogger;

/** A project's environment, read from APP_ENV and its .env files; what breaks, logged. */
final class EnvironmentTest extends TestCase
{
    private const string PROJECT = __DIR__ . '/Fixtures/Project';

    /** @var list<string> the projects a test made, removed after it */
    private array $folders = [];

    /** @var list<string> the variables a test set, unset after it */
    private array $set = [];

    protected function tearDown(): void
    {
        foreach ([...$this->set, 'SYMFONY_DOTENV_VARS', 'SYMFONY_DOTENV_PATH'] as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        }
        foreach ($this->folders as $folder) {
            exec('rm -rf ' . escapeshellarg($folder));
        }
    }

    public function testWithNoEnvAndNoAppEnvItIsProduction(): void
    {
        $environment = Environment::of($this->project([]));

        self::assertSame(
            [Environment::PRODUCTION, true, false],
            [$environment->name, $environment->isProduction(), $environment->isDevelopment()],
        );
        self::assertSame('none', $environment->variable('TURNOUT_TEST_NOTHING', 'none'));
    }

    public function testTheEnvFilesAreReadTheLocalOneLastAndTheRealEnvironmentWins(): void
    {
        $this->set = ['APP_ENV', 'GREETING', 'DATABASE_PATH', 'COLOR'];
        // as PHP's built-in server has it: in getenv() only, not in $_SERVER or $_ENV
        putenv('COLOR=red');
        unset($_SERVER['COLOR'], $_ENV['COLOR']);
        $folder = $this->project([
            '.env' => "APP_ENV=dev\nGREETING=hello\nDATABASE_PATH=var/app.sqlite\nCOLOR=blue\n",
            '.env.local' => "GREETING=hi\n",
            '.env.dev' => "DATABASE_PATH=var/dev.sqlite\n",
        ]);

        $environment = Environment::of($folder);

        self::assertSame(Environment::DEVELOPMENT, $environment->name);
        self::assertSame(
            ['hi', 'var/dev.sqlite', 'red'],
            [
                $environment->variable('GREETING', 'a default'),
                $environment->variable('DATABASE_PATH'),
                $environment->variable('COLOR'),
            ],
        );
    }

    public function testAVariableSetAfterAnEarlierReadWinsOverTheEnvFile(): void
    {
        $this->set = ['APP_ENV', 'VISITS_FILE'];
        $folder = $this->project(['.env' => "APP_ENV=dev\nVISITS_FILE=var/visits.json\n"]);
        Environment::of($folder); // an earlier boot in the same process: another test's

        $_SERVER['VISITS_FILE'] = '/tmp/mine.json';

        self::assertSame('/tmp/mine.json', Environment::of($folder)->variable('VISITS_FILE'));
    }

    public function testAVariablePutAfterAnEarlierReadWinsOverTheEnvFile(): void
    {
        $this->set = ['APP_ENV', 'VISITS_FILE'];
        $folder = $this->project(['.env' => "APP_ENV=dev\nVISITS_FILE=var/visits.json\n"]);
        Environment::of($folder);

        putenv('VISITS_FILE=/tmp/mine.json');

        self::assertSame('/tmp/mine.json', Environment::of($folder)->variable('VISITS_FILE'));
    }

    public function testAVariableUnsetAgainIsTheEnvFilesOnceMore(): void
    {
        $this->set = ['APP_ENV', 'VISITS_FILE'];
        $folder = $this->project(['.env' => "APP_ENV=dev\nVISITS_FILE=var/visits.json\n"]);
        Environment::of($folder);
        $_SERVER['VISITS_FILE'] = '/tmp/mine.json';
        Environment::of($folder);

        unset($_SERVER['VISITS_FILE'], $_ENV['VISITS_FILE']);

        self::assertSame('var/visits.json', Environment::of($folder)->variable('VISITS_FILE'));
    }

    public function testAnotherProjectReadLaterHasItsOwnValuesOnly(): void
    {
        $this->set = ['APP_ENV', 'GREETING', 'ONLY_IN_FIRST'];
        $first = $this->project(['.env' => "APP_ENV=dev\nGREETING=hello\nONLY_IN_FIRST=yes\n"]);
        Environment::of($first);
        $second = $this->project(['.env' => "APP_ENV=prod\nGREETING=hi\n"]);

        $environment = Environment::of($second);

        self::assertSame(
            [Environment::PRODUCTION, 'hi', null],
            [$environment->name, $environment->variable('GREETING'), $environment->variable('ONLY_IN_FIRST')],
        );
    }

    public function testTheKernelPutsTheEnvironmentInTheContainer(): void
    {
        self::assertInstanceOf(Environment::class, Kernel::boot(self::PROJECT)->container()->get(Environment::class));
        self::assertSame(
            'test',
            Kernel::boot(self::PROJECT, [Environment::class => new Environment('test')])
                ->container()
                ->get(Environment::class)
                ->name,
            'a test gives its own',
        );
    }

    public function testWithALoggerWhatBreaksIsLogged(): void
    {
        $log = (string) tempnam(sys_get_temp_dir(), 'turnout-log-');
        $broken = new Respond(new class implements ResponseFactoryInterface {
            public function createResponse(int $code = 200, string $reasonPhrase = ''): ResponseInterface
            {
                throw new RuntimeException('no responses today');
            }
        });
        $kernel = Kernel::boot(
            self::PROJECT,
            [Respond::class => $broken, LoggerInterface::class => new StreamLogger($log)],
        );

        $response = $kernel->handle(new Psr17Factory()->createServerRequest('GET', '/hello/ada'));
        $logged = (string) file_get_contents($log);
        unlink($log);

        self::assertSame(500, $response->getStatusCode());
        self::assertMatchesRegularExpression(
            '/^\[[^\]]+\] error: Something broke in .*Greet: no responses today '
            . '\[RuntimeException: no responses today at .+:\d+\]\n$/',
            $logged,
        );
    }

    public function testTheLoggerWritesALineAMessageItsPlacesFilledBelowItsLevelLeftOut(): void
    {
        $log = (string) tempnam(sys_get_temp_dir(), 'turnout-log-');
        $logger = new StreamLogger($log, LogLevel::INFO);
        $logger->debug('not written');
        $logger->info('Signed up {name} ({count} users), {missing} left as it is', ['name' => 'ada', 'count' => 3]);
        $logger->warning("two\nlines");
        $lines = file($log, FILE_IGNORE_NEW_LINES) ?: [];
        unlink($log);

        self::assertCount(2, $lines);
        self::assertStringEndsWith('info: Signed up ada (3 users), {missing} left as it is', $lines[0] ?? '');
        self::assertStringEndsWith('warning: two lines', $lines[1] ?? '');
    }

    public function testALevelIsReadInAnyCaseAndOneItDoesNotKnowIsInfo(): void
    {
        $log = (string) tempnam(sys_get_temp_dir(), 'turnout-log-');
        new StreamLogger($log, LogLevel::INFO)->log('WARNING', 'loud');
        new StreamLogger($log, LogLevel::INFO)->log('trace', 'an info');
        new StreamLogger($log, LogLevel::NOTICE)->log('trace', 'not written');
        new StreamLogger($log, 'everything')->debug('a level it does not know: everything written');
        $lines = file($log, FILE_IGNORE_NEW_LINES) ?: [];
        unlink($log);

        self::assertCount(3, $lines);
        self::assertStringEndsWith('warning: loud', $lines[0] ?? '');
        self::assertStringEndsWith('trace: an info', $lines[1] ?? '');
        self::assertStringEndsWith('debug: a level it does not know: everything written', $lines[2] ?? '');
    }

    /** @param array<string, string> $files */
    private function project(array $files): string
    {
        $folder = $this->folders[] = sys_get_temp_dir() . '/turnout-env-' . bin2hex(random_bytes(4));
        mkdir($folder);
        foreach ($files as $name => $contents) {
            file_put_contents("$folder/$name", $contents);
        }

        return $folder;
    }
}
