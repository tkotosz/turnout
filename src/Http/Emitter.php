<?php

declare(strict_types=1);

namespace Turnout\Http;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/** Sends a response from a front controller: its status, its headers, its body in chunks. */
final class Emitter
{
    /** @throws RuntimeException when output has already started (headers can no longer be sent) */
    public static function emit(ResponseInterface $response, int $chunk = 8192): void
    {
        if (headers_sent($file, $line)) {
            throw new RuntimeException("The response cannot be sent: output started at $file:$line");
        }
        $status = $response->getStatusCode();
        header(
            sprintf('HTTP/%s %d %s', $response->getProtocolVersion(), $status, $response->getReasonPhrase()),
            true,
            $status,
        );
        foreach ($response->getHeaders() as $name => $values) {
            // the first value replaces a header PHP set; every Set-Cookie is a header of its own
            $replace = strtolower((string) $name) !== 'set-cookie';
            foreach ($values as $value) {
                header("$name: $value", $replace, $status);
                $replace = false;
            }
        }
        $body = $response->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }
        while (!$body->eof()) {
            echo $body->read(max(1, $chunk));
            // a body written as it comes reaches the client as it comes
            flush();
        }
    }
}
