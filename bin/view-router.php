<?php

declare(strict_types=1);

// The router `turnout view` runs PHP's built-in server with: the viewer (tkotosz/turnout-viewer) on
// the pipelines, exported on every request, and the runs kept. The pipelines are a project's
// application and console commands (TURNOUT_VIEW_ROOT, its Traces keeping the runs), or those a
// file lists (TURNOUT_VIEW_FILE); a folder of runs given (TURNOUT_VIEW_TRACES) is read instead. A
// project's example runs (var/examples/, kept by its tests) are shown as examples.

use Turnout\Console\Tools\ProjectDocuments;
use Turnout\Viewer\Server;

require (string) getenv('TURNOUT_VIEW_AUTOLOAD');

$root = (string) getenv('TURNOUT_VIEW_ROOT');
$file = (string) getenv('TURNOUT_VIEW_FILE');
$traces = (string) getenv('TURNOUT_VIEW_TRACES');
$editor = (string) getenv('TURNOUT_VIEW_EDITOR');
new Server(
    new ProjectDocuments(
        $root !== '' ? $root : (string) getcwd(),
        $root !== '' ? null : $file,
        $traces !== '' ? $traces : null,
    ),
    $editor === '' ? null : $editor,
)->serve();

return true;
