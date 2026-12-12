<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Turnout\Console\Terminal;

/** The terminal a step's questions are asked on: someone there to answer, or not. */
final class TerminalTest extends TestCase
{
    public function testAYesOrNoQuestionIsAskedNoByDefault(): void
    {
        $style = new RecordingStyle([true]);

        self::assertTrue(new Terminal(new ArrayInput([]), $style)->confirm('Sure?'));
        self::assertCount(1, $style->asked);
        self::assertFalse($style->asked[0]->getDefault(), 'no, unless the question says otherwise');
    }

    public function testWithoutSomeoneThereNothingIsAskedAndYesIsNotAssumed(): void
    {
        $input = new ArrayInput([]);
        $input->setInteractive(false);
        $style = new RecordingStyle([true]);

        self::assertNull(new Terminal($input, $style)->confirm('Sure?'));
        self::assertSame([], $style->asked);
    }
}
