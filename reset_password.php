<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if (!is_local_request()) {
    http_response_code(403);
    exit('Password reset is available only through localhost.');
}
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$tokenIsValidFormat = preg_match('/\A[a-f0-9]{64}\z/', $token) === 1;
$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string)($_POST['password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    if (!verify_csrf()) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must contain at least 8 characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'The passwords do not match.';
    } elseif (!$tokenIsValidFormat) {
        $error = 'This reset link is invalid or has expired. Request a new one.';
    } else {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $statement = $pdo->prepare(
                'SELECT user_id FROM password_resets
                 WHERE token_hash=:token_hash AND expires_at > UTC_TIMESTAMP()
                 LIMIT 1 FOR UPDATE'
            );
            $statement->execute(['token_hash' => hash('sha256', $token)]);
            $userId = $statement->fetchColumn();

            if ($userId === false) {
                $pdo->rollBack();
                $error = 'This reset link is invalid or has expired. Request a new one.';
            } else {
                $update = $pdo->prepare('UPDATE users SET password_hash=:password_hash WHERE id=:user_id');
                $update->execute([
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'user_id' => (int)$userId,
                ]);
                $delete = $pdo->prepare('DELETE FROM password_resets WHERE user_id=:user_id');
                $delete->execute(['user_id' => (int)$userId]);
                $pdo->commit();
                $success = true;
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }
} elseif (!$tokenIsValidFormat) {
    $error = 'This reset link is invalid or has expired. Request a new one.';
} else {
    $statement = db()->prepare(
        'SELECT 1 FROM password_resets WHERE token_hash=:token_hash AND expires_at > UTC_TIMESTAMP() LIMIT 1'
    );
    $statement->execute(['token_hash' => hash('sha256', $token)]);
    if (!$statement->fetchColumn()) {
        $error = 'This reset link is invalid or has expired. Request a new one.';
    }
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#F28C28"><title>Choose a new password — EAT2Go</title><link rel="stylesheet" href="auth.css?v=20261203-thin-input-focus"></head><body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<div class="auth-wrap"><main class="auth-panel" id="main-content">
<div class="topline"><a class="brand" href="index.html" aria-label="EAT2Go home"><img class="brand-logo" src="assets/eat2go-logo.png" alt="EAT2Go"></a><a class="back" href="login.php">Log in</a></div>
<p class="eyebrow">ACCOUNT RECOVERY</p><h1>Choose a new password</h1>
<?php if ($success): ?>
<div class="message success" role="status">Your password has been updated. You can now log in with your new password.</div>
<a class="primary reset-login-link" href="login.php">Go to login</a>
<?php elseif ($error !== ''): ?>
<div class="message" role="alert"><?= e($error) ?></div>
<p class="switch"><a href="forgot_password.php">Request a new reset link</a></p>
<?php else: ?>
<p class="subtitle">Choose a password with at least 8 characters.</p>
<form method="post" action="reset_password.php" autocomplete="on">
<input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="token" value="<?= e($token) ?>">
<label class="field">New password<span class="password-control"><input id="reset-password" type="password" name="password" required minlength="8" autocomplete="new-password"><button type="button" class="password-toggle" data-password-toggle="reset-password" aria-label="Show password" aria-controls="reset-password" aria-pressed="false" title="Show password"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle><path class="password-eye-slash" d="m3 3 18 18"></path></svg></button></span></label>
<label class="field">Confirm new password<span class="password-control"><input id="reset-confirm-password" type="password" name="confirm_password" required minlength="8" autocomplete="new-password"><button type="button" class="password-toggle" data-password-toggle="reset-confirm-password" aria-label="Show password" aria-controls="reset-confirm-password" aria-pressed="false" title="Show password"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle><path class="password-eye-slash" d="m3 3 18 18"></path></svg></button></span></label>
<button class="primary" type="submit">Update password</button>
</form>
<?php endif; ?>
<p class="small-note">Reset links are single-use, expire after 15 minutes, and work only on localhost.</p>
</main><aside class="auth-art" aria-hidden="true"><div class="art-food">🔐</div><div class="art-caption">Secure access<br><strong>starts here.</strong></div></aside></div>
<script src="auth.js?v=20261203-password-eye-toggle" defer></script>
</body></html>
