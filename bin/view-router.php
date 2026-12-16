<?php

declare(strict_types=1);

// The router `turnout view` runs PHP's built-in server with: the viewer (tkotosz/turnout-viewer) on
// the pipelines, exported on every request, and the runs kept. The pipelines are a project's
// application and console commands (TURNOUT_VIEW_ROOT, its Traces keeping the runs), or those a
// file lists (TURNOUT_VIEW_FILE); a folder of runs given (TURNOUT_VIEW_TRACES) is read instead. A
// project's example runs (var/examples/, kept by its tests) and tries (var/tries/) are shown as
// examples. A project with Behat tries scenarios (TURNOUT_VIEW_TRIES), and one with PsySH runs
// pieces of code in the scratchpad (TURNOUT_VIEW_SCRATCHPAD), only asked from the viewer's own page.

use Turnout\Console\Tools\ProjectDocuments;
use Turnout\Console\Tools\Scratchpad\ShellScratchpad;
use Turnout\Console\Tools\Tries\BehatTries;
use Turnout\Console\Tools\Tries\LocalRequest;
use Turnout\Viewer\Server;

require (string) getenv('TURNOUT_VIEW_AUTOLOAD');

$root = (string) getenv('TURNOUT_VIEW_ROOT');
$file = (string) getenv('TURNOUT_VIEW_FILE');
$traces = (string) getenv('TURNOUT_VIEW_TRACES');
$editor = (string) getenv('TURNOUT_VIEW_EDITOR');
$tries = $root !== '' && getenv('TURNOUT_VIEW_TRIES') === '1';
$scratchpad = $root !== '' && getenv('TURNOUT_VIEW_SCRATCHPAD') === '1';
$path = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
$refused = match (true) {
    LocalRequest::allowed($_SERVER) => null,
    $tries && str_starts_with($path, '/api/try')
        => 'a try is run from the viewer\'s own page, at 127.0.0.1 or localhost',
    $scratchpad && str_starts_with($path, '/api/scratch')
        => 'the scratchpad runs code for the viewer\'s own page only, at 127.0.0.1 or localhost',
    default => null,
};
if ($refused !== null) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['error' => $refused]);

    return true;
}
new Server(
    new ProjectDocuments(
        $root !== '' ? $root : (string) getcwd(),
        $root !== '' ? null : $file,
        $traces !== '' ? $traces : null,
    ),
    $editor === '' ? null : $editor,
    tries: $tries ? new BehatTries($root) : null,
    scratchpad: $scratchpad ? new ShellScratchpad($root) : null,
)->serve();

return true;
