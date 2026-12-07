<?php

declare(strict_types=1);

// A front controller sending one response with the Emitter (PHP's built-in server runs it).

use Nyholm\Psr7\Factory\Psr17Factory;
use Turnout\Http\Emitter;

require __DIR__ . '/../../vendor/autoload.php';

$factory = new Psr17Factory();
Emitter::emit(
    $factory->createResponse(201)
        ->withHeader('Content-Type', 'text/plain; charset=utf-8')
        ->withAddedHeader('Set-Cookie', 'a=1')
        ->withAddedHeader('Set-Cookie', 'b=2')
        ->withBody($factory->createStream(str_repeat('x', 20000))),
    chunk: 4096,
);
