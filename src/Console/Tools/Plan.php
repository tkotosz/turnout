<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Turnout\Environment;
use Turnout\Viewer\Planner\Planner;

/**
 * `turnout plan`: the planner (it comes with tkotosz/turnout-viewer, installed for development),
 * served by PHP's built-in server on the project: a new pipeline planned on a board, its steps
 * picked from the project's components, then its code written once. Refused when the project's
 * `APP_ENV`, read as the kernel reads it (`Environment`), is `prod`, as it is with no `.env` and
 * no `APP_ENV` (the refusal then says how to set it for the command alone).
 */
#[AsCommand(
    'plan',
    'Serves the planner on the project: a new pipeline planned on a board, then its code written',
    help: 'In a project\'s folder: its components found in its own namespaces (autoload.psr-4 of its '
        . 'composer.json), the drafts kept in var/planner/, Generate writing the pipeline\'s class and an '
        . 'empty class for each new component, then the project\'s phpcbf and PHPStan run on them. '
        . 'It writes code once and never edits it. For development: refused when APP_ENV is prod. '
        . 'Needs tkotosz/turnout-viewer (composer require --dev tkotosz/turnout-viewer).',
)]
final readonly class Plan
{
    /**
     * @param string $autoload Composer's autoloader, which the planner's server loads
     * @param class-string|string $planner the planner's class: a test names one that is not there
     */
    public function __construct(
        private string $folder,
        private string $autoload,
        private string $planner = Planner::class,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('The port to listen on')] int $port = 8071,
    ): int {
        if (!class_exists($this->planner)) {
            $io->getErrorStyle()->error(
                'The planner comes with the viewer, a package of its own, for development: '
                . 'composer require --dev tkotosz/turnout-viewer',
            );

            return Command::FAILURE;
        }
        if (!is_file("$this->folder/config/services.php")) {
            $io->getErrorStyle()->error('No project here (config/services.php): the planner plans in a project');

            return Command::FAILURE;
        }
        if (Environment::of($this->folder)->isProduction()) {
            $io->getErrorStyle()->error(
                is_file("$this->folder/.env")
                    ? 'The planner is for development, and this project\'s APP_ENV is prod (or not set): '
                        . 'set it in .env, APP_ENV=dev'
                    // no .env: nothing to edit, so say how to set it for this command alone too
                    : 'The planner is for development, and this project has no .env and no APP_ENV, which '
                        . 'reads as prod: start it with APP_ENV=dev vendor/bin/turnout plan, or add a .env '
                        . 'with APP_ENV=dev',
            );

            return Command::FAILURE;
        }

        // it tells where it listens, and is stopped with this command, never left running on its own
        return Planner::start($this->folder, $port, $this->autoload);
    }
}
