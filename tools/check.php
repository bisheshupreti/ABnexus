<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}
require __DIR__ . '/../backend/bootstrap.php';
$fail = false;
try {
    echo 'PHP ' . PHP_VERSION . "\n";
    foreach (['mysqli', 'mbstring', 'curl'] as $ext) {
        $ok = extension_loaded($ext);
        echo "$ext: " . ($ok ? 'OK' : 'MISSING') . "\n";
        if (!$ok) {
            $fail = true;
        }
    }
    echo 'Database: ' . db()->server_info . "\n";
    $count = (int) one("SELECT COUNT(*) n FROM methods WHERE status='PUBLISHED'")['n'];
    echo 'Published methods: ' . $count . "\n";
    $admins = (int) one("SELECT COUNT(*) n FROM users WHERE role='ADMIN'")['n'];
    echo 'Admin accounts: ' . $admins . "\n";
    if ($admins === 0) {
        echo "Create an administrator with ADMIN_SETUP.cmd.\n";
    }
} catch (Throwable $e) {
    echo 'Database check failed: ' . $e->getMessage() . "\n";
    $fail = true;
}
try {
    $c = curl_init(rtrim(config('runner_url'), '/') . '/health');
    curl_setopt_array($c, [
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . config('runner_token')],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 7,
    ]);
    $raw = curl_exec($c);
    $status = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    curl_close($c);
    if ($status !== 200 || !(json_decode($raw, true)['ok'] ?? false)) {
        throw new RuntimeException('Start Docker Desktop and runner/start.cmd.');
    }
    echo "Code runner: OK\n";
} catch (Throwable $e) {
    echo 'Code runner: ' . $e->getMessage() . "\n";
    $fail = true;
}
exit($fail ? 1 : 0);
