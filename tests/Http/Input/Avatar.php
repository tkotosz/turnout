<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Input;

use Psr\Http\Message\UploadedFileInterface;

/** A picture uploaded with a name: a multipart form, for the tests. */
final readonly class Avatar
{
    /** @param list<UploadedFileInterface> $more */
    public function __construct(public string $name, public UploadedFileInterface $picture, public array $more = [])
    {
    }
}
