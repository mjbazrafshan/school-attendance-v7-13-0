<?php
declare(strict_types=1);

// The historical UPDATE base predates OPS-002. Install this only as a site-wide
// PHP auto_prepend_file during cutover, under an independently closed ingress.
require_once __DIR__.'/recovery_maintenance.php';

try {
    $historicalRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($historicalRoot === false || $historicalRoot === '/' || !hash_equals(
        '9044a72297caef28ad6f7adc179b1c1f82f9b20ec5ef1122675d6b50cd5123a6',
        (string)@hash_file('sha256', $historicalRoot.'/includes/app.php')
    )) throw new RecoveryUnavailable();
    $historicalConfig = require $historicalRoot.'/config/config.php';
    $att001HistoricalRequest = new RecoveryMaintenance(
        $historicalRoot, $historicalConfig['recovery_state_root'] ?? dirname($historicalRoot), $historicalRoot
    );
    $att001HistoricalRequest->admit();
} catch (Throwable) {
    recovery_unavailable();
}
