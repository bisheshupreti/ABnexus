<?php
require __DIR__ . '/../backend/bootstrap.php';
session_boot();
$u = null;
try {
    $u = user();
} catch (Throwable $e) {
}
$back = $u && $u['role'] === 'ADMIN' ? 'admin.php' : 'index.php';
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>About ABnexus</title>
    <link rel="stylesheet" href="<?= e(url('css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('vendor/katex/katex.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('css/extensions.css')) ?>">
</head>

<body class="about-page"><a class="skip" href="#about-main">Skip to content</a>
    <header class="about-nav"><a class="brand" href="<?= e(url($back)) ?>"><span class="brand-icon">AB</span>
            ABnexus</a>
        <div class="row"><span class="badge navy">Version 1.0</span><a class="btn"
                href="<?= e(url($back)) ?>"><?= $u ? 'Back to workspace' : 'Open workspace' ?> ↗</a></div>
    </header>
    <main id="about-main">
        <section class="about-hero">
            <div>
                <p class="eyebrow">ABOUT ABNEXUS</p>
                <h1>Understand the method.<br><em>See the mathematics.</em></h1>
                <p class="about-lead">A numerical methods workspace that connects explanations, calculations and
                    practice. Follow the reasoning behind a result, then make it your own.</p>
                <div class="row"><a class="btn primary" href="<?= e(url('index.php?page=methods')) ?>">Explore the
                        methods
                        →</a><a class="about-anchor" href="#learning-loop">How it works ↓</a></div>
                <div class="about-facts">
                    <div><strong>03</strong><span>Core root-finding methods</span></div>
                    <div><strong>01</strong><span>Connected learning workspace</span></div>
                </div>
            </div>
            <div class="about-art">
                <div class="about-art-heading"><span class="live-dot"></span> From a question to a solution</div>
                <div data-about-math="f(x)=x^3-x-2" class="about-equation"></div><svg viewBox="0 0 440 310" role="img"
                    aria-label="Graph of x cubed minus x minus two crossing the x axis near 1.52138">
                    <defs>
                        <pattern id="about-grid" width="40" height="40" patternUnits="userSpaceOnUse">
                            <path d="M 40 0 L 0 0 0 40" fill="none" stroke="#d9e8e3" stroke-width="1" />
                        </pattern>
                    </defs>
                    <rect x="30" y="20" width="380" height="260" fill="url(#about-grid)" />
                    <path d="M30 180 H410 M70 20 V280" fill="none" stroke="#a0b9b1" stroke-width="1.5" />
                    <path id="about-curve" fill="none" stroke="#087e76" stroke-width="4" />
                    <circle id="about-root" cy="180" r="7" fill="#172f50" stroke="white" stroke-width="3" /><text
                        x="380" y="202" fill="#637a73" font-size="13">x</text><text x="81" y="35" fill="#637a73"
                        font-size="13">f(x)</text>
                </svg>
                <div class="about-result"><span>Root approximation</span><strong>1.521380</strong><span
                        class="badge">Reasoning made visible</span></div>
            </div>
        </section>
        <section id="learning-loop" class="about-section">
            <div class="about-section-heading">
                <p class="eyebrow">THE LEARNING LOOP</p>
                <h2>More than a final answer.</h2>
                <p>Move between ideas, worked solutions and practice at your own pace.</p>
            </div>
            <div class="about-grid">
                <?php foreach ([['01', 'Learn the idea', 'Read the theory, follow a clear algorithm and explore a worked example with textbook formulas.'], ['02', 'See it work', 'Set your own inputs. Inspect the solution, supported graphs and individual iterations where the method uses them.'], ['03', 'Practise with purpose', 'Check your understanding with questions, complete available exercises and learn from the feedback.'], ['04', 'Keep your progress', 'Revisit saved attempts, build learning milestones and continue from your own history.']] as [$n, $title, $text]): ?>
                    <article class="about-feature"><span><?= $n ?></span>
                        <h3><?= e($title) ?></h3>
                        <p><?= e($text) ?></p>
                    </article><?php endforeach; ?>
            </div>
        </section>
        <section class="about-methods">
            <div>
                <p class="eyebrow">START WITH THE FOUNDATIONS</p>
                <h2>Three ways to find a root.</h2>
                <p>Bisection, Newton–Raphson and False Position form the core catalogue. The platform can grow into
                    other numerical families as their engines and lessons are added.</p>
            </div>
            <div class="about-method-list">
                <div><strong>Bisection</strong><span>Keep narrowing a valid bracket.</span></div>
                <div><strong>Newton–Raphson</strong><span>Follow a tangent to the next estimate.</span></div>
                <div><strong>False Position</strong><span>Use a secant while retaining a bracket.</span></div>
            </div>
        </section>
        <section class="about-section about-principles">
            <div>
                <p class="eyebrow">CLEAR MATHEMATICS</p>
                <h2>Display precision is a choice.<br>Accuracy has its own rules.</h2>
                <p>Choose how many decimal places you see. Calculations retain their internal precision, and iterative
                    methods stop using their tolerance tests. Two estimates can look identical after rounding while
                    still differing internally.</p><a class="about-anchor"
                    href="<?= e(url('index.php?page=solver')) ?>">Explore a calculation →</a>
            </div>
            <div class="about-precision"><span class="badge navy">Same display · different internal values</span>
                <div><span>Internal value</span><strong>1.5213623046875</strong></div>
                <div><span>At 3 decimal places</span><strong>1.521</strong></div>
                <p>The full-precision table view lets you see what rounding hides.</p>
            </div>
        </section>
        <section class="about-closing">
            <p class="eyebrow">ROOM TO GROW</p>
            <h2>A method should choose its own form.</h2>
            <p>Some methods need iteration tables. Others need matrices, formula steps or a direct result. ABnexus
                separates learning content from calculation engines and their displays, so each method can use the
                representation it needs.</p><a class="btn" href="<?= e(url($back)) ?>">Return to your workspace →</a>
        </section>
    </main>
    <footer class="about-footer"><span class="brand"><span class="brand-icon">AB</span> ABnexus</span><span>
                   &copy; <?= date('Y') ?> ABnexus. All rights reserved.
                · Version 1.0 · Learn with understanding</span></footer>
    <script src="<?= e(url('vendor/katex/katex.min.js')) ?>" defer></script>
    <script type="module" src="<?= e(url('js/about.js')) ?>"></script>
</body>

</html>