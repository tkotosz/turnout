<?php

declare(strict_types=1);

// The router `turnout view` runs PHP's built-in server with: the viewer (tkotosz/turnout-viewer) on
// the pipelines, exported on every request, and the runs kept. The pipelines are a project's
// application and console commands (TURNOUT_VIEW_ROOT, its Traces keeping the runs), or those a
// file lists (TURNOUT_VIEW_FILE); a folder of runs given (TURNOUT_VIEW_TRACES) is read instead.

use Turnout\Console\Tools\ProjectDocuments;
use Turnout\Console\Tools\ProjectPipelines;
use Turnout\Kernel;
use Turnout\Viewer\Answer;
use Turnout\Viewer\Server;

require (string) getenv('TURNOUT_VIEW_AUTOLOAD');

$root = (string) getenv('TURNOUT_VIEW_ROOT');
$traces = (string) getenv('TURNOUT_VIEW_TRACES');
$editor = (string) getenv('TURNOUT_VIEW_EDITOR');
try {
    if ($root !== '') {
        $kernel = Kernel::boot($root);
        $pipelines = $kernel->pipelines();
        $traces = $traces !== '' ? $traces : $kernel->traces()?->folder();
    } else {
        $pipelines = ProjectPipelines::fromFile((string) getenv('TURNOUT_VIEW_FILE'));
    }
} catch (Throwable $exception) {
    $answer = Answer::json(500, ['error' => $exception->getMessage()]);
    http_response_code($answer->status);
    header("Content-Type: $answer->contentType");
    echo $answer->body;

    return true;
}
new Server(
    new ProjectDocuments($pipelines, $root !== '' ? $root : (string) getcwd(), $traces !== '' ? $traces : null),
    $editor === '' ? null : $editor,
)->serve();

return true;
