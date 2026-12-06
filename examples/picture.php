<?php

declare(strict_types=1);

// Writes the example application's picture: var/pictures/users.mmd (the Mermaid text) and
// var/pictures/users.html (a page drawing it; open it in a browser).

use Pipeline\Examples\Users\App;
use Pipeline\Examples\Users\Users;
use Pipeline\Picture\Mermaid;

require __DIR__ . '/../vendor/autoload.php';

$picture = Mermaid::of(App::pipeline(new Users())->describe());
$folder = __DIR__ . '/../var/pictures';
if (!is_dir($folder)) {
    mkdir($folder, 0o777, true);
}
file_put_contents("$folder/users.mmd", $picture);
file_put_contents("$folder/users.html", <<<HTML
    <!doctype html>
    <meta charset="utf-8">
    <title>Users</title>
    <body style="font-family: sans-serif">
    <pre class="mermaid">
    $picture
    </pre>
    <script type="module">
      import mermaid from 'https://cdn.jsdelivr.net/npm/mermaid@11.4.1/dist/mermaid.esm.min.mjs';
      mermaid.initialize({ startOnLoad: true, securityLevel: 'loose' });
    </script>
    HTML);
echo "var/pictures/users.html\n";
