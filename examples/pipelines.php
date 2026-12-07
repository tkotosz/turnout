<?php

declare(strict_types=1);

// The pipelines the viewer shows: `vendor/bin/turnout view --pipelines examples/pipelines.php`.

use Turnout\Examples\Users\App;
use Turnout\Examples\Users\Users;

return ['Users' => App::pipeline(new Users())];
