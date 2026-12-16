<?php
/** Creates and drops randomly named databases only after an explicit disposable-test opt-in. */
declare(strict_types=1);
require __DIR__ . '/../includes/initial_admin.php';

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
if (defined('STAB001_HELPERS_ONLY') && STAB001_HELPERS_ONLY === true) return;
if (($argv[1] ?? '') === '--isolation-only') {
    stab_isolation_tests();
    exit;
}
$configPath = getenv('STAB001_TEST_CONFIG');
if (!$configPath || !is_file($configPath)) {
    fwrite(STDERR, "NOT RUN: set STAB001_TEST_CONFIG to a private disposable-server configuration.\n");
    exit(2);
}
$settings = require $configPath;
if (($settings['disposable'] ?? false) !== true) {
    fwrite(STDERR, "BLOCKED: disposable-server opt-in is required.\n");
    exit(2);
}
$root = dirname(__DIR__);
$php = getenv('STAB001_PHP_BIN') ?: PHP_BINARY;
$databasePrefix = stab_database_prefix($settings, 'stab001');
$dsn = 'mysql:host=' . $settings['host'] . ';port=' . ($settings['port'] ?? 3306) . ';charset=utf8mb4';
$pdo = new PDO($dsn, $settings['user'], $settings['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

// Subprocess entry point used to exercise two simultaneous connections.
if (($argv[1] ?? '') === '--provision-worker') {
    $database = $argv[2] ?? '';
    if (!preg_match('/\A' . $databasePrefix . '[a-f0-9]{16}\z/', $database)) exit(2);
    $pdo->exec('USE `' . $database . '`');
    $payload = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    try {
        initial_admin_create($pdo, $payload['key'], $payload['input']);
        echo 'created';
    } catch (RuntimeException $error) {
        if ($error instanceof PDOException || $error->getMessage() !== 'مدیر اولیه قبلاً ساخته شده است.') throw $error;
        echo 'closed';
    }
    exit;
}

/**
 * Some isolated legacy HTTP fixtures inject missing tables, extra test tables or held DDL locks
 * specifically to exercise errors after admission. Their downstream assertions remain unchanged.
 * The packaged ATT-001 acceptance exercises the unmodified bootstrap independently.
 */
function stab_expose_downstream_schema_faults(string $app): void
{
    $file = "$app/includes/app.php";
    $source = file_get_contents($file);
    $needle = 'att001_schema_digest($pdo))) recovery_unavailable()';
    if (substr_count($source,$needle)!==1) throw new RuntimeException('Unexpected fixture bootstrap.');
    file_put_contents($file,str_replace($needle,'ATT_R31_TARGET_SCHEMA)) recovery_unavailable()',$source));
}

/** Scope disposable launcher databases to one run while retaining the direct-test naming contract. */
function stab_database_prefix(array $settings, string $suite): string
{
    $scope = $settings['database_scope'] ?? null;
    if ($scope === null) return $suite . '_';
    if (!is_string($scope) || preg_match('/\A[a-f0-9]{16}\z/', $scope) !== 1) {
        throw new RuntimeException('Invalid disposable database scope');
    }
    return 'qa_' . $scope . '_' . $suite . '_';
}

function stab_check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException('FAIL: ' . $message);
    echo 'PASS: ' . $message . "\n";
}
function stab_sql(PDO $pdo, string $sql): void
{
    // Native prepared statements accept a single statement. Installation files contain batches.
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
    try {
        $statement = $pdo->query($sql);
        do { if ($statement->columnCount() > 0) $statement->fetchAll(); } while ($statement->nextRowset());
    } finally {
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    }
}
function stab_definitions(PDO $pdo): array
{
    $definitions = [];
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $row = $pdo->query('SHOW CREATE TABLE `' . $table . '`')->fetch(PDO::FETCH_NUM);
        $definitions[$table] = preg_replace('/ AUTO_INCREMENT=\d+/', '', $row[1]);
    }
    ksort($definitions);
    return $definitions;
}
function stab_reject(callable $action, string $message): void
{
    try { $action(); } catch (RuntimeException $error) {
        if ($error instanceof PDOException) throw $error;
        stab_check(true, $message);
        return;
    }
    throw new RuntimeException('FAIL: ' . $message);
}

/** Fixed runtime dependencies for these HTTP routes and three existing smoke tests. */
function stab_webroot_files(): array
{
    return [
        'create_admin.php', 'login.php', 'index.php', 'teacher/password.php',
        'includes/app.php', 'includes/jalali_calendar.php', 'includes/att001_schema.php', 'includes/initial_admin.php', 'includes/version.php',
        'includes/recovery_maintenance.php', 'includes/export_temp_files.php',
        'includes/personnel_password_service.php',
        'includes/class_labels.php', 'includes/school_profile.php', 'includes/admin_permissions.php',
        'includes/auth_security.php', 'includes/login_captcha.php', 'includes/panel_activation.php',
        'includes/login_history.php', 'includes/csv_export.php', 'includes/header.php', 'includes/footer.php',
        'includes/finance_visibility.php', 'includes/discipline.php', 'includes/teacher_bottom_nav.php',
        'assets/css/app.css', 'assets/js/persian-numerals.js', 'assets/js/jalali-datepicker.js',
        'assets/fonts/vazirmatn-regular.woff2', 'assets/fonts/vazirmatn-bold.woff2',
        'tests/student_staging_smoke.php', 'tests/v74_staging_smoke.php', 'tests/v75_staging_smoke.php',
    ];
}

/** Never follow a symlink during cleanup, including broken links and directory links. */
function stab_remove_tree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        if (!unlink($path)) throw new RuntimeException('Cannot remove temporary file');
        return;
    }
    if (!is_dir($path)) return;
    foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $entry) {
        stab_remove_tree($entry->getPathname());
    }
    if (!rmdir($path)) throw new RuntimeException('Cannot remove temporary directory');
}

function stab_authorized_source(string $root, string $relative): string
{
    if (preg_match('~\A[a-zA-Z0-9_/-]+\.[a-zA-Z0-9]+\z~', $relative) !== 1
        || in_array('..', explode('/', $relative), true) || str_starts_with($relative, '/')) {
        throw new RuntimeException('Unsafe allowlist path');
    }
    $path = $root;
    foreach (explode('/', $relative) as $component) {
        $path .= DIRECTORY_SEPARATOR . $component;
        if (is_link($path)) throw new RuntimeException('Symlink in allowlisted source: ' . $relative);
    }
    $resolved = realpath($path);
    if ($resolved === false || !str_starts_with($resolved, $root . DIRECTORY_SEPARATOR)
        || !is_file($resolved) || !is_readable($resolved)) {
        throw new RuntimeException('Missing or unsafe allowlisted file: ' . $relative);
    }
    return $resolved;
}

/** Copy only named files, including untracked STAB-001 files. Own the new destination. */
function stab_copy_webroot(string $root, string $destination): void
{
    if (is_link($root) || !is_dir($root) || file_exists($destination) || is_link($destination)) {
        throw new RuntimeException('Unsafe source or existing webroot destination');
    }
    $root = realpath($root);
    if (!mkdir($destination, 0700)) throw new RuntimeException('Cannot create temporary webroot');
    try {
        foreach (stab_webroot_files() as $relative) {
            $source = stab_authorized_source($root, $relative);
            $target = $destination . '/' . $relative;
            if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0700, true)) {
                throw new RuntimeException('Cannot create allowlisted directory');
            }
            if (!copy($source, $target) || !chmod($target, 0600)) {
                throw new RuntimeException('Cannot copy allowlisted file: ' . $relative);
            }
        }
    } catch (Throwable $error) {
        stab_remove_tree($destination);
        throw $error;
    }
}

function stab_isolation_tests(): void
{
    $temporary = sys_get_temp_dir() . '/stab001_isolation_' . bin2hex(random_bytes(8));
    if (!mkdir($temporary, 0700)) throw new RuntimeException('Cannot create isolation fixture');
    try {
        $source = $temporary . '/source';
        mkdir($source, 0700);
        foreach (stab_webroot_files() as $relative) {
            $path = $source . '/' . $relative;
            if (!is_dir(dirname($path))) mkdir(dirname($path), 0700, true);
            file_put_contents($path, 'Synthetic allowlisted fixture');
        }
        $sensitive = ['config/config.php', 'config/credentials.php', '.env', '.env.local',
            'secrets/credentials.json', 'backups/local.sql', 'database/local.sql', 'logs/app.log',
            'uploads/student.csv', 'private/id_rsa', 'private/tls.key', 'tmp/scratch.php',
            'assets/css/app.css.bak', 'includes/local_secret.php', 'tests/extra.log'];
        foreach ($sensitive as $relative) {
            $path = $source . '/' . $relative;
            if (!is_dir(dirname($path))) mkdir(dirname($path), 0700, true);
            file_put_contents($path, 'Harmless synthetic sensitive-file sentinel');
        }
        $destination = $temporary . '/webroot';
        stab_copy_webroot($source, $destination);
        $copied = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($destination, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) $copied[] = substr($file->getPathname(), strlen($destination) + 1);
        $allowed = stab_webroot_files(); sort($allowed); sort($copied);
        stab_check($copied === $allowed, 'webroot inventory equals explicit allowlist');
        stab_check(is_file($destination . '/create_admin.php') && is_file($destination . '/includes/initial_admin.php'), 'new application files copied without Git tracking');
        foreach ($sensitive as $relative) {
            stab_check(!file_exists($destination . '/' . $relative), 'sensitive fixture excluded: ' . $relative);
        }
        stab_remove_tree($destination);
        stab_check(!file_exists($destination), 'successful copy can be completely cleaned');
        symlink($source, $temporary . '/source-link');
        stab_reject(fn() => stab_copy_webroot($temporary . '/source-link', $destination), 'symlinked source root rejected');
        unlink($temporary . '/source-link');
        stab_reject(fn() => stab_authorized_source($source, '../outside.txt'), 'parent traversal rejected');
        stab_reject(fn() => stab_authorized_source($source, '/etc/passwd'), 'absolute path rejected');
        stab_reject(fn() => stab_authorized_source($source, 'includes\\app.php'), 'backslash path rejected');

        $outside = $temporary . '/outside.txt';
        file_put_contents($outside, 'Synthetic outside-root sentinel');
        $file = $source . '/includes/initial_admin.php';
        unlink($file);
        if (!symlink($outside, $file)) throw new RuntimeException('Cannot create test symlink');
        stab_reject(fn() => stab_copy_webroot($source, $destination), 'outside-root file symlink rejected');
        stab_check(!file_exists($destination), 'partial copy removed after symlink rejection');
        unlink($file);
        symlink($temporary . '/missing.txt', $file);
        stab_reject(fn() => stab_copy_webroot($source, $destination), 'broken symlink rejected');
        unlink($file);
        file_put_contents($file, 'Synthetic allowlisted fixture');

        rename($source . '/assets', $temporary . '/outside-assets');
        symlink($temporary . '/outside-assets', $source . '/assets');
        stab_reject(fn() => stab_copy_webroot($source, $destination), 'outside-root parent directory symlink rejected');
        stab_check(!file_exists($destination), 'partial copy removed after directory rejection');
        stab_check(file_get_contents($outside) === 'Synthetic outside-root sentinel', 'outside-root target preserved');
        unlink($source . '/assets');
        rename($temporary . '/outside-assets', $source . '/assets');

        unlink($source . '/login.php');
        symlink($source . '/index.php', $source . '/login.php');
        stab_reject(fn() => stab_copy_webroot($source, $destination), 'in-root file symlink also rejected');
        unlink($source . '/login.php');
        stab_reject(fn() => stab_copy_webroot($source, $destination), 'missing required file rejected');
        stab_check(!file_exists($destination), 'partial copy removed after missing file failure');
        mkdir($destination, 0700);
        file_put_contents($destination . '/sentinel', 'Existing destination');
        stab_reject(fn() => stab_copy_webroot($source, $destination), 'existing destination rejected');
        stab_check(file_get_contents($destination . '/sentinel') === 'Existing destination', 'existing destination preserved');
        stab_remove_tree($destination);
        symlink($source, $destination);
        stab_reject(fn() => stab_copy_webroot($source, $destination), 'symlinked destination rejected');
        stab_remove_tree($destination);
        stab_check(is_file($source . '/index.php'), 'cleanup unlinks directory symlink without following it');
    } finally {
        stab_remove_tree($temporary);
    }
    stab_check(!file_exists($temporary), 'isolation fixtures completely cleaned');
}

/** Every case starts with a valid request and changes only its intended rule. */
function stab_negative_cases(): array
{
    $key = bin2hex(random_bytes(32));
    $password = bin2hex(random_bytes(12));
    $input = ['setup_key' => $key, 'username' => 'negative_test', 'first_name' => 'مدیر',
        'last_name' => 'آزمایشی', 'password' => $password, 'password_confirm' => $password];
    $sample = 'GENERATE_NEW_RANDOM_SECRET_AT_LEAST_24_CHARACTERS';
    return [
        'empty_key' => ['', array_replace($input, ['setup_key' => ''])],
        'sample_key' => [$sample, array_replace($input, ['setup_key' => $sample])],
        'wrong_key' => [$key, array_replace($input, ['setup_key' => 'invalid'])],
        'short_password' => [$key, array_replace($input, ['password' => 'short', 'password_confirm' => 'short'])],
        'confirmation' => [$key, array_replace($input, ['password_confirm' => $password . 'x'])],
    ];
}

function stab_smoke_files(): array
{
    return ['student_staging_smoke.php', 'v74_staging_smoke.php', 'v75_staging_smoke.php'];
}

function stab_run_smoke(string $php, string $temporary, string $test): void
{
    if (!in_array($test, stab_smoke_files(), true)) {
        throw new RuntimeException('Unknown staging smoke');
    }
    $script = 'require $argv[1]; fwrite(fopen("php://fd/3", "wb"), "complete");';
    $child = proc_open([$php, '-d', 'session.save_path=' . $temporary . '/sessions',
        '-r', $script, $temporary . '/app/tests/' . $test], [
        0 => ['file','/dev/null','r'], 1 => ['pipe','w'], 2 => ['pipe','w'], 3 => ['pipe','w'],
    ], $pipes);
    if (!is_resource($child)) throw new RuntimeException('Cannot start staging smoke');
    $output = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    $completion = stream_get_contents($pipes[3]);
    foreach ($pipes as $pipe) fclose($pipe);
    stab_check(proc_close($child) === 0 && $completion === 'complete' && $stderr === ''
        && str_contains($output, 'PASS'), 'isolated ' . $test);
}

function stab_webroot_config(array $settings, string $temporary, string $database, string $key): void
{
    if (!mkdir($temporary . '/app/config', 0700) || !mkdir($temporary . '/sessions', 0700)) {
        throw new RuntimeException('Cannot create private test config directories');
    }
    $configuration = ['db_host' => $settings['host'] . ';port=' . ($settings['port'] ?? 3306),
        'db_name' => $database, 'db_user' => $settings['user'], 'db_pass' => $settings['password'],
        'base_url' => '', 'setup_key' => $key, 'registration_enabled' => false,
        'registration_otp_pepper' => '', 'limosms_api_key' => ''];
    $path = $temporary . '/app/config/config.php';
    if (file_put_contents($path, '<?php return ' . var_export($configuration, true) . ';') === false
        || !chmod($path, 0600)) {
        throw new RuntimeException('Cannot write private test configuration');
    }
}

/** Exercises the actual HTTP pages in a temporary copy behind a simulated TLS terminator. */
function stab_http(PDO $pdo, array $settings, string $php, string $root, string $database, string $key): void
{
    $temporary = sys_get_temp_dir() . '/stab001_http_' . bin2hex(random_bytes(8));
    if (!mkdir($temporary, 0700)) throw new RuntimeException('Cannot create HTTP test directory');
    $process = null;
    try {
        stab_copy_webroot($root, $temporary . '/app');
        stab_webroot_config($settings, $temporary, $database, $key);
        // The router is a test-only trusted proxy. It also exposes a plaintext-denial check.
        $router = $temporary . '/router.php';
        file_put_contents($router, '<?php if (!isset($_GET["plaintext_test"])) $_SERVER["HTTPS"]="on"; return false;');
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) throw new RuntimeException('Cannot reserve HTTP test port');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $process = proc_open([$php, '-d', 'session.save_path=' . $temporary . '/sessions', '-S', $address, '-t', $temporary . '/app', $router],
            [0 => ['file','/dev/null','r'], 1 => ['file',$temporary . '/server.log','a'], 2 => ['file',$temporary . '/server.log','a']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start test HTTP server');
        $ready = false;
        for ($i = 0; $i < 50; $i++) {
            $probe = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
            if ($probe !== false) { fclose($probe); $ready = true; break; }
            usleep(100000);
        }
        stab_check($ready, 'isolated HTTP server starts');
        $cookie = '';
        $request = function (string $path, ?array $form = null) use ($address, &$cookie): array {
            $headers = ['Cookie: ' . $cookie];
            if ($form !== null) $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $context = stream_context_create(['http' => ['method' => $form === null ? 'GET' : 'POST',
                'header' => implode("\r\n", $headers), 'content' => $form === null ? '' : http_build_query($form),
                'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10]]);
            $body = file_get_contents('http://' . $address . $path, false, $context);
            $response = $http_response_header ?? [];
            foreach ($response as $header) {
                if (preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i', $header, $match)) $cookie = $match[1];
            }
            preg_match('/^HTTP\/\S+\s+(\d{3})(?:\s|$)/', $response[0] ?? '', $status);
            return [(int)($status[1] ?? 0), (string)$body, $response];
        };
        $token = function (string $html): string {
            if (!preg_match('/name="_csrf" value="([^"]+)"/', $html, $match)) throw new RuntimeException('CSRF token missing');
            return $match[1];
        };
        stab_check($request('/create_admin.php?plaintext_test=1')[0] === 403, 'installer requires HTTPS');
        [$status, $html] = $request('/create_admin.php');
        stab_check($status === 200 && !str_contains($html, $key), 'installer form opens without disclosing setup key');
        $invalidCsrf = $request('/create_admin.php', ['_csrf' => 'invalid']);
        stab_check($invalidCsrf[0] === 419, 'installer rejects invalid CSRF (HTTP ' . $invalidCsrf[0] . ')');
        $password = bin2hex(random_bytes(12));
        $form = ['_csrf' => $token($html), 'setup_key' => 'invalid', 'username' => 'web_admin',
            'first_name' => 'مدیر', 'last_name' => 'آزمایشی', 'password' => $password, 'password_confirm' => $password];
        stab_check($request('/create_admin.php', $form)[0] === 422, 'HTTP unauthorized provisioning rejected');
        $form['setup_key'] = $key;
        stab_check($request('/create_admin.php', $form)[0] === 302, 'HTTP authorized provisioning succeeds');
        stab_check($request('/create_admin.php')[0] === 403, 'installed endpoint is closed');
        stab_check($request('/create_admin.php', $form)[0] === 403, 'installed endpoint rejects repeat POST');
        [$status, $html] = $request('/login.php');
        stab_check($status === 200, 'login page works with password-state schema');
        if (!preg_match('/aria-label="حاصل جمع (\S+) و (\S+) را وارد کنید"/', $html, $captcha)) throw new RuntimeException('CAPTCHA missing');
        $digits = array_combine(preg_split('//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY), str_split('0123456789'));
        $answer = (int)strtr($captcha[1], $digits) + (int)strtr($captcha[2], $digits);
        stab_check($request('/login.php', ['_csrf' => $token($html), 'username' => 'web_admin',
            'password' => $password, 'captcha' => (string)$answer])[0] === 302, 'first password login succeeds');
        stab_check($request('/index.php')[0] === 200, 'authenticated administrator dashboard loads');
        stab_check((int)$pdo->query('SELECT COUNT(*) FROM user_login_history')->fetchColumn() === 1, 'first login audit recorded');
        $staff = $pdo->prepare("INSERT INTO users(username,password_hash,role,first_name,last_name) VALUES(?,?,'teacher',?,?)");
        $staff->execute(['web_teacher', password_hash($password, PASSWORD_DEFAULT), 'دبیر', 'آزمایشی']);
        $staffId = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO personnel_password_state(user_id,auth_version,must_change_password) VALUES(?,9,1)')->execute([$staffId]);
        $cookie = '';
        [$status, $html] = $request('/login.php');
        if (!preg_match('/aria-label="حاصل جمع (\S+) و (\S+) را وارد کنید"/', $html, $captcha)) throw new RuntimeException('Staff CAPTCHA missing');
        $answer = (int)strtr($captcha[1], $digits) + (int)strtr($captcha[2], $digits);
        stab_check($request('/login.php', ['_csrf' => $token($html), 'username' => 'web_teacher',
            'password' => $password, 'captcha' => (string)$answer])[0] === 302, 'staff login binds password-state version');
        [$status, $html] = $request('/teacher/password.php');
        stab_check($status === 200 && str_contains($html, 'رمز شما توسط مدیر بازنشانی شده است'), 'staff session and mandatory password-change state work');
        foreach (stab_smoke_files() as $test) {
            stab_run_smoke($php, $temporary, $test);
        }
    } finally {
        if (is_resource($process)) { proc_terminate($process); proc_close($process); }
        stab_remove_tree($temporary);
    }
}

if (str_starts_with($argv[1] ?? '', '--smoke-only=')) {
    $smoke = substr($argv[1], strlen('--smoke-only='));
    if (!in_array($smoke, stab_smoke_files(), true)) exit(2);
    $temporary = sys_get_temp_dir() . '/stab001_smoke_' . bin2hex(random_bytes(8));
    if (!mkdir($temporary, 0700)) throw new RuntimeException('Cannot create smoke test directory');
    $database = $databasePrefix . bin2hex(random_bytes(8));
    $created = false;
    try {
        $pdo->exec('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $created = true;
        $pdo->exec('USE `' . $database . '`');
        stab_sql($pdo, file_get_contents($root . '/database/schema.sql'));
        stab_copy_webroot($root, $temporary . '/app');
        stab_webroot_config($settings, $temporary, $database, bin2hex(random_bytes(32)));
        stab_run_smoke($php, $temporary, $smoke);
    } finally {
        try {
            stab_remove_tree($temporary);
        } finally {
            if ($created) $pdo->exec('DROP DATABASE `' . $database . '`');
        }
    }
    return;
}

$databases = [];
try {
    echo 'Engine ' . $pdo->query('SELECT VERSION()')->fetchColumn() . '; PHP ' . PHP_VERSION . "\n";
    $database = $databasePrefix . bin2hex(random_bytes(8));
    $pdo->exec('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $databases[] = $database;
    $pdo->exec('USE `' . $database . '`');
    $schema = file_get_contents($root . '/database/schema.sql');
    preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?(\w+)/', $schema, $matches);
    stab_check(count($matches[1]) === 83 && count(array_unique($matches[1])) === 83, '76 existing, five ATT-001 and two R3.1 table definitions remain unique');
    stab_sql($pdo, $schema);
    if (($argv[1] ?? '') === '--negative-only') {
        $cases = stab_negative_cases();
        $name = $argv[2] ?? '';
        if (!isset($cases[$name])) throw new RuntimeException('Unknown negative test case');
        [$configuredKey, $request] = $cases[$name];
        stab_reject(fn() => initial_admin_create($pdo, $configuredKey, $request), 'isolated negative control ' . $name);
        return;
    }
    stab_isolation_tests();
    $definitions = stab_definitions($pdo);
    stab_check(count($definitions) === 83, 'fresh SQL executes and creates every table');
    try {
        stab_sql($pdo, $schema);
        throw new RuntimeException('FAIL: repeated schema should stop at users');
    } catch (PDOException $error) {
        stab_check($error->getCode() === '42S01', 'repeated fresh installation stops before seeds');
    }
    foreach (['attendance_policy_settings', 'student_login_settings', 'school_settings',
        'panel_activation_settings', 'system_security_state', 'finance_settings'] as $table) {
        stab_check((int)$pdo->query('SELECT COUNT(*) FROM ' . $table . ' WHERE id=1')->fetchColumn() === 1, 'singleton seed ' . $table);
    }
    stab_check((int)$pdo->query('SELECT COUNT(*) FROM grades')->fetchColumn() === 3, 'three grade seeds');
    stab_check((int)$pdo->query('SELECT COUNT(*) FROM personnel_positions')->fetchColumn() === 8, 'eight personnel positions');
    stab_check((int)$pdo->query('SELECT enabled FROM finance_settings WHERE id=1')->fetchColumn() === 0, 'student finance stays disabled');
    stab_check((int)$pdo->query('SELECT student_enabled+staff_enabled FROM panel_activation_settings WHERE id=1')->fetchColumn() === 0, 'self-registration stays disabled');
    stab_check(strlen((string)$pdo->query('SELECT auth_generation FROM system_security_state WHERE id=1')->fetchColumn()) === 64, 'session generation seeded');

    $historical = $settings['historical_schema'] ?? '';
    if ($historical !== '') {
        stab_check(hash_file('sha256', $historical) === '833ad1f8c3962ac0b384003b4879c05d9d4210e046929fd0d106c668828f57e5', 'pinned 0c9ff35 historical schema');
        $upgradeDb = $databasePrefix . bin2hex(random_bytes(8));
        $pdo->exec('CREATE DATABASE `' . $upgradeDb . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $databases[] = $upgradeDb;
        $pdo->exec('USE `' . $upgradeDb . '`');
        stab_sql($pdo, file_get_contents($historical));
        $migrations = ['upgrade_finance_v7_11_0.sql', 'upgrade_finance_v7_11_1.sql',
            'upgrade_finance_v7_11_2.sql', 'upgrade_finance_v7_11_3.sql', 'upgrade_finance_v7_11_4.sql',
            'upgrade_personnel_password_reset_v7_11_4_1.sql', 'upgrade_login_history_v7_11_4_2.sql',
            'upgrade_school_admin_v7_11_4_3.sql'];
        foreach ($migrations as $migration) stab_sql($pdo, file_get_contents($root . '/database/' . $migration));
        $historicalDefinitions = stab_definitions($pdo);
        stab_check(count($historicalDefinitions)===76, 'historical checkpoint retains the 76 original tables');
        require_once $root.'/tools/att001_migrate.php';
        $metadata = json_decode(file_get_contents($root.'/tools/att001-schema.json'),true,512,JSON_THROW_ON_ERROR);
        stab_check(att001_schema_digest($pdo)===$metadata['schema_sha256'][0], 'historical definitions match the approved pre-migration schema fingerprint');
        att001_apply($pdo,file_get_contents($root.'/database/upgrade_att001.sql'),$metadata);
        require_once $root.'/tools/att_r31_migrate.php';
        stab_check(att001_schema_digest($pdo)===ATT001_TARGET_SCHEMA && count(stab_definitions($pdo))===81,
            'historical upgrade retains the exact 81-table checkpoint');
        stab_check(att_r31_apply($pdo)===4,'historical upgrade completes the four R3.1 steps');
        $upgraded = stab_definitions($pdo);
        $different = array_keys(array_diff_assoc($definitions, $upgraded));
        stab_check($definitions === $upgraded, 'fresh and upgraded SHOW CREATE TABLE match: ' . implode(',', $different));
        $pdo->exec('USE `' . $database . '`');
    } else {
        echo "NOT RUN: verified historical schema was not supplied.\n";
    }

    $key = bin2hex(random_bytes(32));
    $password = bin2hex(random_bytes(12));
    $input = ['setup_key' => $key, 'username' => 'initial_test', 'first_name' => 'مدیر',
        'last_name' => 'آزمایشی', 'password' => $password, 'password_confirm' => $password];
    foreach (stab_negative_cases() as $name => [$configuredKey, $request]) {
        stab_reject(fn() => initial_admin_create($pdo, $configuredKey, $request), 'isolated negative control ' . $name);
    }
    stab_check((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0, 'rejections leave users empty');
    $teacher = $pdo->prepare("INSERT INTO users(username,password_hash,role,first_name,last_name) VALUES(?,?,'teacher',?,?)");
    $teacher->execute(['existing_teacher', password_hash($password, PASSWORD_DEFAULT), 'دبیر', 'آزمایشی']);
    try {
        initial_admin_create($pdo, $key, array_replace($input, ['username' => 'existing_teacher']));
        throw new RuntimeException('FAIL: duplicate username accepted');
    } catch (PDOException $error) {
        stab_check($error->getCode() === '23000' && !$pdo->inTransaction(), 'failed insert rolls back transaction');
    }
    stab_check((int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='teacher'")->fetchColumn() === 1
        && (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn() === 0, 'failed setup preserves existing user');
    $jobs = [];
    for ($i = 0; $i < 2; $i++) {
        $process = proc_open([$php, __FILE__, '--provision-worker', $database], [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start provisioning worker');
        fwrite($pipes[0], json_encode(['key' => $key, 'input' => array_replace($input, ['username' => 'initial_test_' . $i])], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $jobs[] = [$process, $pipes];
    }
    $outcomes = [];
    foreach ($jobs as [$process, $pipes]) {
        $outcomes[] = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        stab_check(proc_close($process) === 0 && $stderr === '', 'provisioning worker completes');
    }
    sort($outcomes);
    stab_check($outcomes === ['closed', 'created'], 'two connections create exactly one admin');
    $admins = $pdo->query("SELECT * FROM users WHERE role='admin'")->fetchAll();
    stab_check(count($admins) === 1 && password_verify($password, $admins[0]['password_hash']), 'admin created with secure password hash');
    stab_check($admins[0]['password_hash'] !== $password, 'plaintext password is not stored');
    stab_reject(fn() => initial_admin_create($pdo, $key, $input), 'repeated provisioning rejected');
    $pdo->exec("UPDATE users SET active=0 WHERE role='admin'");
    stab_reject(fn() => initial_admin_create($pdo, $key, $input), 'inactive admin also closes setup');
    $pdo->exec("UPDATE users SET active=1 WHERE role='admin'");
    $query = $pdo->prepare('SELECT u.id,COALESCE(pps.auth_version,1) AS auth_version FROM users u
        LEFT JOIN personnel_password_state pps ON pps.user_id=u.id WHERE u.username=?');
    $query->execute([$admins[0]['username']]);
    stab_check((int)$query->fetchColumn() > 0, 'login password-state join succeeds');
    $httpDb = $databasePrefix . bin2hex(random_bytes(8));
    $pdo->exec('CREATE DATABASE `' . $httpDb . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $databases[] = $httpDb;
    $pdo->exec('USE `' . $httpDb . '`');
    stab_sql($pdo, $schema);
    stab_http($pdo, $settings, $php, $root, $httpDb, $key);
    echo "PASS STAB-001 database and provisioning integration\n";
} finally {
    foreach ($databases as $created) $pdo->exec('DROP DATABASE `' . $created . '`');
}
