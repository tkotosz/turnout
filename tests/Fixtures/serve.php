<?php

declare(strict_types=1);

// A front controller in one call (PHP's built-in server runs it): the request PHP received,
// answered, sent. Nothing given: the PSR-7 implementation installed is found.

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Http\Server;
use Turnout\Http\ServerError;
use Turnout\Pipeline\NoneAccepted;
use Turnout\Pipeline\Pipeline;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

require __DIR__ . '/../../vendor/autoload.php';

$respond = new Respond();
$app = Pipeline::for(ServerRequestInterface::class, 'Served')
    ->pipe(Pipeline::choose(
        Pipeline::for(ServerRequestInterface::class, 'Greet')
            ->pipe(Route::get('/hello/{name}'))
            ->pipe(static fn (Matched $m): ResponseInterface => $respond->text(200, "Hello, {$m->params['name']}!")),
        // what the request PHP received holds: its method, query, form, a header, and its body
        Pipeline::for(ServerRequestInterface::class, 'Echo')
            ->pipe(Route::post('/echo'))
            ->pipe(static fn (Matched $m): ResponseInterface => $respond->json(200, [
                'query' => $m->request->getQueryParams(),
                'form' => $m->request->getParsedBody(),
                'header' => $m->request->getHeaderLine('X-Test'),
                'body' => (string) $m->request->getBody(),
            ])),
    ))
    ->pipeError(static fn (NoneAccepted $e): ResponseInterface => $respond->problem(404, 'Not Found'))
    ->pipeError(new ServerError($respond->text(500, 'Something broke.')));

$folder = getenv('TURNOUT_TRACES');
Server::serve($app, traces: is_string($folder) && $folder !== '' ? new Traces($folder, Keep::Every) : null);
