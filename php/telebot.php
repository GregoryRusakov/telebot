<?php
declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/cli.php';

try {
    exit(runTelebotCli($argv, STDIN, STDOUT, STDERR, new TelebotController()));
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
