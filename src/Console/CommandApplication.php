<?php

declare(strict_types=1);

namespace Turnout\Console;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command as SymfonyCommand;
use Symfony\Component\Console\Command\HelpCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\CommandInvocation;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Show how to explore application commands in the text list and top-level help only. */
final class CommandApplication extends Application
{
    private string $guide = '';

    public function showGuide(?string $documentation): void
    {
        $binary = CommandInvocation::formatEscaped();
        $this->guide = <<<TEXT
            <comment>Exploring application commands:</comment>
              <info>$binary <command> --help</info>      Show arguments and options
              <info>$binary <command> --pipeline</info>  Inspect steps and error handlers without running the command
              <info>$binary <command> --steps</info>     Run the command and show step timings on standard error
            TEXT;
        if ($documentation !== null) {
            $this->guide .= "\n\n<comment>Documentation:</comment> " . OutputFormatter::escape($documentation);
        }
    }

    /** Symfony uses this for the text list, including the default invocation. */
    public function getHelp(): string
    {
        return parent::getHelp() . ($this->guide === '' ? '' : "\n\n" . $this->guide);
    }

    /** Symfony routes bare --help to help list, and command --help to the same HelpCommand. */
    protected function doRunCommand(SymfonyCommand $command, InputInterface $input, OutputInterface $output): int
    {
        $code = parent::doRunCommand($command, $input, $output);
        if (
            $command instanceof HelpCommand && $this->guide !== ''
            && $input->getOption('format') === 'txt' && !$input->getOption('raw')
            && in_array($input->getFirstArgument(), ['help', 'list'], true)
            && in_array($input->getArgument('command_name'), ['help', 'list'], true)
        ) {
            $output->writeln("\n" . $this->guide);
        }

        return $code;
    }
}
