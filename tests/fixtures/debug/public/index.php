<?php

require dirname(__DIR__, 4) . '/vendor/autoload.php';

return Pipe\run(dirname(__DIR__) . '/pages', debug: true);
