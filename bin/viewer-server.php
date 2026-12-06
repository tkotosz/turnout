<?php

declare(strict_types=1);

// The router `pipeline view` runs PHP's built-in server with: the viewer's files, and the
// pipelines as JSON (GET /api/pipelines: their names; GET /api/pipeline?name=…: one, exported).

use Pipeline\Picture\Export;
use Pipeline\Pipeline;

require (string) getenv('PIPELINE_AUTOLOAD');

$path = (string) parse_url(is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);

if (str_starts_with($path, '/api/')) {
    header('Content-Type: application/json');
    try {
        $listed = require (string) getenv('PIPELINE_FILE');
        $pipelines = $listed instanceof Closure ? $listed() : $listed;
        if (!is_array($pipelines)) {
            throw new RuntimeException('the pipelines file returns an array: name => pipeline');
        }
        if ($path === '/api/pipelines') {
            echo json_encode(array_map(strval(...), array_keys($pipelines)));

            return true;
        }
        $name = is_string($_GET['name'] ?? null) ? $_GET['name'] : '';
        $pipeline = $pipelines[$name] ?? null;
        if (!$pipeline instanceof Pipeline) {
            http_response_code(404);
            echo json_encode(['error' => "no pipeline $name"]);

            return true;
        }
        echo json_encode(Export::of($pipeline->describe()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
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
