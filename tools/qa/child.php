<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc < 2) {
    exit(2);
}
$qaControl = fopen('php://fd/3', 'wb');
if ($qaControl === false || posix_setsid() === -1) {
    exit(2);
}
fwrite($qaControl, "session\n");
$argv = array_slice($argv, 1);
$argc = count($argv);
$_SERVER['argv'] = $argv;
$_SERVER['argc'] = $argc;
require $argv[0];
fwrite($qaControl, "complete\n");
