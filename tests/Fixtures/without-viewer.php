<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;

// Loaded before bin/turnout (PHP's auto_prepend_file): Composer's autoloader, its viewer namespace
// finding no class, as in a project that has not installed tkotosz/turnout-viewer. bin/turnout
// requires the autoloader again and is given this same one.

require dirname(__DIR__, 2) . '/vendor/autoload.php';
foreach (ClassLoader::getRegisteredLoaders() as $loader) {
    $loader->setPsr4('Turnout\\Viewer\\', []);
}
