<?php

declare(strict_types=1);

namespace Turnout\Container;

use Psr\Container\ContainerExceptionInterface;

/**
 * An entry the container could not build, with the chain of entries that led to it
 * (`Api → CreateUser → Users`): a parameter given nothing, a cycle, a definition that failed.
 */
final class CannotBuild extends \RuntimeException implements ContainerExceptionInterface
{
}
