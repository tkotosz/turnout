<?php

declare(strict_types=1);

namespace Example\Presentation\Http\RemoveUsers;

use Example\Application\RemoveUsers\Data\Removed;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 200: the users removed, by name. */
final readonly class RespondRemoved
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(Removed $removed): ResponseInterface
    {
        return $this->respond->json(200, ['removed' => $removed->names]);
    }
}
