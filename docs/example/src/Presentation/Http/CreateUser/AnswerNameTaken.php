<?php

declare(strict_types=1);

namespace Example\Presentation\Http\CreateUser;

use Example\Domain\NameTaken;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 409: the name is taken. */
final readonly class AnswerNameTaken
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(NameTaken $e): ResponseInterface
    {
        return $this->respond->problem(409, 'Name taken', "$e->name is taken.");
    }
}
