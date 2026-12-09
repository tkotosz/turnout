<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

/**
 * A program run in the foreground (PHP's built-in server, for `serve` and `view`), on the
 * terminal's input and output, and stopped with this process: Ctrl+C, a SIGTERM or a SIGHUP sent
 * here is sent on to it, so it never keeps running on its own. Without the pcntl extension only
 * Ctrl+C in the terminal stops both (it reaches the whole process group).
 */
final class Foreground
{
    private function __construct()
    {
    }

    /**
     * @param non-empty-list<string> $command the program and its arguments (no shell)
     * @return int its exit code; 128 + the signal when a signal ended it
     */
    public static function run(array $command): int
    {
        $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes);
        if ($process === false) {
            return 1;
        }
        $signals = function_exists('pcntl_signal') ? [\SIGINT, \SIGTERM, \SIGHUP] : [];
        $before = [];
        $async = $signals === [] ? false : pcntl_async_signals(true);
        foreach ($signals as $signal) {
            $before[$signal] = pcntl_signal_get_handler($signal);
            pcntl_signal($signal, static fn (int $signal): bool => proc_terminate($process, $signal));
        }
        try {
            // the status of an ended process is given once: the call that sees it end keeps it
            while (($status = proc_get_status($process))['running']) {
                usleep(50_000);
            }
        } finally {
            foreach ($before as $signal => $handler) {
                pcntl_signal($signal, $handler);
            }
            if ($signals !== []) {
                pcntl_async_signals($async);
            }
        }
        proc_close($process);

        return $status['signaled'] ? 128 + $status['termsig'] : $status['exitcode'];
    }
}
