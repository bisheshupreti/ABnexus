<?php
declare(strict_types=1);
define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/vendor/autoload.php';
$APP_CONFIG = require __DIR__ . '/config/app.php';
if (is_file(__DIR__ . '/config/local.php')) {
    $APP_CONFIG = array_replace($APP_CONFIG, require __DIR__ . '/config/local.php');
}
foreach (
    [
        'db_host' => 'ABNEXUS_DB_HOST',
        'db_port' => 'ABNEXUS_DB_PORT',
        'db_name' => 'ABNEXUS_DB_NAME',
        'db_user' => 'ABNEXUS_DB_USER',
        'db_password' => 'ABNEXUS_DB_PASSWORD',
        'runner_url' => 'ABNEXUS_RUNNER_URL',
        'runner_token' => 'ABNEXUS_RUNNER_TOKEN',
    ]
    as $k => $env
) {
    if (getenv($env) !== false) {
        $APP_CONFIG[$k] = getenv($env);
    }
}
date_default_timezone_set('Asia/Kathmandu');
if (function_exists('mysqli_report')) {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
}
require_once __DIR__ . '/lib/Numerics.php';
require_once __DIR__ . '/lib/MethodRegistry.php';
require_once __DIR__ . '/lib/Mailer.php';
require_once __DIR__ . '/lib/Upgrade.php';
function config(string $key) {
    global $APP_CONFIG;
    return $APP_CONFIG[$key] ?? null;
}
function base_url(): string {
    if (config('base_url') !== '') {
        return rtrim(config('base_url'), '/');
    }
    $s = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    if (str_ends_with($s, '/api')) {
        $s = substr($s, 0, -4);
    }
    return $s === '/' || $s === '.' ? '' : rtrim($s, '/');
}
function url(string $path = ''): string {
    return base_url() . '/' . ltrim($path, '/');
}
function e($v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function j($v): string {
    return json_encode($v, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
function db(): mysqli {
    static $c;
    if (!$c) {
        $c = new mysqli(
            config('db_host'),
            config('db_user'),
            config('db_password'),
            config('db_name'),
            (int) config('db_port'),
        );
        $c->set_charset('utf8mb4');
        $c->query("SET time_zone='+00:00'");
        Upgrade::run();
    }
    return $c;
}
function sql(string $q, array $params = []): mysqli_stmt {
    $s = db()->prepare($q);
    if ($params) {
        // Whole numbers bind as integers so LIMIT and numeric comparisons behave; everything else as text.
        $types = implode('', array_map(static fn($v) => is_int($v) || is_bool($v) ? 'i' : (is_float($v) ? 'd' : 's'), $params));
        $s->bind_param($types, ...$params);
    }
    $s->execute();
    return $s;
}
function rows(string $q, array $params = []): array {
    $s = sql($q, $params);
    $r = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $r;
}
function one(string $q, array $params = []): ?array {
    return rows($q, $params)[0] ?? null;
}
function write_sql(string $q, array $params = []): int {
    $s = sql($q, $params);
    $id = (int) db()->insert_id;
    $s->close();
    return $id;
}
function session_boot(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_name('ABNEXUSSESSID');
        session_start([
            'use_strict_mode' => 1,
            'use_only_cookies' => 1,
            'cookie_path' => base_url() . '/',
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
    }
    $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
}
function user(): ?array {
    $id = $_SESSION['user_id'] ?? null;
    if (!$id) {
        return null;
    }
    return one('SELECT user_id,name,email,role,decimal_places,created_at FROM users WHERE user_id=?', [$id]);
}
function csrf($token): void {
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        throw new HttpError(403, 'Your form expired. Refresh the page and try again.');
    }
}
final class HttpError extends RuntimeException {
    public function __construct(public int $status, string $message) {
        parent::__construct($message);
    }
}
function respond($data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo j($data);
    exit();
}
function input(): array {
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 100000) {
        throw new HttpError(413, 'Request is too large.');
    }
    try {
        $raw = file_get_contents('php://input', false, null, 0, 100001);
        if (strlen($raw) > 100000) {
            throw new HttpError(413, 'Request is too large.');
        }
        $v = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        throw new HttpError(400, 'Send valid JSON.');
    }
    if (!is_array($v)) {
        throw new HttpError(400, 'Expected a JSON object.');
    }
    return $v;
}
function ident($v): int {
    if (!is_scalar($v) || !preg_match('/^[1-9][0-9]*$/D', (string) $v)) {
        throw new HttpError(422, 'Invalid identifier.');
    }
    return (int) $v;
}
function method_record($id, bool $requireEngine = true): array {
    $m = one("SELECT * FROM methods WHERE method_id=? AND status='PUBLISHED'", [ident($id)]);
    if (!$m) {
        throw new HttpError(404, 'Method is not published.');
    }
    $m['key'] = $m['engine_key'];
    if ($requireEngine && !MethodRegistry::has($m['key'])) {
        throw new HttpError(
            422,
            'This method currently offers lessons and concept questions. Its calculation engine has not been installed.',
        );
    }
    return $m;
}
function require_admin(): array {
    $u = user();
    if (!$u) {
        throw new HttpError(401, 'Please sign in.');
    }
    if ($u['role'] !== 'ADMIN') {
        throw new HttpError(403, 'Administrator access required.');
    }
    return $u;
}
function method_input(array $d): array {
    $m = method_record($d['method_id'] ?? 0);
    $q = $d['input'] ?? [];
    if (!is_array($q)) {
        throw new HttpError(422, 'Invalid inputs.');
    }
    $q['method'] = $m['key'];
    return [$m, MethodRegistry::normalize($q)];
}
function user_tx(int $uid, callable $f) {
    db()->begin_transaction();
    try {
        one('SELECT user_id FROM users WHERE user_id=? FOR UPDATE', [$uid]);
        $r = $f();
        db()->commit();
        return $r;
    } catch (Throwable $e) {
        db()->rollback();
        throw $e;
    }
}
function progress(int $uid, int $mid, string $flag): void {
    if (!in_array($flag, ['learn_completed', 'solver_used', 'practice_completed', 'code_submitted'], true)) {
        throw new LogicException('Invalid progress flag.');
    }
    write_sql(
        "INSERT INTO user_method_progress (user_id,method_id,$flag) VALUES (?,?,1) ON DUPLICATE KEY UPDATE $flag=1,last_activity=CURRENT_TIMESTAMP",
        [$uid, $mid],
    );
}
function award(int $uid, string $type, int $source, string $key, float $points): float {
    if ($points <= 0 || one('SELECT role FROM users WHERE user_id=?', [$uid])['role'] === 'ADMIN') {
        return 0;
    }
    try {
        write_sql('INSERT INTO score_events (user_id,event_type,source_id,event_key,points) VALUES (?,?,?,?,?)', [
            $uid,
            $type,
            $source,
            'u' . $uid . ':' . $key,
            round($points, 2),
        ]);
        return round($points, 2);
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() === 1062) {
            return 0;
        }
        throw $e;
    }
}
function practice_progress(int $uid, int $mid): void {
    $a = one(
        'SELECT a.attempt_id FROM practice_attempts a JOIN practice_questions q ON a.question_id=q.question_id WHERE a.user_id=? AND q.method_id=? AND a.is_correct=1 LIMIT 1',
        [$uid, $mid],
    );
    $b = one(
        "SELECT a.attempt_id FROM iteration_attempts a JOIN iteration_problems p ON a.problem_id=p.problem_id WHERE a.user_id=? AND p.method_id=? AND a.status='EVALUATED' AND a.score>=80 LIMIT 1",
        [$uid, $mid],
    );
    if (
        $a &&
        ($b ||
            !MethodRegistry::supports(
                one('SELECT engine_key FROM methods WHERE method_id=?', [$mid])['engine_key'],
                'iteration',
            ))
    ) {
        progress($uid, $mid, 'practice_completed');
    }
}
function rate_limit(string $key, int $limit, int $seconds): void {
    $dir = __DIR__ . '/storage';
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    $path = $dir . '/rate-' . hash_hmac('sha256', $key, config('secret') ?: 'local-abnexus');
    $f = fopen($path, 'c+');
    if (!$f || !flock($f, LOCK_EX)) {
        throw new RuntimeException('Cannot open rate limiter.');
    }
    try {
        $v = json_decode(stream_get_contents($f), true);
        $now = time();
        if (!is_array($v) || ($v['until'] ?? 0) <= $now) {
            $v = ['until' => $now + $seconds, 'count' => 0];
        }
        if ($v['count'] >= $limit) {
            header('Retry-After: ' . max(1, $v['until'] - $now));
            throw new HttpError(429, 'Too many requests. Please wait and try again.');
        }
        $v['count']++;
        ftruncate($f, 0);
        rewind($f);
        fwrite($f, j($v));
    } finally {
        flock($f, LOCK_UN);
        fclose($f);
    }
}
function score_summary(int $uid): array {
    $tot = one('SELECT COALESCE(SUM(points),0) total FROM score_events WHERE user_id=?', [$uid]);
    $rank = one(
        'SELECT COUNT(*)+1 rank_no FROM (SELECT s.user_id,SUM(s.points) total FROM score_events s JOIN users u ON u.user_id=s.user_id WHERE u.role=\'STUDENT\' GROUP BY s.user_id HAVING total>?) t',
        [$tot['total']],
    );
    return [
        'total' => (float) $tot['total'],
        'rank' => (int) $rank['rank_no'],
        'breakdown' => rows(
            'SELECT event_type, SUM(points) points FROM score_events WHERE user_id=? GROUP BY event_type',
            [$uid],
        ),
        'solved' => (int) one("SELECT COUNT(*) n FROM solved_problems WHERE user_id=? AND status='SUCCESS'", [$uid])[
            'n'
        ],
        'attempts' => (int) one(
            'SELECT (SELECT COUNT(*) FROM practice_attempts WHERE user_id=?)+(SELECT COUNT(*) FROM iteration_attempts WHERE user_id=? AND status=\'EVALUATED\')+(SELECT COUNT(*) FROM code_submissions WHERE user_id=?) n',
            [$uid, $uid, $uid],
        )['n'],
    ];
}
