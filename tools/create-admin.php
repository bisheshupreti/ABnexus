<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}
require __DIR__ . '/../backend/bootstrap.php';
try {
    if (($argv[1] ?? '') === '--promote') {
        $email = strtolower(trim($argv[2] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Use --promote your-existing-email@example.com');
        }
        $u = one('SELECT user_id FROM users WHERE email=?', [$email]);
        if (!$u) {
            throw new RuntimeException('Account not found.');
        }
        write_sql("UPDATE users SET role='ADMIN' WHERE user_id=?", [$u['user_id']]);
        echo "Account promoted to administrator. Sign out, then use admin-login.php.\n";
        exit();
    }
    $d = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
    $email = strtolower(trim($d['email'] ?? ''));
    $name = trim($d['name'] ?? '');
    $password = $d['password'] ?? '';
    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 255 ||
        $name === '' ||
        mb_strlen($name) > 100 ||
        !is_string($password) ||
        strlen($password) < 8 ||
        strlen($password) > 72
    ) {
        throw new RuntimeException('Use a valid name/email and an 8–72 byte password.');
    }
    if (one('SELECT user_id FROM users WHERE email=?', [$email])) {
        throw new RuntimeException(
            'Email already exists. Use tools/create-admin.php --promote EMAIL to promote that account without changing its password.',
        );
    }
    write_sql("INSERT INTO users (name,email,password_hash,role) VALUES (?,?,?,'ADMIN')", [
        $name,
        $email,
        password_hash($password, PASSWORD_DEFAULT),
    ]);
    echo "Administrator account created. Open http://localhost/ABnexus/admin-login.php\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Admin setup failed: ' . $e->getMessage() . "\nRun tools/setup.php first.\n");
    exit(1);
}
