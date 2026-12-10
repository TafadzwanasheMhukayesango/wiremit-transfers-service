<?php

declare(strict_types=1);

// Entry point: every API request is routed here by the web server.

require __DIR__ . '/../vendor/autoload.php';

use Wiremit\App;
use Wiremit\Database;

App::create(Database::fromEnvironment())->run();
