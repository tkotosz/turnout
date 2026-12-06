<?php

declare(strict_types=1);

// The pipelines the viewer shows: `vendor/bin/pipeline view --pipelines examples/pipelines.php`.

use Pipeline\Examples\Users\App;
use Pipeline\Examples\Users\Unmarked;
use Pipeline\Examples\Users\Users;

return [
    'Users' => App::pipeline(new Users()),
    // its handlers not marked NoThrow: the viewer shows where an exception may leave the run
    'Unmarked handlers' => Unmarked::pipeline(new Users()),
];
