<?php

declare(strict_types=1);

namespace Turnout\Tests\Fixtures\Behat;

use Behat\Behat\Context\Context;
use Behat\Behat\Hook\Scope\BeforeScenarioScope;
use Behat\Gherkin\Node\ExampleNode;
use Behat\Hook\BeforeScenario;

/** The label of the runs a scenario keeps: `<Feature> › <Scenario>`, an outline's row its values added. */
final readonly class ExampleContext implements Context
{
    public function __construct(private CurrentExample $current)
    {
    }

    #[BeforeScenario]
    public function name(BeforeScenarioScope $scope): void
    {
        $scenario = $scope->getScenario();
        $title = $scenario->getTitle();
        if ($scenario instanceof ExampleNode) {
            $values = [];
            foreach ($scenario->getTokens() as $name => $value) {
                $values[] = "$name: \"$value\"";
            }
            $title = $scenario->getOutlineTitle() . ' (' . implode(', ', $values) . ')';
        }
        $this->current->label = $scope->getFeature()->getTitle() . ' › ' . $title;
    }
}
