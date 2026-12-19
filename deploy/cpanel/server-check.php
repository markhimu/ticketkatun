<?php
// TicketKatun server check. Upload to api/public/, open https://api.YOUR-DOMAIN/server-check.php,
// then DELETE this file. It shows yes/no answers, the PHP version and the database error text
// (never a password).
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
$root = dirname(__DIR__);
$rows = [
    'PHP 8.2 or newer (8.3 recommended)' => version_compare(PHP_VERSION, '8.2.0', '>='),
];
foreach (['sodium', 'gd', 'mbstring', 'pdo_mysql', 'openssl', 'fileinfo', 'curl', 'zip', 'bcmath', 'intl', 'ctype', 'tokenizer', 'xml', 'dom'] as $e) {
    $rows["extension $e"] = extension_loaded($e);
}
$rows['GD can write WebP'] = function_exists('imagewebp');
$rows['vendor/ folder uploaded'] = is_file($root.'/vendor/autoload.php');
$rows['.env file present'] = is_file($root.'/.env');
$rows['storage/ writable'] = is_writable($root.'/storage') && is_writable($root.'/storage/framework') && is_writable($root.'/storage/logs');
$rows['bootstrap/cache writable'] = is_writable($root.'/bootstrap/cache');
$rows['public/storage writable'] = is_dir(__DIR__.'/storage') && is_writable(__DIR__.'/storage');
$rows['no cached config (bootstrap/cache/config.php absent)'] = ! is_file($root.'/bootstrap/cache/config.php');
$rows['memory_limit >= 256M'] = (function () {
    $v = (string) ini_get('memory_limit');
    if ($v === '-1') {
        return true;
    }
    $n = (int) $v;
    $u = strtoupper(substr($v, -1));
    $n *= $u === 'G' ? 1024 : ($u === 'M' ? 1 : 1 / 1048576);

    return $n >= 256;
})();

// ---- Database, using the DB_ lines of api/.env ----
$env = [];
if (is_file($root.'/.env')) {
    foreach (file($root.'/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if ($line === '' || $line[0] === '#' || ! str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $v = trim($v);
        if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && substr($v, -1) === $v[0]) {
            $v = substr($v, 1, -1);
        }
        $env[trim($k)] = $v;
    }
}
$dbNotes = [];
$db = $env['DB_DATABASE'] ?? '';
$user = $env['DB_USERNAME'] ?? '';
$rows['.env DB_ lines filled in (no CHANGE_ME)'] = $db !== '' && $user !== '' && ! str_contains($db.$user.($env['DB_PASSWORD'] ?? ''), 'CHANGE_ME');
$rows['database connection'] = false;
$rows['database imported (tables found)'] = false;
if (extension_loaded('pdo_mysql') && $db !== '') {
    try {
        $pdo = new PDO(
            'mysql:host='.($env['DB_HOST'] ?? 'localhost').';port='.($env['DB_PORT'] ?? '3306').';dbname='.$db.';charset=utf8mb4',
            $user,
            $env['DB_PASSWORD'] ?? '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
        );
        $rows['database connection'] = true;
        $dbNotes[] = 'Server: '.$pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $need = ['migrations', 'cache', 'events', 'admins', 'settings', 'personal_access_tokens'];
        $missing = array_values(array_diff($need, $tables));
        $rows['database imported (tables found)'] = $missing === [];
        $dbNotes[] = 'Tables: '.count($tables).($missing ? ' (missing: '.implode(', ', $missing).')' : '');
        if (in_array('events', $tables, true)) {
            $dbNotes[] = 'Events: '.(int) $pdo->query('SELECT COUNT(*) FROM events')->fetchColumn();
        }
    } catch (Throwable $e) {
        $dbNotes[] = 'Database error: '.preg_replace('/\s+/', ' ', $e->getMessage());
    }
}

// ---- Last error in the Laravel log (first line only) ----
$lastError = '';
$logs = glob($root.'/storage/logs/laravel*.log') ?: [];
usort($logs, fn ($a, $b) => filemtime($b) <=> filemtime($a));
if ($logs) {
    $fh = fopen($logs[0], 'r');
    if ($fh) {
        $size = filesize($logs[0]);
        fseek($fh, max(0, $size - 200000));
        $chunk = (string) stream_get_contents($fh);
        fclose($fh);
        if (preg_match_all('/^\[(\d{4}-\d\d-\d\d[^\]]*)\]\s+\w+\.(ERROR|CRITICAL|ALERT|EMERGENCY):\s*(.*)$/m', $chunk, $m) && $m[0]) {
            $i = count($m[0]) - 1;
            $lastError = '['.$m[1][$i].'] '.mb_substr(trim($m[3][$i]), 0, 400);
        }
    }
}

echo 'PHP '.PHP_VERSION."\n\n";
foreach ($rows as $k => $ok) {
    echo ($ok ? '[ OK ] ' : '[FAIL] ').$k."\n";
}
if ($dbNotes) {
    echo "\n".implode("\n", $dbNotes)."\n";
}
echo "\nLast error in the log: ".($lastError !== '' ? $lastError : 'none')."\n";
echo "\nDelete this file when done.\n";
