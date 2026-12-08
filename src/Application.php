<?php

declare(strict_types=1);

namespace Turnout;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Pipeline\Pipeline;

/**
 * An application: one pipeline answering every request with a response, its routes and the
 * errors they give read top to bottom. The kernel asks the container for it: the project's
 * `config/services.php` names the class (`Application::class => Api::class`), and the container
 * builds it, with what its constructor takes. Its type leaves no error: PHPStan refuses an
 * application with an error unanswered.
 */
interface Application
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, never> */
    public function pipeline(): Pipeline;
}
