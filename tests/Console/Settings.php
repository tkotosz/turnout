<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Ask;
use Symfony\Component\Console\Attribute\AskChoice;

/** Arguments whose questions set everything Symfony's attributes can. */
final readonly class Settings
{
    /** @param list<string> $rooms */
    public function __construct(
        #[Argument] #[Ask('Code?', hidden: true, multiline: true, trimmable: false, timeout: 30, maxAttempts: 2)]
        public string $code,
        #[Argument] #[AskChoice(
            'Room?',
            // choices that are not text, on purpose: left out (PHPStan reports them)
            // @phpstan-ignore argument.type
            choices: ['a' => 'Attic', 'b' => ['not text'], 'c' => new Label('Cellar')],
            errorMessage: 'No room %s',
            prompt: '>> ',
            maxAttempts: 3,
        )]
        public string $room,
        #[Argument] #[AskChoice('Size?', choices: ['s' => 'Small only'])] public Size $size,
        #[Argument] #[AskChoice('Maybe a size?')] public ?Size $maybe = null,
        #[Argument] #[Ask('Nights?')] public ?int $nights = null,
        #[Argument] #[AskChoice('Rooms?', choices: ['a' => 'Attic', 'c' => 'Cellar'])] public array $rooms = [],
    ) {
    }
}
