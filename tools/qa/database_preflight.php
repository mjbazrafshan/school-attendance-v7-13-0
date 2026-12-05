<?php
declare(strict_types=1);

require_once __DIR__ . '/environment.php';

[$script, $directory, $root, $destination] = $argv;
$result = qa_database_settings($directory, $root);
umask(0077);
$handle = fopen($destination, 'xb');
if ($handle === false) {
    throw new RuntimeException('Cannot create private preflight result');
}
$json = json_encode($result, JSON_THROW_ON_ERROR);
if (fwrite($handle, $json) !== strlen($json) || !fclose($handle)) {
    throw new RuntimeException('Cannot write private preflight result');
}
