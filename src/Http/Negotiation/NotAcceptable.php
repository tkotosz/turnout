<?php

declare(strict_types=1);

namespace Turnout\Http\Negotiation;

use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 406: a request taking none of the media types there are (`NoAcceptableType`). A problem listing them. */
final readonly class NotAcceptable
{
    public function __construct(private Respond $respond = new Respond())
    {
    }

    public function __invoke(NoAcceptableType $e): ResponseInterface
    {
        return $this->respond->problem(
            406,
            'Not Acceptable',
            'This can be answered in: ' . implode(', ', $e->available) . '.',
            extensions: ['available' => $e->available],
        );
    }

    /** its title, for people reading the flow */
    public function __toString(): string
    {
        return 'Not acceptable';
    }
}
