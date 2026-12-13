<?php

declare(strict_types=1);

namespace Turnout\Console;

use Attribute;
use BackedEnum;
use LogicException;
use ReflectionClass;

/**
 * A console command: the class it marks makes the command's pipeline, `__invoke()` giving a
 * `Pipeline<TInput, Outcome, never>`. Its input is a class whose constructor's parameters are the
 * command's arguments and options (Symfony's `#[Argument]` and `#[Option]`, see `InputClass`);
 * every error on the way is answered with an `Outcome`, as an HTTP application answers every
 * error with a response. The class is made by the container, the classes its pipeline names too.
 *
 * ```php
 * #[Command('users:sign-up', 'Sign up a user')]
 * final readonly class SignUpCommand
 * {
 *     public function __invoke(): Pipeline
 *     {
 *         return Pipeline::for(SignUpInput::class, 'Sign up command')->pipe(…);
 *     }
 * }
 * ```
 *
 * Tags say what kind of command it is, in the application's terms (`tags: [Kind::Read]`, an enum
 * of its own, or strings): `list` and `help` show them after the description, and the
 * application's `Guard` reads them to decide whether the command may run.
 *
 * Not Symfony's `#[AsCommand]`: on a class, that one means Symfony calls `__invoke()` with the
 * arguments; this class makes a pipeline instead.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Command
{
    /**
     * @param non-empty-string $name what is typed: `users:sign-up`, a group and a name
     * @param string $description the line `vendor/bin/turnout list` shows
     * @param list<string|BackedEnum> $tags what kind of command it is (`[Kind::Read]`)
     */
    public function __construct(public string $name, public string $description = '', public array $tags = [])
    {
    }

    /** Whether it has the tag: a string, or a backed enum's case. */
    public function has(string|BackedEnum $tag): bool
    {
        return in_array($tag, $this->tags, true);
    }

    /** The description `list` and `help` show: with the tags after it, in brackets. */
    public function described(): string
    {
        if ($this->tags === []) {
            return $this->description;
        }
        $tags = implode(', ', array_map(
            static fn (string|BackedEnum $tag): string => $tag instanceof BackedEnum ? (string) $tag->value : $tag,
            $this->tags,
        ));

        return trim("$this->description [$tags]");
    }

    /**
     * The attribute on a class.
     *
     * @param class-string $class
     * @throws LogicException when the class has none
     */
    public static function of(string $class): self
    {
        $attributes = new ReflectionClass($class)->getAttributes(self::class);
        if ($attributes === []) {
            throw new LogicException(sprintf(
                '%s is listed as a console command, but has no #[Command(\'name\', \'description\')]',
                $class,
            ));
        }

        return $attributes[0]->newInstance();
    }
}
