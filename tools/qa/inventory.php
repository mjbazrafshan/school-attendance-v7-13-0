<?php
declare(strict_types=1);

$offline = [
    'registration_structure', 'registration_unit', 'sec002_export_unit', 'student_ui_unit', 'student_unit', 'unit',
    'v7101_participation_unit', 'v710_transfer_unit', 'v7110_finance_unit', 'v7111_finance_unit',
    'v7112_finance_unit', 'v7113_finance_unit', 'v71141_personnel_password_unit',
    'v71142_login_history_unit', 'v71143_admin_unit', 'v71143_package_structure',
    'v71144_local_delete_workshop_unit', 'v7114_finance_unit', 'v73_unit', 'v74_unit', 'v75_unit',
    'v761_unit', 'v762_unit', 'v76_unit', 'v77_unit', 'v781_unit', 'v782_unit',
    'v783_unit', 'v784_unit', 'v78_unit', 'v79_acl_unit', 'v79_scope_unit',
];

$tests = [];
foreach ($offline as $name) {
    $extensions = match ($name) {
        'v710_transfer_unit' => ['openssl', 'zlib'],
        'sec002_export_unit' => ['pcntl', 'posix'],
        'v79_acl_unit', 'v79_scope_unit' => ['pdo'],
        'v71143_admin_unit', 'v76_unit' => ['ctype'],
        'v7101_participation_unit', 'v7112_finance_unit', 'v7113_finance_unit',
        'v78_unit' => ['filter'],
        default => [],
    };
    $tests[$name] = ['file' => "tests/$name.php", 'extensions' => $extensions];
}

$smokes = ['student_staging_smoke', 'v74_staging_smoke', 'v75_staging_smoke'];
$tests['release-builder'] = ['file' => 'tests/qa/release_builder.php', 'timeout' => 60];
$tests['lint'] = ['file' => 'tools/qa/lint.php', 'timeout' => 120];
$tests['runner-self-test'] = ['file' => 'tests/qa/runner.php', 'timeout' => 45];
$tests['stab001_installation'] = [
    'file' => 'tests/stab001_installation.php', 'database' => true,
    'historical' => true, 'covers' => $smokes, 'timeout' => 120,
];
foreach (['sec001_personnel', 'sec001_r1', 'data001_personnel'] as $name) {
    $tests[$name] = [
        'file' => "tests/$name.php", 'database' => true,
        'extensions' => ['zip', 'simplexml', 'mbstring'], 'timeout' => 240,
    ];
}
$tests['sec002_export_http'] = [
    'file' => 'tests/sec002_export_http.php', 'database' => true,
    'extensions' => ['zip', 'mbstring'], 'timeout' => 120,
];
foreach (['ops002_transfer', 'ops002_recovery_http'] as $name) {
    $tests[$name] = [
        'file' => "tests/$name.php", 'database' => true,
        'extensions' => ['openssl', 'zlib', 'pcntl', 'posix'], 'timeout' => 180,
    ];
}
$tests['fin001_integrity'] = [
    'file' => 'tests/fin001_integrity.php', 'database' => true,
    'extensions' => ['mbstring'], 'timeout' => 180,
];
$tests['release001_r1'] = [
    'file' => 'tests/qa/release_r1.php', 'database' => true,
    'extensions' => ['mbstring'], 'timeout' => 80,
];
$tests['attendance_report'] = [
    'file' => 'tests/qa/attendance_report.php', 'database' => true,
    'extensions' => ['mbstring'], 'timeout' => 80,
];
$tests['attendance_history'] = [
    'file' => 'tests/qa/attendance_history.php', 'database' => true,
    'extensions' => ['mbstring','openssl','zlib'], 'timeout' => 100,
];
foreach ($smokes as $name) {
    $tests[$name] = [
        'file' => 'tests/stab001_installation.php', 'source' => "tests/$name.php",
        'args' => ['--smoke-only=' . $name . '.php'], 'database' => true, 'timeout' => 45,
    ];
}

$quick = [...$offline, 'lint', 'runner-self-test', 'release-builder'];
$integration = ['stab001_installation', 'sec001_personnel', 'sec001_r1', 'data001_personnel', 'sec002_export_http', 'ops002_transfer', 'ops002_recovery_http', 'fin001_integrity', 'release001_r1', 'attendance_report', 'attendance_history'];
return [$tests, [
    'quick' => $quick,
    'integration' => $integration,
    'full' => [...$quick, ...$integration],
    'staging-smoke' => $smokes,
]];
