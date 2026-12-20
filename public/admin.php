<?php
require __DIR__ . '/../backend/bootstrap.php';
session_boot();
header('Cache-Control: no-store');
try {
    $u = require_admin();
} catch (HttpError $e) {
    if ($e->status === 401) {
        header('Location: ' . url('admin-login.php'));
        exit;
    }
    http_response_code(403);
    echo '<p>Administrator access required. <a href="' . e(url('index.php')) . '">Return to your workspace</a></p>';
    exit;
} catch (Throwable $e) {
    error_log('Admin page: ' . $e);
    http_response_code(503);
    echo 'Run tools/setup.php to upgrade the database.';
    exit;
}
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="<?= e($_SESSION['csrf_token']) ?>">
    <meta name="app-base" content="<?= e(base_url()) ?>">
    <title>Admin studio · ABnexus</title>
    <link rel="stylesheet" href="<?= e(url('css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('vendor/katex/katex.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('css/extensions.css')) ?>">
</head>

<body class="admin-page"><a class="skip" href="#admin-main">Skip to content</a>
    <header class="admin-topbar"><a class="brand" href="<?= e(url('admin.php')) ?>"><span class="brand-icon">AB</span>
            ABnexus <span class="badge navy">Admin studio</span></a>
        <div class="row"><span class="small"><?= e($u['name']) ?></span><a class="btn"
                href="<?= e(url('index.php')) ?>">Student view ↗</a>
            <form action="<?= e(url('logout.php')) ?>" method="post"><input type="hidden" name="csrf"
                    value="<?= e($_SESSION['csrf_token']) ?>"><button class="signout">Sign out</button></form>
        </div>
    </header>
    <main id="admin-main">
        <div id="admin-app" aria-busy="true">
            <p class="loading">Loading your content studio…</p>
        </div>
    </main>

    <footer class="admin-footer">
        <span>
            &copy; <?= date('Y') ?> ABnexus. All rights reserved.
            <span class="footer-version">Version 1.0</span>
        </span>

        <a href="<?= e(url('about.php')) ?>">
            About ABnexus →
        </a>
    </footer>

    <div id="toast" role="status" aria-live="polite"></div>
    <script src="<?= e(url('vendor/katex/katex.min.js')) ?>" defer></script>
    <script type="module" src="<?= e(url('js/admin.js')) ?>"></script>
</body>

</html>