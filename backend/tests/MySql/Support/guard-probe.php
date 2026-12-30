<?php

/**
 * Isolation guard probe for the MySQL suite (MySqlIsolationGuardEnvironmentTest).
 *
 * Started with proc_open (argument array, no shell) and an explicit environment, as a test process whose terminal
 * exported some variables. It boots the application exactly as a test or worker does and runs MySqlIsolationGuard,
 * then prints one line: "SAFE", or "REFUSED:<the guard's message>". It never migrates, writes or reads application
 * data. The guard's messages carry no secret and no URL or socket value.
 */
$backendDir = realpath(__DIR__.'/../../..') ?: '';
require $backendDir.'/vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Tests\MySql\MySqlIsolationGuard;

$app = require $backendDir.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    MySqlIsolationGuard::assertSafe($app);
} catch (RuntimeException $e) {
    fwrite(STDOUT, 'REFUSED:'.str_replace(["\r", "\n"], ' ', $e->getMessage())."\n");
    exit(0);
}

fwrite(STDOUT, "SAFE\n");
exit(0);
