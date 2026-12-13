<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$returnTo = safe_return_to((string)($_GET['return_to'] ?? $_POST['return_to'] ?? ''));
$authNotice = (string)($_SESSION['auth_notice'] ?? '');
unset($_SESSION['auth_notice']);
$signedInUser = current_user();
if ($signedInUser && ($signedInUser['role'] ?? '') === 'Store'
    && !store_account_is_approved(db(), (int)($signedInUser['id'] ?? 0))) {
    unset($_SESSION['user']);
    $signedInUser = null;
    $authNotice = 'Your store account is waiting for admin approval. You can log in after it is approved.';
}
$error = '';
$role = (string)($_GET['role'] ?? 'Customer');
$allowedRoles = ['Customer', 'Delivery Rider', 'Staff', 'Store', 'Store Staff'];
if ($role === 'Store Staff') $role = 'Store';
if (!in_array($role, $allowedRoles, true)) $role = 'Customer';
$accountSwitchMessage = '';
$signedInUser = current_user();
if ($signedInUser && ($signedInUser['role'] ?? '') === $role) {
    $user = $signedInUser;
    header('Location: ' . (($user['role'] ?? '') === 'Customer'
        ? ($returnTo ?? 'index.html?launch=1#store-dashboard')
        : 'dashboard.php'));
    exit;
}
if ($signedInUser) {
    $accountSwitchMessage = 'You are currently signed in as ' . (string)($signedInUser['role'] ?? 'another account') . '. Sign in with a ' . $role . ' account to continue.';
}
$showAccountSwitchPopup = $accountSwitchMessage !== '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role = (string)($_POST['role'] ?? $role);
    if (!in_array($role, $allowedRoles, true)) $role = 'Customer';
    if (!verify_csrf()) {
        $error = 'Your session expired. Refresh the page and try again.';
    } else {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $returnTo = safe_return_to((string)($_POST['return_to'] ?? ''));
        $stmt = db()->prepare('SELECT id,full_name,email,password_hash,role,provider FROM users WHERE email=:email LIMIT 1');
        $stmt->execute(['email'=>$email]);
        $user = $stmt->fetch();
        if ($user && $user['password_hash'] && password_verify($password, $user['password_hash'])) {
            if ($user['role'] === 'Store' && !store_account_is_approved(db(), (int)$user['id'])) {
                $authNotice = 'Your store account is waiting for admin approval. You can log in after it is approved.';
            } else {
                session_regenerate_id(true);
                unset($user['password_hash']);
                $_SESSION['user'] = $user;
                sync_role_profile($user);
                set_remember_session_cookie(isset($_POST['remember']) && $_POST['remember'] === '1');
                header('Location: ' . ($user['role'] === 'Customer'
                    ? ($returnTo ?? 'index.html?launch=1#store-dashboard')
                    : 'dashboard.php'));
                exit;
            }
        }
        if ($authNotice === '') {
            $error = 'Email or password is incorrect. If you registered with Google/Facebook, use that provider.';
        }
    }
}
$googleReady = GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '';
$facebookReady = FACEBOOK_APP_ID !== '' && FACEBOOK_APP_SECRET !== '';
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#F28C28"><title>Log in — EAT2Go</title><link rel="stylesheet" href="auth.css?v=20261203-focus-dark-toast"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
</head><body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<div class="auth-wrap"><main class="auth-panel" id="main-content">
<div class="topline"><a class="brand" href="index.html" aria-label="EAT2Go home"><img class="brand-logo" src="assets/eat2go-logo.png" alt="EAT2Go"></a><a class="back" href="index.html?launch=1#store-dashboard" data-auth-back>← Back</a></div>
<span class="role-badge">Signing in as <?= e($role) ?></span><p class="eyebrow">WELCOME BACK</p><h1>Log in to EAT2Go</h1><p class="subtitle">Sign in to continue to your account.</p>
<?php if ($accountSwitchMessage !== '' && !$showAccountSwitchPopup): ?><div class="message" role="status"><?= e($accountSwitchMessage) ?></div><?php endif; ?>
<?php if ($authNotice !== ''): ?><div class="message" role="status"><?= e($authNotice) ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="message" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($showAccountSwitchPopup): ?><dialog class="account-switch-popup" id="account-switch-popup" role="alertdialog" aria-labelledby="account-switch-title" aria-describedby="account-switch-description">
<span class="account-switch-icon" aria-hidden="true">!</span>
<h2 id="account-switch-title">Customer account required</h2>
<p id="account-switch-description"><?= e($accountSwitchMessage) ?></p>
<button type="button" class="primary" id="account-switch-continue">Continue to customer login</button>
</dialog><script>
const accountSwitchPopup = document.getElementById("account-switch-popup");
if (accountSwitchPopup && typeof accountSwitchPopup.showModal === "function") {
  accountSwitchPopup.showModal();
  document.getElementById("account-switch-continue").addEventListener("click", () => accountSwitchPopup.close());
}
</script><?php endif; ?>
<form method="post" action="login.php" autocomplete="on">
<input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="role" value="<?= e($role) ?>"><input type="hidden" name="return_to" value="<?= e($returnTo ?? '') ?>">
<label class="field">Email address<input type="email" name="email" required autocomplete="username" value="<?= e((string)($_POST['email'] ?? '')) ?>"></label>
<label class="field">Password<span class="password-control"><input id="login-password" type="password" name="password" required autocomplete="current-password"><button type="button" class="password-toggle" data-password-toggle="login-password" aria-label="Show password" aria-controls="login-password" aria-pressed="false" title="Show password"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle><path class="password-eye-slash" d="m3 3 18 18"></path></svg></button></span></label>
<div class="login-options"><label class="remember-option"><input type="checkbox" name="remember" value="1"> <span>Remember me</span></label><a class="forgot-password" href="forgot_password.php">Forgot password?</a></div>
<button class="primary" type="submit">Log in</button></form>
<p class="switch">Don't have an account? <a href="register.php?role=<?= urlencode($role) ?><?= $returnTo ? '&amp;return_to=' . rawurlencode($returnTo) : '' ?>">Create account</a></p>
<div class="or">OR SIGN IN WITH</div>
<a class="social-btn" href="oauth.php?provider=google&amp;role=<?= urlencode($role) ?>" <?= $googleReady ? '' : 'aria-disabled="true" onclick="event.preventDefault();alert(\'Configure Google OAuth credentials in config.php first.\')"' ?>><img class="social-logo" src="assets/google-login.png" alt="" aria-hidden="true"> Continue with Google</a>
<a class="social-btn" href="oauth.php?provider=facebook&amp;role=<?= urlencode($role) ?>" <?= $facebookReady ? '' : 'aria-disabled="true" onclick="event.preventDefault();alert(\'Configure Facebook OAuth credentials in config.php first.\')"' ?>><img class="social-logo" src="assets/facebook-login.png" alt="" aria-hidden="true"> Continue with Facebook</a>
<p class="small-note">Social sign-in needs OAuth credentials from Google and Meta. Email/password login works after importing the database.</p>
</main><aside class="auth-art" aria-hidden="true"><div class="art-food">🍟</div><div class="art-caption">Your next meal<br><strong>is waiting.</strong></div></aside></div><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous" defer></script>
<script>
const authBackLink = document.querySelector('[data-auth-back]');
const previousPage = document.referrer ? new URL(document.referrer) : null;
const appDirectory = window.location.pathname.slice(0, window.location.pathname.lastIndexOf('/') + 1);
if (authBackLink && window.history.length > 1 && previousPage
  && previousPage.origin === window.location.origin
  && previousPage.pathname.startsWith(appDirectory)
  && previousPage.pathname !== window.location.pathname) {
  authBackLink.addEventListener('click', event => {
    event.preventDefault();
    window.history.back();
  });
}
</script>
<script src="auth.js?v=20261203-password-eye-toggle" defer></script>
</body></html>
