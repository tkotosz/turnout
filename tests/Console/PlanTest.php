<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Turnout\Console\Tools\Plan;

/**
 * `turnout plan` before it starts the planner: what it needs. Started on a project, it is run as
 * an application runs it (`CommandTest`).
 */
final class PlanTest extends TestCase
{
    private const string PROJECT = __DIR__ . '/../Fixtures/Project';

    public function testWithoutTheViewerItSaysHowToInstallIt(): void
    {
        $tester = self::tester(new Plan(self::PROJECT, self::autoload(), 'Turnout\Viewer\Not\There'));

        $tester->run(['command' => 'plan'], ['decorated' => false]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString(
            'The planner comes with the viewer, a package of its own, for development: '
            . 'composer require --dev tkotosz/turnout-viewer',
            self::oneLine($tester->getDisplay()),
        );
    }

    public function testOutsideAProjectItIsRefused(): void
    {
        $tester = self::tester(new Plan(sys_get_temp_dir(), self::autoload()));

        $tester->run(['command' => 'plan'], ['decorated' => false]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString(
            'No project here (config/services.php): the planner plans in a project',
            self::oneLine($tester->getDisplay()),
        );
    }

    public function testItListensOnPort8071AsThePlannerDoes(): void
    {
        $tester = self::tester(new Plan(self::PROJECT, self::autoload()));

        $tester->run(['command' => 'help', 'command_name' => 'plan'], ['decorated' => false]);

        self::assertStringContainsString(
            '--port=PORT The port to listen on [default: 8071]',
            self::oneLine($tester->getDisplay()),
        );
    }

    private static function tester(Plan $plan): ApplicationTester
    {
        $application = new Application();
        $application->setAutoExit(false);
        $application->addCommand($plan);

        return new ApplicationTester($application);
    }

    private static function autoload(): string
    {
        return dirname(__DIR__, 2) . '/vendor/autoload.php';
    }

    private static function oneLine(string $text): string
    {
        return (string) preg_replace('/\s+/', ' ', $text);
    }
}
