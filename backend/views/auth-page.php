<?php
/** Markup and client scripts for the sign-in, registration and password-reset pages. Loaded by auth.php. */

/*
|--------------------------------------------------------------------------
| REUSABLE PASSWORD FIELD
|--------------------------------------------------------------------------
*/

/**
 * Render a password input with an eye icon.
 */
function auth_password_field(
    string $id,
    string $name,
    string $label,
    string $placeholder,
    string $autocomplete = 'new-password',
): void {
    ?>
    <div class="password-field">

        <label for="<?= e($id) ?>">
            <?= e($label) ?>
        </label>

        <div class="password-input-wrapper">

            <input type="password" id="<?= e($id) ?>" name="<?= e($name) ?>" required minlength="8" maxlength="72"
                autocomplete="<?= e($autocomplete) ?>" placeholder="<?= e($placeholder) ?>" data-password-input>

            <button type="button" class="password-toggle" data-password-toggle="<?= e(
                $id,
            ) ?>" aria-label="Show password"
                aria-pressed="false" title="Show password">

                <!-- Eye icon -->
                <svg class="eye-open" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                    aria-hidden="true">
                    <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z" />
                    <circle cx="12" cy="12" r="3" />
                </svg>

                <!-- Eye-off icon -->
                <svg class="eye-closed" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                    aria-hidden="true">
                    <path d="M3 3l18 18" />
                    <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8" />
                    <path d="M9.9 5.2A11 11 0 0 1 12 5c6.4 0 10 7 10 7a14 14 0 0 1-3 3.8" />
                    <path d="M6.6 6.6C3.7 8.3 2 12 2 12s3.6 7 10 7a10 10 0 0 0 4-.8" />
                </svg>

            </button>

        </div>
    </div>
    <?php
}

/**
 * Shared password rules for registration and reset.
 */
function auth_password_rules(): void {
    ?>
    <p class="small muted">
        <strong>Password Requirements:</strong>
    </p>

    <ul class="password-rules" data-password-rules>
        <li data-rule="length">At least 8 characters</li>
        <li data-rule="upper">One uppercase letter</li>
        <li data-rule="lower">One lowercase letter</li>
        <li data-rule="number">One number</li>
        <li data-rule="special">One special character</li>
        <li data-rule="bytes">Maximum 72 bytes</li>
    </ul>
    <?php
}
?>

<!doctype html>
<html lang="en">

<head>

    <meta charset="utf-8">

    <meta name="viewport" content="width=device-width,initial-scale=1">

    <title>
        <?= e($pageTitles[$mode]) ?> · ABnexus
    </title>

    <link rel="stylesheet" href="<?= e(url('css/app.css')) ?>">

</head>

<body class="auth-page <?= $adminLogin ? 'admin-auth' : '' ?>">

    <main class="auth-layout">

        <!-- LEFT INTRODUCTION -->

        <section class="auth-intro">

            <a class="brand" href="<?= e(url()) ?>">

                <span class="brand-icon">AB</span>

                ABnexus

            </a>

            <div>

                <p class="eyebrow">
                    NUMERICAL METHODS · VERSION 1.0
                </p>

                <h1>
                    Understand the steps.<br>
                    Find your solution.
                </h1>

                <p>
                    Learn the theory, see each iteration,
                    and turn your understanding into working code.
                </p>

                <div class="auth-equation">
                    f(x) = x³ − x − 2<br>
                    <span>x ≈ 1.5213797</span>
                </div>

                <div class="pills">
                    <span>Bisection</span>
                    <span>Newton–Raphson</span>
                    <span>False Position</span>
                </div>

            </div>

            <p class="small">
                Your numerical methods learning workspace.
            </p>

        </section>

        <!-- AUTHENTICATION CARD -->

        <section class="auth-card">

            <?php if ($verifyEmail): ?>

                <!-- EMAIL VERIFICATION -->

                <p class="eyebrow">EMAIL VERIFICATION</p>

                <h2>Verify your email address</h2>

                <p class="muted">
                    Enter the six-digit code sent to
                    <strong><?= e($email) ?></strong>.
                </p>

                <?php if ($verificationMessage): ?>
                    <?= auth_notice($verificationMessage) ?>
                <?php endif; ?>

                <?php if ($error): ?>
                    <?= auth_notice($error, true) ?>
                <?php endif; ?>

                <form method="post" id="verifyForm">

                    <?= $csrfField ?>

                    <input type="hidden" name="action" value="verify">

                    <input type="hidden" name="otp" id="otpValue">

                    <p class="field-label" id="otpLabel">
                        Six-digit verification code
                    </p>

                    <div class="otp-inputs" id="otpInputs" role="group" aria-labelledby="otpLabel">

                        <?php for ($i = 0; $i < 6; $i++): ?>

                            <input type="text" class="otp-digit" inputmode="numeric" pattern="[0-9]" maxlength="1" autocomplete="<?= $i ===
                            0
                                ? 'one-time-code'
                                : 'off' ?>" aria-label="OTP digit <?= $i + 1 ?>" required>

                        <?php endfor; ?>

                    </div>

                    <button class="btn primary wide" type="submit">
                        Verify Email →
                    </button>

                </form>

                <form method="post" id="resendForm">

                    <?= $csrfField ?>

                    <input type="hidden" name="action" value="resend">

                    <button class="btn wide" type="submit" id="resendButton" <?= $resendSeconds > 0
                        ? 'disabled'
                        : '' ?>>

                        <span id="resendLabel">
                            <?= $resendSeconds > 0
                                ? 'Resend code in ' . $resendSeconds . 's'
                                : 'Resend verification code' ?>
                        </span>

                    </button>

                </form>

                <p class="small auth-switch">
                    <a href="<?= e(url('register.php')) ?>">
                        ← Back to registration
                    </a>
                </p>

            <?php elseif ($forgotPassword): ?>

                <!-- FORGOT PASSWORD -->

                <div class="auth-icon" aria-hidden="true">
                    ✉
                </div>

                <p class="eyebrow">ACCOUNT RECOVERY</p>

                <h2>Forgot your password?</h2>

                <p class="muted auth-lead">
                    No worries! Enter the email address associated
                    with your ABnexus account. We'll send you a secure
                    link to create a new password.
                </p>

                <?php if ($resetRequestMessage): ?>
                    <?= auth_notice($resetRequestMessage, false, 'Request received') ?>
                <?php endif; ?>

                <?php if ($error): ?>
                    <?= auth_notice($error, true) ?>
                <?php endif; ?>

                <form method="post" id="resetRequestForm">

                    <?= $csrfField ?>

                    <label for="resetEmail">
                        Email address
                    </label>

                    <input type="email" id="resetEmail" name="email" required maxlength="255" autocomplete="email"
                        placeholder="you@example.com" value="<?= e($email) ?>">

                    <div class="notice info auth-note">

                        <span aria-hidden="true">🔒</span>

                        <div>
                            <strong>Your account is protected</strong>

                            Reset links expire after 15 minutes
                            and can only be used once.
                        </div>

                    </div>

                    <button class="btn primary wide" type="submit" id="resetRequestButton" <?= $resetCooldownSeconds > 0
                        ? 'disabled'
                        : '' ?>>

                        <span id="resetRequestLabel">
                            <?= $resetCooldownSeconds > 0 ? 'Please wait...' : 'Send Reset Link →' ?>
                        </span>

                    </button>

                    <p class="auth-countdown" id="resetCountdown" <?= $resetCooldownSeconds > 0 ? '' : 'hidden' ?>>
                        You can request another link in

                        <strong id="resetCountdownTime">
                            <?= (int) $resetCooldownSeconds ?>s
                        </strong>
                    </p>

                </form>

                <p class="small auth-switch">
                    <a href="<?= e(url('login.php')) ?>">
                        ← Back to sign in
                    </a>
                </p>

            <?php elseif ($resetPassword): ?>

                <!-- RESET PASSWORD -->

                <p class="eyebrow">ACCOUNT RECOVERY</p>

                <h2>Create a new password</h2>

                <p class="muted auth-lead">
                    Choose a strong password to secure your
                    ABnexus account.
                </p>

                <?php if ($error): ?>
                    <?= auth_notice($error, true) ?>
                <?php endif; ?>

                <?php if ($resetTokenValid): ?>

                    <form method="post" id="newPasswordForm" data-password-form autocomplete="on">

                        <?= $csrfField ?>

                        <input type="hidden" name="token" value="<?= e($resetToken) ?>">

                        <?php auth_password_field(
                            'newPassword',
                            'password',
                            'New password',
                            'Enter your new password',
                        ); ?>

                        <?php auth_password_rules(); ?>

                        <?php auth_password_field(
                            'confirmPassword',
                            'confirm_password',
                            'Confirm new password',
                            'Enter your password again',
                        ); ?>

                        <p class="password-match" data-password-match aria-live="polite" aria-atomic="true"></p>

                        <button class="btn primary wide" type="submit">
                            Update Password →
                        </button>

                    </form>

                <?php else: ?>

                    <div class="notice info auth-note">

                        <span aria-hidden="true">ℹ</span>

                        <div>
                            <strong>Reset link unavailable</strong>

                            This link may have expired or already
                            been used. Request a new password reset
                            link to continue.
                        </div>

                    </div>

                    <a class="btn primary wide" href="<?= e(url('login.php?forgot=1')) ?>">
                        Request a New Link →
                    </a>

                <?php endif; ?>

                <p class="small auth-switch">
                    <a href="<?= e(url('login.php')) ?>">
                        ← Back to sign in
                    </a>
                </p>

            <?php else: ?>

                <!-- REGISTRATION / STUDENT LOGIN / ADMIN LOGIN -->

                <p class="eyebrow">LET'S GET STARTED</p>

                <h2>
                    <?= e($formCopy[$mode]['heading']) ?>
                </h2>

                <p class="muted">
                    <?= e($formCopy[$mode]['lead']) ?>
                </p>

                <?php if ($passwordResetSuccess): ?>
                    <?= auth_notice($passwordResetSuccess) ?>
                <?php endif; ?>

                <?php if ($error): ?>
                    <?= auth_notice($error, true) ?>
                <?php endif; ?>

                <form method="post" <?= $register ? 'data-password-form' : '' ?>>

                    <?= $csrfField ?>

                    <?php if ($register): ?>

                        <label>
                            Your name

                            <input type="text" name="name" required maxlength="100" autocomplete="name" value="<?= e(
                                $name,
                            ) ?>">
                        </label>

                    <?php endif; ?>

                    <label>
                        Email address

                        <input type="email" name="email" required maxlength="255" autocomplete="email"
                            value="<?= e($email) ?>">
                    </label>

                    <?php if ($register): ?>

                        <?php auth_password_field(
                            'registerPassword',
                            'password',
                            'Password',
                            'Create a strong password',
                        ); ?>

                        <?php auth_password_rules(); ?>

                        <?php auth_password_field(
                            'registerConfirmPassword',
                            'confirm_password',
                            'Confirm password',
                            'Enter your password again',
                        ); ?>

                        <p class="password-match" data-password-match aria-live="polite" aria-atomic="true"></p>

                    <?php else: ?>

                        <?php auth_password_field(
                            'loginPassword',
                            'password',
                            'Password',
                            'Enter your password',
                            'current-password',
                        ); ?>

                    <?php endif; ?>

                    <button class="btn primary wide" type="submit">
                        <?= e($formCopy[$mode]['button']) ?>
                        →
                    </button>

                </form>

                <?php if (!$register && !$adminLogin): ?>

                    <p class="small auth-switch">
                        <a href="<?= e(url('login.php?forgot=1')) ?>">
                            Forgot your password?
                        </a>
                    </p>

                <?php endif; ?>

                <?php if (!$adminLogin): ?>

                    <p class="small auth-switch">

                        <?= $register ? 'Already have an account?' : 'New to ABnexus?' ?>

                        <a href="<?= e(url($register ? 'login.php' : 'register.php')) ?>">
                            <?= $register ? 'Sign in' : 'Create an account' ?>
                        </a>

                    </p>

                <?php endif; ?>

                <p class="small auth-switch">

                    <a href="<?= e(url($adminLogin ? 'login.php' : 'admin-login.php')) ?>">

                        <?= $adminLogin ? '← Student sign in' : 'Administrator sign in →' ?>

                    </a>

                </p>

            <?php endif; ?>

        </section>

    </main>

    <!--
|--------------------------------------------------------------------------
| SHARED AUTHENTICATION JAVASCRIPT
|--------------------------------------------------------------------------
-->

    <script>
        (() => {
            'use strict';

            /*
            |--------------------------------------------------------------------------
            | COUNTDOWN
            |--------------------------------------------------------------------------
            */

            function countdown(seconds, tick, done) {
                let remaining = seconds;

                function step() {
                    if (remaining <= 0) {
                        done();
                        return;
                    }

                    tick(remaining--);

                    setTimeout(step, 1000);
                }

                step();
            }

            /*
            |--------------------------------------------------------------------------
            | PASSWORD VISIBILITY
            |--------------------------------------------------------------------------
            */

            document.querySelectorAll('[data-password-toggle]')
                .forEach(button => {

                    button.addEventListener('click', () => {

                        const input = document.getElementById(
                            button.dataset.passwordToggle
                        );

                        if (!input) return;

                        const visible = input.type === 'password';

                        input.type = visible ? 'text' : 'password';

                        button.classList.toggle(
                            'is-visible',
                            visible
                        );

                        button.setAttribute(
                            'aria-label',
                            visible ? 'Hide password' : 'Show password'
                        );

                        button.setAttribute(
                            'title',
                            visible ? 'Hide password' : 'Show password'
                        );

                        button.setAttribute(
                            'aria-pressed',
                            String(visible)
                        );

                    });

                });

            /*
            |--------------------------------------------------------------------------
            | SHARED PASSWORD VALIDATION
            |--------------------------------------------------------------------------
            */

            function checkPassword(value) {
                return {
                    length: Array.from(value).length >= 8,

                    upper: /[A-Z]/.test(value),

                    lower: /[a-z]/.test(value),

                    number: /[0-9]/.test(value),

                    special: /[^a-zA-Z0-9\s]/.test(value),

                    bytes: new TextEncoder().encode(value).length <= 72
                };
            }

            /*
            |--------------------------------------------------------------------------
            | REGISTRATION AND RESET PASSWORD FORMS
            |--------------------------------------------------------------------------
            */

            document.querySelectorAll('[data-password-form]')
                .forEach(form => {

                    const password = form.querySelector(
                        'input[name="password"]'
                    );

                    const confirm = form.querySelector(
                        'input[name="confirm_password"]'
                    );

                    const rules = form.querySelector(
                        '[data-password-rules]'
                    );

                    const matchMessage = form.querySelector(
                        '[data-password-match]'
                    );

                    if (!password || !rules) return;

                    function updateRules() {

                        const results = checkPassword(password.value);

                        Object.entries(results).forEach(
                            ([rule, valid]) => {

                                const item = rules.querySelector(
                                    `[data-rule="${rule}"]`
                                );

                                if (item) {
                                    item.classList.toggle(
                                        'valid',
                                        valid
                                    );
                                }
                            }
                        );

                        return Object.values(results).every(Boolean);
                    }

                    function updateMatch() {

                        if (!confirm || !matchMessage) {
                            return true;
                        }

                        const hasText = confirm.value !== '';

                        const matches =
                            hasText &&
                            password.value === confirm.value;

                        matchMessage.textContent = !hasText
                            ? ''
                            : matches
                                ? '✓ Passwords match'
                                : 'Passwords do not match';

                        matchMessage.classList.toggle(
                            'ok',
                            matches
                        );

                        matchMessage.classList.toggle(
                            'bad',
                            hasText && !matches
                        );

                        return !hasText || matches;
                    }

                    password.addEventListener('input', () => {
                        updateRules();
                        updateMatch();
                    });

                    if (confirm) {
                        confirm.addEventListener(
                            'input',
                            updateMatch
                        );
                    }

                    form.addEventListener('submit', event => {

                        const validPassword = updateRules();

                        const validMatch = !confirm ||
                            password.value === confirm.value;

                        updateMatch();

                        if (!validPassword || !validMatch) {

                            event.preventDefault();

                            if (!validPassword) {
                                password.focus();
                            } else {
                                confirm.focus();
                            }
                        }
                    });

                    updateRules();
                });

            /*
            |--------------------------------------------------------------------------
            | EMAIL OTP INPUTS
            |--------------------------------------------------------------------------
            */

            const boxes = [
                ...document.querySelectorAll('.otp-digit')
            ];

            const hiddenOtp = document.getElementById('otpValue');

            const verifyForm = document.getElementById('verifyForm');

            if (
                boxes.length === 6 &&
                hiddenOtp &&
                verifyForm
            ) {

                const digitsOnly = value =>
                    value.replace(/\D/g, '');

                function updateOtp() {
                    hiddenOtp.value = boxes
                        .map(box => box.value)
                        .join('');
                }

                function fillBoxes(digits, startIndex) {

                    digits = digitsOnly(digits);

                    for (
                        let i = 0;
                        i < digits.length &&
                        startIndex + i < 6;
                        i++
                    ) {
                        boxes[startIndex + i].value = digits[i];
                    }

                    updateOtp();

                    (
                        boxes.find(box => !box.value) ||
                        boxes[5]
                    ).focus();
                }

                boxes.forEach((box, index) => {

                    box.addEventListener('input', () => {

                        const digits = digitsOnly(box.value);

                        if (digits.length > 1) {
                            box.value = '';
                            fillBoxes(digits, index);
                            return;
                        }

                        box.value = digits.slice(0, 1);

                        updateOtp();

                        if (box.value && index < 5) {
                            boxes[index + 1].focus();
                        }
                    });

                    box.addEventListener('keydown', event => {

                        const goBack =
                            (
                                event.key === 'Backspace' &&
                                !box.value
                            ) ||
                            event.key === 'ArrowLeft';

                        if (goBack && index > 0) {
                            boxes[index - 1].focus();
                        }

                        if (
                            event.key === 'ArrowRight' &&
                            index < 5
                        ) {
                            boxes[index + 1].focus();
                        }
                    });

                    box.addEventListener('paste', event => {

                        event.preventDefault();

                        const pasted = digitsOnly(
                            event.clipboardData.getData('text')
                        ).slice(0, 6);

                        if (pasted) {
                            fillBoxes(pasted, 0);
                        }
                    });
                });

                verifyForm.addEventListener('submit', event => {

                    updateOtp();

                    if (!/^\d{6}$/.test(hiddenOtp.value)) {

                        event.preventDefault();

                        const firstEmpty = boxes.find(
                            box => !box.value
                        );

                        if (firstEmpty) {
                            firstEmpty.focus();
                        }
                    }
                });
            }

            /*
            |--------------------------------------------------------------------------
            | OTP RESEND COUNTDOWN
            |--------------------------------------------------------------------------
            */

            const resendButton = document.getElementById(
                'resendButton'
            );

            const resendLabel = document.getElementById(
                'resendLabel'
            );

            if (resendButton && resendLabel) {

                countdown(
                    <?= (int) $resendSeconds ?>,

                    seconds => {
                        resendButton.disabled = true;

                        resendLabel.textContent =
                            'Resend code in ' + seconds + 's';
                    },

                    () => {
                        resendButton.disabled = false;

                        resendLabel.textContent =
                            'Resend verification code';
                    }
                );
            }

            /*
            |--------------------------------------------------------------------------
            | PASSWORD RESET REQUEST COUNTDOWN
            |--------------------------------------------------------------------------
            */

            const requestButton = document.getElementById(
                'resetRequestButton'
            );

            const requestLabel = document.getElementById(
                'resetRequestLabel'
            );

            const requestNote = document.getElementById(
                'resetCountdown'
            );

            const requestTime = document.getElementById(
                'resetCountdownTime'
            );

            if (requestButton && requestLabel) {

                countdown(
                    <?= (int) $resetCooldownSeconds ?>,

                    seconds => {

                        requestButton.disabled = true;

                        requestLabel.textContent = 'Please wait...';

                        if (requestNote && requestTime) {
                            requestNote.hidden = false;

                            requestTime.textContent =
                                seconds + 's';
                        }
                    },

                    () => {

                        requestButton.disabled = false;

                        requestLabel.textContent =
                            'Send Reset Link →';

                        if (requestNote) {
                            requestNote.hidden = true;
                        }
                    }
                );
            }

        })();
    </script>

</body>

</html>