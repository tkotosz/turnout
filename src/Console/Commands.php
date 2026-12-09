<?php

declare(strict_types=1);

namespace Turnout\Console;

/**
 * The application's console commands: the classes making them, each marked `#[Command]` (see
 * there). `config/services.php` names the class listing them, `Commands::class => Cli::class`,
 * and `vendor/bin/turnout` lists them beside the framework's tools.
 */
interface Commands
{
    /** @return list<class-string> */
    public function commands(): array;
}
