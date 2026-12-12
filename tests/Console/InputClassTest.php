<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Completion\CompletionInput;
use Symfony\Component\Console\Completion\CompletionSuggestions;
use Symfony\Component\Console\Completion\Suggestion;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StringInput;
use Turnout\Console\InputClass;

// Input classes for InputClassTest: one a command line gives, and some it cannot.

final class InputClassTest extends TestCase
{
    public function testTheDefinitionComesFromTheConstructorsParameters(): void
    {
        $definition = new InputDefinition(InputClass::of(Order::class)->definition());

        self::assertSame(['item', 'quantity'], array_keys($definition->getArguments()));
        self::assertTrue($definition->getArgument('item')->isRequired());
        self::assertSame(1, $definition->getArgument('quantity')->getDefault(), 'a default: optional');
        self::assertSame(
            ['size', 'at-the-door', 'with'],
            array_keys($definition->getOptions()),
            "the parameter's name in kebab case, or the attribute's",
        );
        self::assertTrue($definition->getOption('size')->isValueRequired());
        self::assertFalse($definition->getOption('at-the-door')->acceptValue(), 'a bool: a flag');
        self::assertSame('d', $definition->getOption('at-the-door')->getShortcut());
        self::assertTrue($definition->getOption('with')->isArray());
        self::assertSame('Leave it at the door', $definition->getOption('at-the-door')->getDescription());
    }

    public function testABackedEnumsValuesAreSuggested(): void
    {
        $size = array_values(array_filter(
            InputClass::of(Order::class)->definition(),
            static fn (InputArgument|InputOption $made): bool => $made->getName() === 'size',
        ))[0];

        self::assertInstanceOf(InputOption::class, $size);
        $suggestions = new CompletionSuggestions();
        $size->complete(new CompletionInput(), $suggestions);
        self::assertSame(
            ['s', 'l'],
            array_map(static fn (Suggestion $one): string => $one->getValue(), $suggestions->getValueSuggestions()),
        );
    }

    public function testAClassWithoutAConstructorTakesNothing(): void
    {
        self::assertSame([], InputClass::of(NoArguments::class)->definition());
    }

    public function testAProblemIsToldByTheArgumentsNameOneInAListByItsPlace(): void
    {
        $input = InputClass::of(Counts::class);
        $typed = new StringInput('x 1 many');
        $typed->bind(new InputDefinition($input->definition()));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/^first-count: .*\ncounts\.1: /s');
        $input->read($typed);
    }

    public function testTheObjectIsBuiltFromWhatWasTypedReadAsTheTypesAsk(): void
    {
        $input = InputClass::of(Order::class);
        $typed = new StringInput('tea 2 --size l -d --with milk --with sugar');
        $typed->bind(new InputDefinition($input->definition()));

        self::assertEquals(new Order('tea', 2, Size::Large, true, ['milk', 'sugar']), $input->read($typed));
    }

    public function testDefaultsFillWhatWasNotTyped(): void
    {
        $input = InputClass::of(Order::class);
        $typed = new StringInput('tea');
        $typed->bind(new InputDefinition($input->definition()));

        self::assertEquals(new Order('tea'), $input->read($typed));
    }

    public function testWhatCannotBeReadIsAUsageErrorByName(): void
    {
        $input = InputClass::of(Order::class);
        $typed = new StringInput('tea many --size huge');
        $typed->bind(new InputDefinition($input->definition()));

        try {
            $input->read($typed);
            self::fail('read');
        } catch (InvalidArgumentException $e) {
            self::assertSame(2, $e->getCode(), 'exit code 2: used wrongly');
            self::assertSame(
                "quantity: The value given is not a valid integer.\n"
                . "--size: The value given does not match any of 's', 'l'.",
                $e->getMessage(),
                'the value itself never repeated',
            );
        }
    }

    /** @return iterable<string, array{class-string, string}> */
    public static function notFromACommandLine(): iterable
    {
        yield 'a parameter not marked' => [
            Unmarked::class,
            'Unmarked::$item: a command\'s input is promoted constructor parameters, '
            . 'each marked #[Argument] or #[Option]',
        ];
        yield 'a flag as an argument' => [
            FlagArgument::class,
            'FlagArgument::$quick: a flag is an #[Option], not an #[Argument]',
        ];
        yield 'an option without a default' => [
            OptionWithoutDefault::class,
            'OptionWithoutDefault::$size: an option has a default (a flag\'s is false)',
        ];
        yield 'a union' => [Union::class, 'Union::$id: an argument or option has one type (or a nullable one)'];
        yield 'not promoted' => [NotPromoted::class, 'NotPromoted::$name: a command\'s input is promoted constructor'];
    }

    /** @param class-string $class */
    #[DataProvider('notFromACommandLine')]
    public function testAParameterACommandLineCannotGiveIsRefusedNamingIt(string $class, string $message): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);

        InputClass::of($class);
    }
}
