<?php

declare(strict_types=1);

namespace Turnout\Console;

use Attribute;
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
 * Not Symfony's `#[AsCommand]`: on a class, that one means Symfony calls `__invoke()` with the
 * arguments; this class makes a pipeline instead.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Command
{
    /**
     * @param non-empty-string $name what is typed: `users:sign-up`, a group and a name
     * @param string $description the line `vendor/bin/turnout list` shows
     */
    public function __construct(public string $name, public string $description = '')
    {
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
