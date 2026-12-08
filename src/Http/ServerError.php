<?php

declare(strict_types=1);

namespace Turnout\Http;

use Psr\Http\Message\ResponseInterface;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NoThrow;

/**
 * The last handler of an application: something broke (an exception became a BrokenPipe), and the
 * client gets the response prepared for it: a 500 problem, or the one given
 * (`new ServerError($respond->text(500, 'Something broke.'))`). It returns that response and calls
 * nothing, so PHPStan can tell it throws nothing, and the application ends with no error left:
 * making a response (a PSR-17 factory) is not code that says it throws nothing, so it is done
 * before, not here.
 */
final readonly class ServerError
{
    private ResponseInterface $response;

    public function __construct(?ResponseInterface $response = null)
    {
        $this->response = $response ?? new Respond()->problem(500, 'Something broke');
    }

    #[NoThrow]
    public function __invoke(BrokenPipe $broken): ResponseInterface
    {
        return $this->response;
    }

    /** its title, for people reading the flow */
    public function __toString(): string
    {
        return 'Something broke';
    }
}
