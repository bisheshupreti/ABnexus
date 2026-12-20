<?php
/**
 * ABnexus Authentication Controller
 *
 * Features:
 * - Student registration with email OTP verification
 * - OTP resend and verification
 * - Student and administrator login
 * - Forgot password and secure password reset
 * - Password strength validation
 * - Password visibility toggles
 * - CSRF protection and rate limiting
 */

require_once __DIR__ . '/bootstrap.php';

session_boot();

/*
|--------------------------------------------------------------------------
| SECURITY HEADERS
|--------------------------------------------------------------------------
*/

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

/*
|--------------------------------------------------------------------------
| CONFIGURATION
|--------------------------------------------------------------------------
*/

const AUTH_MAIL_LOGO_WIDTH = 240;

const AUTH_LINK_INVALID = 'This password reset link is invalid or expired.';

$error = '';
$name = '';
$email = '';

$resendSeconds = 0;
$resetCooldownSeconds = 0;

$register = $register ?? false;
$adminLogin = $adminLogin ?? false;

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

$verifyEmail = $register && ($_GET['verify'] ?? '') === '1';

$forgotPassword = !$register && !$adminLogin && ($_GET['forgot'] ?? '') === '1';

$resetPassword = !$register && !$adminLogin && ($_GET['reset'] ?? '') === '1';

$resetToken = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';

$resetTokenValid = false;

/*
|--------------------------------------------------------------------------
| SHARED HELPERS
|--------------------------------------------------------------------------
*/

function auth_redirect(string $path): void {
    header('Location: ' . url($path));
    exit();
}

function auth_throttle(string $bucket, int $max, int $seconds): void {
    rate_limit($bucket . ':' . ($_SERVER['REMOTE_ADDR'] ?? 'local'), $max, $seconds);
}

function auth_post_string(string $key, bool $trim = false): string {
    $value = $_POST[$key] ?? null;

    if (!is_string($value)) {
        return '';
    }

    return $trim ? trim($value) : $value;
}

function auth_post_email(): string {
    $email = strtolower(auth_post_string('email', true));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
        throw new HttpError(422, 'Enter a valid email address.');
    }

    return $email;
}

/**
 * Database DATETIME values are stored in UTC.
 */
function auth_utc_timestamp(string $datetime): int|false {
    return strtotime($datetime . ' UTC');
}

function auth_valid_reset_token(string $token): bool {
    return (bool) preg_match('/^[a-f0-9]{64}$/', $token);
}

function auth_require_secret(): string {
    $secret = config('secret');

    if (!is_string($secret) || $secret === '') {
        throw new RuntimeException('Application secret is not configured.');
    }

    return $secret;
}

function auth_new_otp(): string {
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function auth_otp_hash(string $otp): string {
    return hash_hmac('sha256', $otp, auth_require_secret());
}

/**
 * Start a new authenticated session.
 */
function auth_start_session(int $userId): void {
    session_regenerate_id(true);

    $_SESSION['user_id'] = $userId;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Execute a database transaction.
 *
 * Returning a Throwable commits the transaction first,
 * then throws the exception.
 */
function auth_transaction(callable $work): void {
    $conn = db();

    $conn->begin_transaction();

    try {
        $failure = $work($conn);
        $conn->commit();
    } catch (Throwable $ex) {
        $conn->rollback();
        throw $ex;
    }

    if ($failure instanceof Throwable) {
        throw $failure;
    }
}

function auth_notice(string $message, bool $isError = false, string $title = ''): string {
    return '<div class="notice' .
        ($isError ? ' error' : '') .
        '" role="' .
        ($isError ? 'alert' : 'status') .
        '">' .
        ($title !== '' ? '<strong>' . e($title) . '</strong>' : '') .
        e($message) .
        '</div>';
}

/*
|--------------------------------------------------------------------------
| PASSWORD VALIDATION
|--------------------------------------------------------------------------
*/

/**
 * Shared password rules for registration and reset.
 */
function validate_strong_password(string $password): void {
    if (mb_strlen($password, 'UTF-8') < 8) {
        throw new HttpError(422, 'Password must contain at least 8 characters.');
    }

    if (strlen($password) > 72) {
        throw new HttpError(422, 'Password must not exceed 72 bytes.');
    }

    $required = [
        '/[A-Z]/' => 'uppercase letter',
        '/[a-z]/' => 'lowercase letter',
        '/[0-9]/' => 'number',
        '/[^a-zA-Z0-9\s]/' => 'special character',
    ];

    foreach ($required as $pattern => $description) {
        if (!preg_match($pattern, $password)) {
            throw new HttpError(422, 'Password must contain at least one ' . $description . '.');
        }
    }
}

/**
 * Validate a new password and its confirmation.
 */
function validate_new_password(string $password): void {
    validate_strong_password($password);

    $confirmation = auth_post_string('confirm_password');

    if ($password !== $confirmation) {
        throw new HttpError(422, 'The passwords do not match.');
    }
}

/*
|--------------------------------------------------------------------------
| ABSOLUTE URL GENERATION
|--------------------------------------------------------------------------
*/

/**
 * Generate a publicly accessible absolute URL.
 *
 * Assumes url() maps application-relative paths to the public
 * web root, and config('base_url') identifies the application URL.
 */
function auth_absolute_url(string $path): string {
    $assetUrl = url(ltrim($path, '/'));

    if (filter_var($assetUrl, FILTER_VALIDATE_URL)) {
        $parts = parse_url($assetUrl);

        if (!$parts || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            throw new RuntimeException('Invalid asset URL.');
        }

        return $assetUrl;
    }

    $base = config('base_url');

    if (is_string($base) && filter_var($base, FILTER_VALIDATE_URL)) {
        $parts = parse_url($base);

        if (!$parts || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) {
            throw new RuntimeException('Invalid application base URL.');
        }

        $origin = $parts['scheme'] . '://' . $parts['host'];

        if (isset($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }

        // Preserve any application subdirectory.
        $basePath = rtrim($parts['path'] ?? '', '/');

        return $origin . $basePath . '/' . ltrim($assetUrl, '/');
    }

    $host = $_SERVER['HTTP_HOST'] ?? '';

    if (!preg_match('/^[a-z0-9.-]+(?::[0-9]{1,5})?$/i', $host)) {
        throw new RuntimeException('Invalid application host.');
    }

    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    $scheme = $https ? 'https' : 'http';

    return $scheme . '://' . $host . '/' . ltrim($assetUrl, '/');
}

/*
|--------------------------------------------------------------------------
| EMAIL TEMPLATE
|--------------------------------------------------------------------------
*/

/**
 * Generate the email logo.
 */

/**
 * Generate the embedded ABnexus email logo.
 */
function auth_mail_logo_html(): string {
    $width = (int) AUTH_MAIL_LOGO_WIDTH;

    return '<img src="cid:abnexus_logo" ' .
        'alt="ABnexus" ' .
        'width="' .
        $width .
        '" ' .
        'style="' .
        'display:block;' .
        'margin:0 auto;' .
        'border:0;' .
        'outline:none;' .
        'height:auto;' .
        'max-width:100%;' .
        '">';
}

/**
 * Main branded email template.
 */
function auth_mail_html(string $heading, string $content, string $preheader = ''): string {
    $font = "system-ui,-apple-system,'Segoe UI',Roboto,Arial,sans-serif";

    $logo = auth_mail_logo_html();

    $headingH = e($heading);
    $preheaderH = e($preheader);

    $year = date('Y');

    return <<<HTML
    <!doctype html>
    <html lang="en">
    <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="color-scheme" content="light">
    <title>{$headingH}</title>
    </head>

    <body style="margin:0;padding:0;background:#f4f6f5;">

    <div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">
    {$preheaderH}
    </div>

    <table role="presentation" width="100%" cellpadding="0"
    cellspacing="0" border="0" bgcolor="#f4f6f5"
    style="background:#f4f6f5;">

    <tr>
    <td align="center" style="padding:32px 14px;">

    <table role="presentation" width="560" cellpadding="0"
    cellspacing="0" border="0" bgcolor="#ffffff"
    style="width:100%;max-width:560px;background:#ffffff;
    border:1px solid #dde5e2;border-radius:15px;">

    <tr>
    <td align="center"
    style="padding:28px 32px 22px;
    border-bottom:4px solid #087e76;">
    {$logo}
    </td>
    </tr>

    <tr>
    <td style="padding:32px;font-family:{$font};
    font-size:15px;line-height:1.6;color:#172f33;">

    <h1 style="margin:0 0 16px;font-size:22px;
    line-height:1.3;color:#084d48;font-family:{$font};">
    {$headingH}
    </h1>

    {$content}

    </td>
    </tr>

    <tr>
    <td align="center"
    style="padding:18px 32px;background:#f4f6f5;
    border-top:1px solid #dde5e2;
    font-family:{$font};font-size:12px;
    line-height:1.6;color:#62767b;">

    &copy; {$year} ABnexus &middot;
    Numerical Methods learning workspace<br>

    This is an automated message, please do not reply.

    </td>
    </tr>

    </table>
    </td>
    </tr>
    </table>
    </body>
    </html>
    HTML;
}

function auth_mail_paragraph(string $html, string $extraStyle = ''): string {
    return '<p style="margin:0 0 16px;' . $extraStyle . '">' . $html . '</p>';
}

function auth_mail_code_box(string $otp): string {
    return '<table role="presentation" align="center" ' .
        'cellpadding="0" cellspacing="0" border="0" ' .
        'style="margin:8px auto 22px;">' .
        '<tr><td align="center" bgcolor="#e6f3ef" ' .
        'style="background:#e6f3ef;border:1px solid #b9d7cd;' .
        'border-radius:12px;padding:16px 18px 16px 28px;' .
        'font-family:Consolas,\'Courier New\',monospace;' .
        'font-size:34px;font-weight:700;letter-spacing:10px;' .
        'color:#084d48;">' .
        e($otp) .
        '</td></tr></table>';
}

function auth_mail_button(string $url, string $label): string {
    return '<table role="presentation" align="center" ' .
        'cellpadding="0" cellspacing="0" border="0" ' .
        'style="margin:8px auto 22px;">' .
        '<tr><td align="center" bgcolor="#087e76" ' .
        'style="background:#087e76;border-radius:8px;">' .
        '<a href="' .
        e($url) .
        '" ' .
        'style="display:inline-block;padding:13px 28px;' .
        'font-family:Arial,sans-serif;font-size:15px;' .
        'font-weight:700;color:#ffffff;text-decoration:none;' .
        'border-radius:8px;">' .
        e($label) .
        '</a></td></tr></table>';
}

/*
|--------------------------------------------------------------------------
| OTP EMAIL
|--------------------------------------------------------------------------
*/

function auth_send_otp_mail(string $email, string $otp, bool $isResend): void {
    $intro = $isResend ? 'Your new verification code is:' : 'Your email verification code is:';

    $html =
        auth_mail_paragraph($intro, 'text-align:center;') .
        auth_mail_code_box($otp) .
        auth_mail_paragraph('This code expires in <strong>10 minutes</strong>.', 'text-align:center;') .
        auth_mail_paragraph(
            'If you did not request this, ignore this email.',
            'font-size:13px;color:#62767b;text-align:center;',
        );

    Mailer::send(
        $email,
        $isResend ? 'Your new ABnexus verification code' : 'Verify your ABnexus account',

        auth_mail_html(
            $isResend ? 'ABnexus Email Verification' : 'Welcome to ABnexus!',
            $html,
            'Your ABnexus verification code is ' . $otp,
        ),

        "Your ABnexus verification code is: $otp\n" . 'This code expires in 10 minutes.',
    );
}

/*
|--------------------------------------------------------------------------
| PASSWORD RESET EMAIL
|--------------------------------------------------------------------------
*/

function auth_send_reset_mail(string $email, string $userName, string $resetUrl): void {
    $html =
        auth_mail_paragraph('Hello ' . e($userName) . ',') .
        auth_mail_paragraph('We received a request to reset your ABnexus password.') .
        auth_mail_button($resetUrl, 'Reset Password') .
        auth_mail_paragraph('This link expires in <strong>15 minutes</strong> ' . 'and can only be used once.') .
        auth_mail_paragraph(
            'If the button does not work, copy and paste this link ' .
                'into your browser:<br>' .
                '<a href="' .
                e($resetUrl) .
                '" ' .
                'style="color:#087e76;word-break:break-all;">' .
                e($resetUrl) .
                '</a>',
            'font-size:12px;color:#62767b;',
        ) .
        auth_mail_paragraph('If you did not request this, ignore this email.', 'font-size:13px;color:#62767b;');

    Mailer::send(
        $email,
        'Reset your ABnexus password',

        auth_mail_html('ABnexus Password Reset', $html, 'Use this link to reset your ABnexus password.'),

        "We received a request to reset your ABnexus password.\n\n" .
            "Open this link to reset your password:\n" .
            $resetUrl .
            "\n\n" .
            'This link expires in 15 minutes and can only be used once.',
    );
}

/*
|--------------------------------------------------------------------------
| PASSWORD RESET RATE LIMIT
|--------------------------------------------------------------------------
|
| One request every 2 minutes.
| Maximum 3 requests per email per rolling hour.
|
*/

function password_reset_request_guard(string $email): void {
    $now = time();

    $dir = __DIR__ . '/storage';

    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create rate-limit storage.');
    }

    $secret = auth_require_secret();

    $key = hash_hmac('sha256', strtolower($email), $secret);

    $path = $dir . '/password-reset-email-' . $key;

    $file = fopen($path, 'c+');

    if (!$file) {
        throw new RuntimeException('Cannot access password reset rate limit.');
    }

    if (!flock($file, LOCK_EX)) {
        fclose($file);

        throw new RuntimeException('Cannot lock password reset rate limit.');
    }

    try {
        rewind($file);

        $stored = json_decode(stream_get_contents($file), true);

        $requests = is_array($stored) && is_array($stored['requests'] ?? null) ? $stored['requests'] : [];

        $requests = array_values(
            array_filter($requests, static fn($timestamp) => is_int($timestamp) && $timestamp > $now - 3600),
        );

        $wait = 0;

        if ($requests) {
            $wait = max(0, 120 - ($now - max($requests)));
        }

        if (count($requests) >= 3) {
            $wait = max($wait, 3600 - ($now - min($requests)));
        }

        if ($wait > 0) {
            $_SESSION['reset_cooldown_until'] = $now + $wait;

            header('Retry-After: ' . $wait);

            throw new HttpError(429, 'For your security, please wait before requesting another reset link.');
        }

        $requests[] = $now;

        $data = json_encode([
            'requests' => $requests,
        ]);

        if ($data === false) {
            throw new RuntimeException('Could not save rate-limit information.');
        }

        ftruncate($file, 0);
        rewind($file);

        if (fwrite($file, $data) === false) {
            throw new RuntimeException('Could not save rate-limit information.');
        }

        fflush($file);

        $_SESSION['reset_cooldown_until'] = $now + 120;
    } finally {
        flock($file, LOCK_UN);
        fclose($file);
    }
}

/*
|--------------------------------------------------------------------------
| REGISTRATION OTP
|--------------------------------------------------------------------------
*/

/**
 * Resend verification code.
 */
function resend_verification_code(string $email): void {
    auth_require_secret();

    $otp = auth_new_otp();
    $otpHash = auth_otp_hash($otp);

    $pending = null;

    auth_transaction(function () use ($email, $otpHash, &$pending) {
        $pending = one(
            'SELECT otp_hash, expires_at, attempts, last_sent_at
             FROM pending_registrations
             WHERE email = ?
             FOR UPDATE',
            [$email],
        );

        if (!$pending) {
            throw new HttpError(400, 'Registration request not found. Please register again.');
        }

        $lastSent = auth_utc_timestamp($pending['last_sent_at']);

        if ($lastSent === false || time() - $lastSent < 60) {
            throw new HttpError(429, 'Please wait before requesting another verification code.');
        }

        rate_limit('resend-email-v2:' . $email, 5, 3600);

        write_sql(
            'UPDATE pending_registrations
             SET otp_hash = ?,
                 expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 10 MINUTE),
                 attempts = 0,
                 last_sent_at = UTC_TIMESTAMP()
             WHERE email = ?',
            [$otpHash, $email],
        );

        return null;
    });

    try {
        auth_send_otp_mail($email, $otp, true);
    } catch (Throwable $ex) {
        error_log('ABnexus OTP resend: ' . $ex);

        write_sql(
            'UPDATE pending_registrations
             SET otp_hash = ?,
                 expires_at = ?,
                 attempts = ?,
                 last_sent_at = ?
             WHERE email = ? AND otp_hash = ?',
            [
                $pending['otp_hash'],
                $pending['expires_at'],
                (int) $pending['attempts'],
                $pending['last_sent_at'],
                $email,
                $otpHash,
            ],
        );

        throw new HttpError(503, 'We could not send your new verification code. Please try again later.');
    }
}

/**
 * Step 1: Create pending registration and send OTP.
 */
function start_registration(string $email, string $name, string $password): void {
    if ($name === '' || mb_strlen($name, 'UTF-8') > 100) {
        throw new HttpError(422, 'Enter a name of 1–100 characters.');
    }

    validate_new_password($password);

    if (one('SELECT user_id FROM users WHERE email = ?', [$email])) {
        throw new HttpError(422, 'This email is already registered. Sign in instead.');
    }

    $existingPending = one(
        'SELECT last_sent_at
         FROM pending_registrations
         WHERE email = ?',
        [$email],
    );

    if ($existingPending) {
        $lastSent = auth_utc_timestamp($existingPending['last_sent_at']);

        if ($lastSent !== false && $lastSent > time() - 60) {
            throw new HttpError(429, 'Please wait 60 seconds before requesting another verification code.');
        }
    }

    $otp = auth_new_otp();
    $otpHash = auth_otp_hash($otp);

    write_sql(
        'INSERT INTO pending_registrations
            (email, name, password_hash, otp_hash,
             expires_at, attempts, last_sent_at)
         VALUES
            (?, ?, ?, ?,
             DATE_ADD(UTC_TIMESTAMP(), INTERVAL 10 MINUTE),
             0, UTC_TIMESTAMP())
         ON DUPLICATE KEY UPDATE
            name = VALUES(name),
            password_hash = VALUES(password_hash),
            otp_hash = VALUES(otp_hash),
            expires_at = VALUES(expires_at),
            attempts = 0,
            last_sent_at = UTC_TIMESTAMP()',
        [$email, $name, password_hash($password, PASSWORD_DEFAULT), $otpHash],
    );

    try {
        auth_send_otp_mail($email, $otp, false);
    } catch (Throwable $ex) {
        error_log('ABnexus registration email: ' . $ex);

        write_sql(
            'DELETE FROM pending_registrations
             WHERE email = ? AND otp_hash = ?',
            [$email, $otpHash],
        );

        throw new HttpError(503, 'We could not send your verification email. Please try again later.');
    }
}

/**
 * Step 2: Verify OTP and create student account.
 */
function verify_registration_code(string $email, string $otp): void {
    $otpHash = auth_otp_hash($otp);

    auth_transaction(function () use ($email, $otpHash) {
        $pending = one(
            'SELECT email, name, password_hash, otp_hash,
                    expires_at, attempts
             FROM pending_registrations
             WHERE email = ?
             FOR UPDATE',
            [$email],
        );

        if (!$pending) {
            return new HttpError(400, 'Verification request not found. Please register again.');
        }

        $expires = auth_utc_timestamp($pending['expires_at']);

        if ($expires === false || $expires <= time()) {
            write_sql('DELETE FROM pending_registrations WHERE email = ?', [$email]);

            return new HttpError(400, 'Your verification code has expired. Please register again.');
        }

        if ((int) $pending['attempts'] >= 5) {
            return new HttpError(429, 'Too many incorrect attempts. Request a new verification code.');
        }

        if (!hash_equals($pending['otp_hash'], $otpHash)) {
            write_sql(
                'UPDATE pending_registrations
                 SET attempts = attempts + 1
                 WHERE email = ?',
                [$email],
            );

            return new HttpError(422, 'Incorrect verification code. Please try again.');
        }

        write_sql(
            'INSERT INTO users
                (name, email, password_hash, role)
             VALUES (?, ?, ?, ?)',
            [$pending['name'], $pending['email'], $pending['password_hash'], 'STUDENT'],
        );

        write_sql('DELETE FROM pending_registrations WHERE email = ?', [$email]);

        return null;
    });
}

/*
|--------------------------------------------------------------------------
| PASSWORD RESET
|--------------------------------------------------------------------------
*/

/**
 * Request a password reset.
 */
function request_password_reset(string $email): void {
    auth_throttle('password-reset-ip', 5, 900);

    password_reset_request_guard($email);

    $record = one(
        'SELECT user_id, email, name
         FROM users
         WHERE email = ?',
        [$email],
    );

    // Do not reveal whether the email exists.
    if (!$record) {
        return;
    }

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);

    write_sql('DELETE FROM password_resets WHERE user_id = ?', [$record['user_id']]);

    write_sql(
        'INSERT INTO password_resets
            (user_id, token_hash, expires_at)
         VALUES
            (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE))',
        [$record['user_id'], $tokenHash],
    );

    $resetUrl = auth_absolute_url('login.php?reset=1&token=' . urlencode($token));

    try {
        auth_send_reset_mail($email, (string) $record['name'], $resetUrl);
    } catch (Throwable $ex) {
        error_log('ABnexus password reset email: ' . $ex);

        write_sql(
            'DELETE FROM password_resets
             WHERE user_id = ? AND token_hash = ?',
            [$record['user_id'], $tokenHash],
        );

        throw new HttpError(503, 'We could not send the reset email. Please try again later.');
    }
}

/**
 * Complete a password reset.
 */
function complete_password_reset(string $token, string $password): void {
    if (!auth_valid_reset_token($token)) {
        throw new HttpError(400, AUTH_LINK_INVALID);
    }

    validate_new_password($password);

    $tokenHash = hash('sha256', $token);

    auth_transaction(function ($conn) use ($tokenHash, $password) {
        $reset = one(
            'SELECT reset_id, user_id, expires_at
             FROM password_resets
             WHERE token_hash = ?
             FOR UPDATE',
            [$tokenHash],
        );

        $expires = $reset ? auth_utc_timestamp($reset['expires_at']) : false;

        if (!$reset || $expires === false || $expires <= time()) {
            return new HttpError(400, AUTH_LINK_INVALID . ' Request a new one.');
        }

        $userId = (int) $reset['user_id'];

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $conn->prepare(
            'UPDATE users
             SET password_hash = ?
             WHERE user_id = ?',
        );

        $stmt->bind_param('si', $passwordHash, $userId);

        $stmt->execute();

        $updated = $stmt->affected_rows;

        $stmt->close();

        if ($updated < 1) {
            throw new RuntimeException('Password could not be updated.');
        }

        // Invalidate all outstanding reset links.
        write_sql('DELETE FROM password_resets WHERE user_id = ?', [$userId]);

        return null;
    });
}

/*
|--------------------------------------------------------------------------
| AUTHENTICATION
|--------------------------------------------------------------------------
*/

/**
 * Authenticate student or administrator.
 */
function authenticate_user(string $email, string $password, bool $adminLogin): int {
    $record = one(
        'SELECT user_id, password_hash, role
         FROM users
         WHERE email = ?',
        [$email],
    );

    // Verify even when the account does not exist.
    $dummyHash = '$2y$10$92IXUNpkjO0rJQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';

    $hash = $record['password_hash'] ?? $dummyHash;

    $valid = password_verify($password, $hash);

    if (!$record || !$valid || strlen($password) > 72) {
        throw new HttpError(422, 'Email or password is incorrect.');
    }

    $userId = (int) $record['user_id'];

    if ($adminLogin && $record['role'] !== 'ADMIN') {
        throw new HttpError(403, 'Administrator access is required for this sign-in.');
    }

    if (!$adminLogin && $record['role'] === 'ADMIN') {
        throw new HttpError(403, 'Use the Administrator sign-in link below for this account.');
    }

    if (password_needs_rehash($record['password_hash'], PASSWORD_DEFAULT)) {
        write_sql(
            'UPDATE users
             SET password_hash = ?
             WHERE user_id = ?',
            [password_hash($password, PASSWORD_DEFAULT), $userId],
        );
    }

    return $userId;
}

/*
|--------------------------------------------------------------------------
| MAIN AUTHENTICATION FLOW
|--------------------------------------------------------------------------
*/

try {
    // Redirect authenticated users.
    if (!$verifyEmail && !$forgotPassword && !$resetPassword && ($current = user())) {
        auth_redirect($current['role'] === 'ADMIN' ? 'admin.php' : 'index.php');
    }

    // Verify pending registration email.
    if ($verifyEmail) {
        $email = $_SESSION['pending_email'] ?? '';

        if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            unset($_SESSION['pending_email']);

            auth_redirect('register.php');
        }
    }

    // Validate reset link on GET.
    if ($resetPassword && !$isPost) {
        if (!auth_valid_reset_token($resetToken)) {
            throw new HttpError(400, AUTH_LINK_INVALID);
        }

        $reset = one(
            'SELECT reset_id
             FROM password_resets
             WHERE token_hash = ?
             AND expires_at > UTC_TIMESTAMP()',
            [hash('sha256', $resetToken)],
        );

        if (!$reset) {
            throw new HttpError(400, AUTH_LINK_INVALID . ' Request a new one.');
        }

        $resetTokenValid = true;
    }

    if ($isPost) {
        csrf($_POST['csrf'] ?? null);

        /*
        |--------------------------------------------------------------------------
        | EMAIL VERIFICATION
        |--------------------------------------------------------------------------
        */

        if ($verifyEmail) {
            $action = auth_post_string('action');

            if ($action === 'resend') {
                resend_verification_code($email);

                $_SESSION['verification_message'] = 'A new verification code has been sent to your email.';

                auth_redirect('register.php?verify=1');
            }

            if ($action !== 'verify') {
                throw new HttpError(400, 'Invalid verification request.');
            }

            auth_throttle('verify-otp-v2:' . $email, 10, 300);

            $otp = auth_post_string('otp', true);

            if (!preg_match('/^\d{6}$/', $otp)) {
                throw new HttpError(422, 'Enter a valid six-digit verification code.');
            }

            verify_registration_code($email, $otp);

            $record = one('SELECT user_id FROM users WHERE email = ?', [$email]);

            if (!$record) {
                throw new RuntimeException('Verified account could not be loaded.');
            }

            auth_start_session((int) $record['user_id']);

            unset($_SESSION['pending_email'], $_SESSION['verification_message']);

            auth_redirect('index.php');
        }

        /*
        |--------------------------------------------------------------------------
        | FORGOT PASSWORD
        |--------------------------------------------------------------------------
        */

        if ($forgotPassword) {
            auth_throttle('auth', 20, 300);

            $email = auth_post_email();

            $_SESSION['reset_request_email'] = $email;

            request_password_reset($email);

            $_SESSION['reset_request_message'] =
                'If an account exists with that email address, a reset link has been sent. Please check your inbox and spam folder.';

            auth_redirect('login.php?forgot=1');
        }

        /*
        |--------------------------------------------------------------------------
        | RESET PASSWORD
        |--------------------------------------------------------------------------
        */

        if ($resetPassword) {
            auth_throttle('password-reset-complete', 10, 300);

            complete_password_reset(auth_post_string('token'), auth_post_string('password'));

            $_SESSION['password_reset_success'] = 'Your password has been changed successfully. You can now sign in.';

            auth_redirect('login.php');
        }

        /*
        |--------------------------------------------------------------------------
        | REGISTRATION AND LOGIN
        |--------------------------------------------------------------------------
        */

        auth_throttle('auth', 20, 300);

        $name = auth_post_string('name', true);
        $email = auth_post_email();

        if ($register) {
            start_registration($email, $name, auth_post_string('password'));

            $_SESSION['pending_email'] = $email;

            auth_redirect('register.php?verify=1');
        }

        $userId = authenticate_user($email, auth_post_string('password'), $adminLogin);

        auth_start_session($userId);

        auth_redirect($adminLogin ? 'admin.php' : 'index.php');
    }
} catch (HttpError $ex) {
    $error = $ex->getMessage();

    http_response_code($ex->status);
} catch (Throwable $ex) {
    error_log('ABnexus auth: ' . $ex);

    $error = 'Something went wrong. Please try again later.';

    http_response_code(500);
}

/*
|--------------------------------------------------------------------------
| PAGE STATE
|--------------------------------------------------------------------------
*/

// OTP resend countdown.
if ($verifyEmail && $email) {
    try {
        $pendingStatus = one(
            'SELECT last_sent_at
             FROM pending_registrations
             WHERE email = ?',
            [$email],
        );

        if ($pendingStatus) {
            $lastSent = auth_utc_timestamp($pendingStatus['last_sent_at']);

            if ($lastSent !== false) {
                $resendSeconds = max(0, 60 - (time() - $lastSent));
            }
        }
    } catch (Throwable $ex) {
        error_log('ABnexus resend countdown: ' . $ex);
    }
}

// Password reset request form state.
if ($forgotPassword) {
    if (!$email) {
        $email = $_SESSION['reset_request_email'] ?? '';
    }

    $resetCooldownSeconds = max(0, (int) ($_SESSION['reset_cooldown_until'] ?? 0) - time());
}

// One-time messages.
$verificationMessage = '';

if ($verifyEmail) {
    $verificationMessage = $_SESSION['verification_message'] ?? '';

    unset($_SESSION['verification_message']);
}

$resetRequestMessage = $_SESSION['reset_request_message'] ?? '';

unset($_SESSION['reset_request_message']);

$passwordResetSuccess = $_SESSION['password_reset_success'] ?? '';

unset($_SESSION['password_reset_success']);

// Page mode.
$mode = $verifyEmail
    ? 'verify'
    : ($forgotPassword
        ? 'forgot'
        : ($resetPassword
            ? 'reset'
            : ($register
                ? 'register'
                : ($adminLogin
                    ? 'admin'
                    : 'login'))));

$pageTitles = [
    'verify' => 'Verify email',
    'forgot' => 'Forgot password',
    'reset' => 'Reset password',
    'register' => 'Create account',
    'admin' => 'Admin sign in',
    'login' => 'Student sign in',
];

$formCopy = [
    'register' => [
        'heading' => 'Create your student account',
        'lead' => 'Keep your practice, code and progress in one place.',
        'button' => 'Create Account',
    ],

    'admin' => [
        'heading' => 'Administrator sign in',
        'lead' => 'Manage methods, lessons, examples and question banks.',
        'button' => 'Admin sign in',
    ],

    'login' => [
        'heading' => 'Student sign in',
        'lead' => 'Continue from your last calculation.',
        'button' => 'Student sign in',
    ],
];

$csrfToken = (string) ($_SESSION['csrf_token'] ?? '');

$csrfField = '<input type="hidden" name="csrf" value="' . e($csrfToken) . '">';

// Page markup, form helpers and browser scripts live in their own file.
require __DIR__ . '/views/auth-page.php';
