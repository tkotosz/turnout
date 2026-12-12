<?php

declare(strict_types=1);

namespace Turnout\Testing;

use LogicException;
use Tkotosz\Types\Type;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Pipeline;

/**
 * A stand-in for a use case (or any class that makes a pipeline), for a test running the way in
 * that names it: it gives what the test says, whatever command it is run on, and keeps the
 * command it was given. With `Pipelines::with([SignUp::class => $standIn])`, an endpoint's test
 * checks only the endpoint's own work: the request read into the command (`received()`), and the
 * result and each error answered, each reached by what the stand-in gives.
 *
 * What a stand-in gives isn't checked against what the use case really gives: the application
 * tests are the authority on that.
 */
final class StandIn
{
    private bool $ran = false;

    private mixed $received = null;

    private function __construct(private readonly mixed $result)
    {
    }

    /** Gives this value, or this domain error (on the error track), whatever command it is run on. */
    public static function giving(mixed $result): self
    {
        return new self($result);
    }

    /**
     * The pipeline standing in: it takes anything, keeps it, and gives the result.
     *
     * @return Pipeline<mixed, mixed, DomainError>
     */
    public function pipeline(): Pipeline
    {
        return Pipeline::for(Type::mixed(), 'Stand-in')->pipe(function (mixed $command): mixed {
            $this->ran = true;
            $this->received = $command;

            return $this->result;
        });
    }

    /**
     * The command it was run on.
     *
     * @throws LogicException when it never ran: the way in didn't reach the use case
     */
    public function received(): mixed
    {
        if (!$this->ran) {
            throw new LogicException('The stand-in never ran: the way in didn\'t reach the use case');
        }

        return $this->received;
    }
}
