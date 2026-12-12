<?php

declare(strict_types=1);

namespace Turnout\Console;

use BackedEnum;
use Closure;
use CuyZ\Valinor\Mapper\MappingError;
use CuyZ\Valinor\MapperBuilder;
use LogicException;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use Stringable;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Ask;
use Symfony\Component\Console\Attribute\AskChoice;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Turnout\Mapping\Problems;

/**
 * A command's input class: its constructor's promoted parameters are the command's arguments and
 * options, marked with Symfony's `#[Argument]` and `#[Option]`. What the attribute leaves out
 * comes from the parameter:
 *
 * - the name: the attribute's, or the parameter's in kebab case (`$dryRun`: `--dry-run`);
 * - an argument with a default is optional; an `array` argument takes the rest of the words;
 * - a `bool` option is a flag (its default false); an `array` option is given again for each
 *   value (`--role admin --role dev`); every other option takes a value, and has a default;
 * - a backed enum's values are suggested for completion.
 *
 * An argument may also be asked for when it was not typed: Symfony's `#[Ask]` (a question; its
 * `hidden` for a password) or `#[AskChoice]` (a choice, of its choices or a backed enum's values;
 * several for an `array`) beside its `#[Argument]`. The questions are asked before the pipeline
 * runs, only when the terminal can answer (not with `--no-interaction`), and an answer is taken as
 * if it had been typed. An answer its type cannot take is asked again, the problem said.
 *
 * The object is built from what was typed with Valinor, which reads the text as the types ask
 * (`--limit 5` for an `int`); what it cannot read is a usage error (exit code 2), the problems by
 * name. Only Symfony's public API is used: the attributes' public properties, `InputArgument` and
 * `InputOption`.
 *
 * @template-covariant T of object
 */
final readonly class InputClass
{
    /**
     * @param class-string<T> $class
     * @param list<InputArgument|InputOption> $definition
     * @param array<string, array{string, bool}> $names the parameter's name → the name typed, and whether it is
     *                                                  an option
     * @param array<string, array{Ask|AskChoice, string}> $questions an argument's name → its question, and the type
     *                                                               its answer is read as
     */
    private function __construct(
        private string $class,
        private array $definition,
        private array $names,
        private array $questions,
    ) {
    }

    /**
     * @template C of object
     * @param class-string<C> $class
     * @return self<C>
     * @throws LogicException when a parameter is not one a command line can give (named in the message)
     */
    public static function of(string $class): self
    {
        $definition = [];
        $names = [];
        $questions = [];
        foreach (new ReflectionClass($class)->getConstructor()?->getParameters() ?? [] as $parameter) {
            $where = "$class::\${$parameter->getName()}";
            $type = $parameter->getType();
            if (!$type instanceof ReflectionNamedType) {
                throw new LogicException("$where: an argument or option has one type (or a nullable one)");
            }
            $argument = ($parameter->getAttributes(Argument::class)[0] ?? null)?->newInstance();
            $option = ($parameter->getAttributes(Option::class)[0] ?? null)?->newInstance();
            $made = match (true) {
                !$parameter->isPromoted() => null,
                $argument !== null && $option === null => self::argument(
                    $argument,
                    $parameter,
                    $type->getName(),
                    $where,
                ),
                $option !== null && $argument === null => self::option($option, $parameter, $type->getName(), $where),
                default => null,
            };
            if ($made === null) {
                throw new LogicException(
                    "$where: a command's input is promoted constructor parameters, "
                    . "each marked #[Argument] or #[Option]",
                );
            }
            $definition[] = $made;
            $names[$parameter->getName()] = [$made->getName(), $made instanceof InputOption];
            $question = self::question($parameter, $type, $made, $where);
            if ($question !== null) {
                $questions[$made->getName()] = [
                    $question,
                    ($type->allowsNull() && $type->getName() !== 'mixed' ? '?' : '') . $type->getName(),
                ];
            }
        }

        return new self($class, $definition, $names, $questions);
    }

    /**
     * The command's arguments and options, for Symfony's help, usage line and parsing.
     *
     * @return list<InputArgument|InputOption>
     */
    public function definition(): array
    {
        return $this->definition;
    }

    /**
     * Asks for each argument with a question that was not typed, and takes the answer as typed.
     * Symfony calls it before reading, when the terminal can answer.
     */
    public function ask(InputInterface $input, SymfonyStyle $io): void
    {
        foreach ($this->questions as $name => [$attribute, $type]) {
            if (!in_array($input->getArgument($name), [null, []], true)) {
                continue;
            }
            $question = $attribute instanceof Ask ? self::asked($attribute, $type) : self::chosen($attribute, $type);
            if ($type === 'array' && $attribute instanceof Ask) {
                $answer = [];
                while (!in_array($given = $io->askQuestion($question), [null, ''], true)) {
                    $answer[] = $given;
                }
            } else {
                $answer = $io->askQuestion($question);
            }
            $input->setArgument($name, $answer);
        }
    }

    /**
     * The input object, from what was typed (Symfony has parsed it on this class's definition).
     *
     * @return T
     * @throws InvalidArgumentException when a value cannot be read as its type: the problems by name, exit code 2
     */
    public function read(InputInterface $input): object
    {
        $values = [];
        foreach ($this->names as $parameter => [$name, $isOption]) {
            $values[$parameter] = $isOption ? $input->getOption($name) : $input->getArgument($name);
        }
        try {
            return new MapperBuilder()->allowScalarValueCasting()->mapper()->map($this->class, $values);
        } catch (MappingError $error) {
            $lines = [];
            foreach (Problems::of($error) as $parameter => $problem) {
                $name = $this->names[$parameter][0] ?? (string) $parameter;
                $isOption = $this->names[$parameter][1] ?? false;
                $lines[] = ($isOption ? "--$name" : $name) . ": $problem";
            }
            throw new InvalidArgumentException(implode("\n", $lines), Outcome::INVALID);
        }
    }

    /**
     * The parameter's question, if it has one.
     *
     * @throws LogicException when the question cannot be asked (on an option, or a choice without choices)
     */
    private static function question(
        ReflectionParameter $parameter,
        ReflectionNamedType $type,
        InputArgument|InputOption $made,
        string $where,
    ): Ask|AskChoice|null {
        $ask = ($parameter->getAttributes(Ask::class)[0] ?? null)?->newInstance();
        $choice = ($parameter->getAttributes(AskChoice::class)[0] ?? null)?->newInstance();
        $question = $ask ?? $choice;
        if ($question === null) {
            return null;
        }
        if ($made instanceof InputOption || ($ask !== null && $choice !== null)) {
            throw new LogicException(
                "$where: an #[Argument] may have one question, #[Ask] or #[AskChoice]; an option is not asked for",
            );
        }
        if ($ask !== null && $type->getName() === 'array' && $ask->default !== null) {
            throw new LogicException(
                "$where: an array argument's question has no default (an empty answer ends the list)",
            );
        }
        if ($choice !== null && $choice->choices === [] && !is_subclass_of($type->getName(), BackedEnum::class)) {
            throw new LogicException("$where: #[AskChoice] needs its choices, or a backed enum as the type");
        }

        return $question;
    }

    /** `#[Ask]` as a question: its answer checked as its type is, unless it has its own validator. */
    private static function asked(Ask $ask, string $type): Question
    {
        $question = new Question($ask->question, $ask->default);
        $question->setHidden($ask->hidden);
        $question->setMultiline($ask->multiline);
        $question->setTrimmable($ask->trimmable);
        $question->setTimeout($ask->timeout);
        $question->setMaxAttempts($ask->maxAttempts);
        if ($ask->normalizer !== null) {
            $question->setNormalizer($ask->normalizer);
        }
        $question->setValidator($ask->validator ?? ($type === 'array' ? null : self::readAs($type)));
        if ($ask->constraints !== []) {
            $question->setConstraints($ask->constraints);
        }

        return $question;
    }

    /**
     * `#[AskChoice]` as a question: its choices, or the backed enum's cases (each by its value, the
     * answer); several for an `array`.
     */
    private static function chosen(AskChoice $choice, string $type): ChoiceQuestion
    {
        $choices = $choice->choices instanceof Closure ? ($choice->choices)() : $choice->choices;
        $enum = ltrim($type, '?');
        if ($choices === [] && is_subclass_of($enum, BackedEnum::class)) {
            $choices = array_column(
                array_map(static fn (BackedEnum $case): array => [$case->value, $case->name], $enum::cases()),
                1,
                0,
            );
        }
        $choices = array_filter(
            is_array($choices) ? $choices : [],
            static fn (mixed $one): bool => is_scalar($one) || $one instanceof Stringable,
        );
        $question = new ChoiceQuestion($choice->question, $choices, $choice->default);
        $question->setMultiselect($type === 'array');
        $question->setErrorMessage($choice->errorMessage);
        $question->setPrompt($choice->prompt);
        $question->setMaxAttempts($choice->maxAttempts);
        if ($choice->validator !== null) {
            $question->setValidator($choice->validator);
        }

        return $question;
    }

    /**
     * Checks an answer as `read()` will: what its type cannot take is asked again, the problem said.
     *
     * @return Closure(mixed): mixed
     */
    private static function readAs(string $type): Closure
    {
        return static function (mixed $answer) use ($type): mixed {
            try {
                new MapperBuilder()->allowScalarValueCasting()->mapper()->map($type, $answer);
            } catch (MappingError $error) {
                throw new InvalidArgumentException(implode("\n", Problems::of($error)));
            }

            return $answer;
        };
    }

    /** @throws LogicException when the parameter cannot be an argument */
    private static function argument(
        Argument $argument,
        ReflectionParameter $parameter,
        string $type,
        string $where,
    ): InputArgument {
        if ($type === 'bool') {
            throw new LogicException("$where: a flag is an #[Option], not an #[Argument]");
        }
        $optional = $parameter->isDefaultValueAvailable();
        $mode = ($optional ? InputArgument::OPTIONAL : InputArgument::REQUIRED)
            | ($type === 'array' ? InputArgument::IS_ARRAY : 0);

        return new InputArgument(
            $argument->name !== '' ? $argument->name : self::kebab($parameter->getName()),
            $mode,
            $argument->description,
            $optional ? $parameter->getDefaultValue() : null,
            self::suggested($argument->suggestedValues, $type),
        );
    }

    /** @throws LogicException when the parameter cannot be an option */
    private static function option(
        Option $option,
        ReflectionParameter $parameter,
        string $type,
        string $where,
    ): InputOption {
        $default = $parameter->isDefaultValueAvailable() ? $parameter->getDefaultValue() : null;
        if (!$parameter->isDefaultValueAvailable() || ($type === 'bool' && $default !== false)) {
            throw new LogicException("$where: an option has a default (a flag's is false)");
        }
        $mode = match ($type) {
            'bool' => InputOption::VALUE_NONE,
            'array' => InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
            default => InputOption::VALUE_REQUIRED,
        };
        $shortcut = is_array($option->shortcut)
            ? array_values(array_filter($option->shortcut, is_string(...)))
            : $option->shortcut;

        return new InputOption(
            $option->name !== '' ? $option->name : self::kebab($parameter->getName()),
            $shortcut,
            $mode,
            $option->description,
            $type === 'bool' ? null : $default,
            self::suggested($option->suggestedValues, $type),
        );
    }

    /**
     * What completion suggests: the attribute's values, or a backed enum's.
     *
     * @param array<mixed>|Closure $given
     * @return array<mixed>|Closure
     */
    private static function suggested(array|Closure $given, string $type): array|Closure
    {
        if ($given !== [] || !is_subclass_of($type, BackedEnum::class)) {
            return $given;
        }

        return array_map(static fn (BackedEnum $case): int|string => $case->value, $type::cases());
    }

    private static function kebab(string $name): string
    {
        return strtolower((string) preg_replace('/(?<=[a-z0-9])[A-Z]/', '-$0', $name));
    }
}
