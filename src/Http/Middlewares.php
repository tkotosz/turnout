<?php

declare(strict_types=1);

namespace Turnout\Http;

use Psr\Http\Server\MiddlewareInterface;

/**
 * The PSR-15 middleware around the application, listed by hand: each request goes through them in
 * the order listed (the first sees it first, and sees the response last), then to the application.
 * `config/services.php` names the class listing them, `Middlewares::class => Stack::class`; the
 * container makes each one listed, so a middleware's dependencies go in its own constructor.
 *
 * For what the whole application needs and the pipeline should not carry: a correlation id read
 * from a header and kept for the logs, a tracing span, a request counter.
 */
interface Middlewares
{
    /** @return list<class-string<MiddlewareInterface>> */
    public function middlewares(): array;
}
