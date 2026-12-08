<?php

declare(strict_types=1);

// The router `turnout view` runs PHP's built-in server with: the viewer's files, and the
// pipelines as JSON (GET /api/pipelines: their names; GET /api/pipeline?name=…: one, exported;
// GET /api/runs?name=…: its runs kept, newest first; GET /api/run?name=…&id=…: one run;
// GET /api/editor: the address opening a step's file in the editor, or null). The
// pipelines are a project's application (TURNOUT_VIEW_ROOT, its Traces keeping the runs), or
// those a file lists (TURNOUT_VIEW_FILE); a folder of runs given (TURNOUT_VIEW_TRACES) is read
// instead.

use Turnout\Kernel;
use Turnout\Pipeline\Export\PipelineExport;
use Turnout\Pipeline\Pipeline;
use Turnout\Trace\Traces;

require (string) getenv('TURNOUT_VIEW_AUTOLOAD');

$path = (string) parse_url(is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);

if (str_starts_with($path, '/api/')) {
    header('Content-Type: application/json');
    try {
        $root = (string) getenv('TURNOUT_VIEW_ROOT');
        if ($path === '/api/editor') {
            // the documents give files relative to the project: the address makes them whole
            $base = $root !== '' ? $root : (string) getcwd();
            echo json_encode(['link' => Turnout\Trace\EditorLink::template((string) getenv('TURNOUT_VIEW_EDITOR'), $base)], JSON_UNESCAPED_SLASHES);

            return true;
        }
        $folder = (string) getenv('TURNOUT_VIEW_TRACES');
        $traces = $folder === '' ? null : new Traces($folder);
        if ($root !== '') {
            $kernel = Kernel::boot($root);
            $pipelines = [$kernel->app()->describe()->name => $kernel->app()];
            $traces ??= $kernel->traces();
        } else {
            $listed = require (string) getenv('TURNOUT_VIEW_FILE');
            $pipelines = $listed instanceof Closure ? $listed() : $listed;
        }
        if (!is_array($pipelines)) {
            throw new RuntimeException('the pipelines file returns an array: name => pipeline');
        }
        if ($path === '/api/pipelines') {
            echo json_encode(array_map(strval(...), array_keys($pipelines)));

            return true;
        }
        $name = is_string($_GET['name'] ?? null) ? $_GET['name'] : '';
        if ($path === '/api/runs') {
            echo json_encode($traces === null ? [] : $traces->runs($name), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return true;
        }
        if ($path === '/api/run') {
            $trace = $traces?->trace($name, is_string($_GET['id'] ?? null) ? $_GET['id'] : '');
            if ($trace === null) {
                http_response_code(404);
            }
            echo json_encode($trace ?? ['error' => 'no such run'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return true;
        }
        $pipeline = $pipelines[$name] ?? null;
        if (!$pipeline instanceof Pipeline) {
            http_response_code(404);
            echo json_encode(['error' => "no pipeline $name"]);

            return true;
        }
        echo json_encode(PipelineExport::of($pipeline->describe(), $root !== '' ? $root : (string) getcwd()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }

    return true;
}

$dist = __DIR__ . '/../dist/viewer';
$file = realpath($dist . $path);
if ($file === false || !str_starts_with($file, (string) realpath($dist)) || !is_file($file)) {
    $file = "$dist/index.html";
}
if (!is_file($file)) {
    http_response_code(503);
    header('Content-Type: text/plain');
    echo "The viewer is not built: npm run build in the viewer\n";

    return true;
}
$types = ['html' => 'text/html', 'js' => 'text/javascript', 'css' => 'text/css', 'svg' => 'image/svg+xml', 'json' => 'application/json'];
header('Content-Type: ' . ($types[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
readfile($file);

return true;
