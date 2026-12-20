<?php
require __DIR__ . '/../backend/bootstrap.php';
session_boot();
header('Cache-Control: no-store');
try {
    $u = user();
} catch (Throwable $ex) {
    error_log('ABnexus: ' . $ex);
    header('Location: ' . url('login.php'));
    exit;
}
if (!$u) {
    header('Location: ' . url('login.php'));
    exit;
}
$pages = ['dashboard' => 'Overview', 'methods' => 'Methods', 'learn' => 'Learn', 'solver' => 'Solver', 'practice' => 'Practice', 'code' => 'Code lab', 'history' => 'History', 'leaderboard' => 'Leaderboard', 'account' => 'Account'];
$page = $_GET['page'] ?? 'dashboard';
if (!is_string($page) || !isset($pages[$page]))
    $page = 'dashboard';
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="<?= e($_SESSION['csrf_token']) ?>">
    <meta name="app-base" content="<?= e(base_url()) ?>">
    <title><?= e($pages[$page]) ?> · ABnexus</title>
    <link rel="stylesheet" href="<?= e(url('css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('vendor/codemirror.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('vendor/katex/katex.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('css/extensions.css')) ?>">
</head>

<body data-page="<?= e($page) ?>"><a class="skip" href="#main">Skip to content</a>
    <aside class="sidebar"><a class="brand" href="<?= e(url()) ?>"><span class="brand-icon">AB</span> ABnexus</a><span
            class="workspace-label">LEARNING WORKSPACE</span>
        <nav aria-label="Main navigation">
            <?php $icons = ['dashboard' => '◈', 'methods' => '▦', 'learn' => '▤', 'solver' => 'ƒ', 'practice' => '✓', 'code' => '⌘', 'history' => '◷', 'leaderboard' => '♜', 'account' => '○'];
            foreach ($pages as $key => $label): ?><a class="nav-link <?= $key === $page ? 'active' : '' ?>"
                    <?= $key === $page ? 'aria-current="page"' : '' ?> href="<?= e(url('index.php?page=' . $key)) ?>"><span
                        aria-hidden="true"><?= e($icons[$key]) ?></span><?= e($label) ?></a><?php endforeach; ?>
        </nav>
        <div class="sidebar-bottom">
            <form method="post" action="<?= e(url('logout.php')) ?>"><input type="hidden" name="csrf"
                    value="<?= e($_SESSION['csrf_token']) ?>"><button class="signout">Sign out ↗</button></form>

            <div class="edition"><span class="live-dot"></span> Numerical methods <div class="version-line">
                    <span>Version 1.0</span><span>·</span><a href="<?= e(url('about.php')) ?>">About</a>
                </div>
            </div>
        </div>


    </aside>
    <div class="app-shell">
        <header class="topbar"><span class="breadcrumb">Workspace <span>/</span> <?= e($pages[$page]) ?></span>
            <div class="topbar-tools"><label class="precision-select">Decimal places<select id="decimal-places"
                        aria-label="Decimal places"><?php for ($n = 0; $n <= 12; $n++): ?>
                            <option value="<?= $n ?>" <?= $n == (int) $u['decimal_places'] ? 'selected' : '' ?>><?= $n ?>
                            </option>
                        <?php endfor; ?>
                    </select></label><?php if ($u['role'] === 'ADMIN'): ?><a class="btn navy"
                        href="<?= e(url('admin.php')) ?>">Admin studio</a><?php endif; ?><a class="profile-chip"
                    href="<?= e(url('index.php?page=account')) ?>"><span
                        class="avatar"><?= e(mb_strtoupper(mb_substr($u['name'], 0, 1))) ?></span><span><?= e($u['name']) ?></span></a>
            </div>
        </header>
        <main id="main" tabindex="-1">
            <div id="app" aria-busy="true">
                <p class="loading">Loading your workspace…</p>
            </div>
        </main>
        <footer class="app-footer"><span> &copy; <?= date('Y') ?> ABnexus. All rights reserved.
                · Version 1.0 · <a class="footer-about" href="<?= e(url('about.php')) ?>">About
                    ABnexus</a></span><span>Learn. Calculate. Practise. Build.</span></footer>
    </div>
    <div id="toast" role="status" aria-live="polite"></div>
    <dialog id="detail-dialog">
        <div class="dialog-top">
            <h2>Attempt details</h2><button class="btn" id="close-dialog" type="button">Close ×</button>
        </div>
        <div id="detail-body"></div>
    </dialog>
    <script src="<?= e(url('vendor/katex/katex.min.js')) ?>" defer></script>
    <script src="<?= e(url('vendor/plotly-basic.min.js')) ?>" defer></script>
    <script src="<?= e(url('vendor/codemirror.min.js')) ?>" defer></script>
    <script src="<?= e(url('vendor/python.min.js')) ?>" defer></script>
    <script src="<?= e(url('vendor/clike.min.js')) ?>" defer></script>
    <script type="module" src="<?= e(url('js/app.js')) ?>"></script>
</body>

</html>