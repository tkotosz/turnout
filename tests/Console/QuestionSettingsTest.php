<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\Question;
use Turnout\Console\InputClass;

/** What a question is asked with: every setting of Symfony's `#[Ask]` and `#[AskChoice]` kept. */
final class QuestionSettingsTest extends TestCase
{
    /** @var list<Question> */
    private array $asked;

    protected function setUp(): void
    {
        $input = InputClass::of(Settings::class);
        $style = new RecordingStyle(['x', 'a', 's', 's', null, ['a']]);
        $typed = new ArrayInput([]);
        $typed->bind(new InputDefinition($input->definition()));
        $input->ask($typed, $style);
        $this->asked = $style->asked;
    }

    public function testAnAskedArgumentKeepsItsSettings(): void
    {
        $code = $this->asked[0];

        self::assertSame(
            ['Code?', true, true, false, 30, 2],
            [
                $code->getQuestion(),
                $code->isHidden(),
                $code->isMultiline(),
                $code->isTrimmable(),
                $code->getTimeout(),
                $code->getMaxAttempts(),
            ],
        );
    }

    public function testAChoiceKeepsItsSettingsAndOnlyItsTextChoices(): void
    {
        $room = $this->asked[1];

        self::assertInstanceOf(ChoiceQuestion::class, $room);
        self::assertEquals(['a' => 'Attic', 'c' => new Label('Cellar')], $room->getChoices(), 'a list is not a choice');
        self::assertSame([false, '>> ', 3], [$room->isMultiselect(), $room->getPrompt(), $room->getMaxAttempts()]);
        $validator = $room->getValidator();
        self::assertNotNull($validator);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('No room z');
        $validator('z');
    }

    public function testAChoiceForAListTakesSeveral(): void
    {
        $rooms = $this->asked[5];

        self::assertInstanceOf(ChoiceQuestion::class, $rooms);
        self::assertTrue($rooms->isMultiselect());
    }

    public function testABackedEnumsCasesAreTheChoicesUnlessSomeAreGiven(): void
    {
        $size = $this->asked[2];
        $maybe = $this->asked[3];

        self::assertInstanceOf(ChoiceQuestion::class, $size);
        self::assertInstanceOf(ChoiceQuestion::class, $maybe);
        self::assertSame(['s' => 'Small only'], $size->getChoices());
        self::assertSame(['s' => 'Small', 'l' => 'Large'], $maybe->getChoices(), 'a nullable enum too');
    }

    public function testANullableArgumentsAnswerMayBeNothing(): void
    {
        $validator = $this->asked[4]->getValidator();

        self::assertNotNull($validator);
        self::assertNull($validator(null));
        $this->expectException(InvalidArgumentException::class);
        $validator('many');
    }
}
