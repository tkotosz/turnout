<?php

declare(strict_types=1);

// A stand-in for Behat (tests/Console/Tries/BehatTriesTest.php): it lists one step, and a run says
// what it was given, on both outputs; with TURNOUT_FAKE_SLEEP it never ends in time.

$arguments = array_values(array_filter(
    array_slice(is_array($_SERVER['argv'] ?? null) ? $_SERVER['argv'] : [], 1),
    is_string(...),
));
if (in_array('--definitions', $arguments, true)) {
    echo "visits | [When|*] :name visits\n";
    exit(0);
}
echo 'arguments: ', implode(' ', $arguments), "\n";
echo 'TURNOUT_EXAMPLES: ', getenv('TURNOUT_EXAMPLES'), "\n";
echo 'BEHAT_PARAMS: ', getenv('BEHAT_PARAMS'), "\n";
echo 'inherited: ', getenv('TURNOUT_FAKE_INHERITED'), "\n";
fwrite(STDERR, "on the error output\n");
if (getenv('TURNOUT_FAKE_SLEEP') === '1') {
    sleep(5);
}
