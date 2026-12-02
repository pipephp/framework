<?php

// The web root is named public_html here: run() finds static files through the server's document root.
require dirname(__DIR__, 4) . '/vendor/autoload.php';

return Pipe\run(dirname(__DIR__) . '/pages');
