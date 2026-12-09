<?php

declare(strict_types=1);

namespace Turnout\Http;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Routing\OtherMethod;
use Turnout\Pipeline\NoneAccepted;

/**
 * 404: no route takes the request (`choose` gave `NoneAccepted`). Answered with a problem; 405
 * with `Allow` when routes have its path for other methods (`OtherMethod`).
 */
final readonly class NoSuchRoute
{
    public function __construct(private Respond $respond = new Respond())
    {
    }

    public function __invoke(NoneAccepted $e): ResponseInterface
    {
        $allowed = [];
        foreach ($e->declined as $declined) {
            if ($declined->because instanceof OtherMethod) {
                $allowed[] = $declined->because->allowed;
                if ($declined->because->allowed === 'GET') {
                    $allowed[] = 'HEAD';
                }
            }
        }
        if ($allowed === []) {
            return $this->respond->problem(404, 'Not Found');
        }
        $allowed = array_values(array_unique($allowed));
        sort($allowed);

        return $this->respond->problem(405, 'Method Not Allowed')->withHeader('Allow', implode(', ', $allowed));
    }

    /** its title, for people reading the flow */
    public function __toString(): string
    {
        return 'No such route';
    }
}
