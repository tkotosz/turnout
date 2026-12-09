<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** `turnout serve`: the project in the folder, served by PHP's built-in server. */
#[AsCommand('serve', 'Serves the project with PHP\'s built-in server', help: 'Run in a project\'s folder: public/index.php answers every request.')]
final readonly class Serve
{
    public function __construct(private string $folder)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option('The port to listen on')] int $port = 8000): int
    {
        if (!is_file("$this->folder/public/index.php")) {
            $io->getErrorStyle()->error('No public/index.php here: serve runs in a project\'s folder');

            return Command::FAILURE;
        }
        $io->writeln("The project, on http://127.0.0.1:$port (Ctrl+C to stop)");
        passthru(sprintf('%s -S 127.0.0.1:%d -t %s %s', escapeshellarg(PHP_BINARY), $port, escapeshellarg("$this->folder/public"), escapeshellarg("$this->folder/public/index.php")), $code);

        return $code;
    }
}
