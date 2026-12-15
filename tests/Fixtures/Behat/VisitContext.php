<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Behat;

use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** The steps of the tries' tests: each kind of pattern, and each kind of argument. */
final class VisitContext implements Context
{
    private int $last = 0;

    public function __construct(private readonly Visits $visits, private readonly Pipelines $pipelines)
    {
    }

    #[Given(':name has visited :times time(s)')]
    public function hasVisited(string $name, int $times): void
    {
        for ($visit = 1; $visit <= $times; $visit++) {
            $this->visits->count($name);
        }
    }

    /** Each row a name and how many times it visited. */
    #[Given('/^these visits were counted:$/')]
    public function theseVisits(TableNode $table): void
    {
        foreach ($table->getColumnsHash() as $row) {
            $this->hasVisited((string) $row['name'], (int) $row['times']);
        }
    }

    #[When(':name visits')]
    public function visits(string $name): void
    {
        $visit = $this->pipelines->run(Visit::class, new Visitor($name));
        if ($visit instanceof BrokenPipe) {
            throw $visit->exception;
        }
        $this->last = $visit;
    }

    #[When('/^"([^"]*)" visits, writing:$/')]
    public function visitsWriting(string $name, PyStringNode $note): void
    {
        if (trim($note->getRaw()) === '') {
            throw new RuntimeException('nothing written');
        }
        $this->visits($name);
    }

    #[Then('it is visit/visits number :number')]
    public function itIsVisit(int $number): void
    {
        if ($this->last !== $number) {
            throw new RuntimeException("it is visit number $this->last");
        }
    }

    #[Then('/^(?P<name>[\w ]+) has (\d+) visits? counted$/')]
    public function hasCounted(string $name, int $count): void
    {
        if ($this->visits->of($name) !== $count) {
            throw new RuntimeException("$name has {$this->visits->of($name)} visits counted");
        }
    }
}
