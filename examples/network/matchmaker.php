<?php

declare(strict_types=1);

/*
 * Runs the service: php matchmaker.php [address]
 */
require __DIR__ . "/vendor/autoload.php";

(new examples\Network\MatchmakingService(new SimpleLogger()))->run($argv[1] ?? "127.0.0.1:19300");
