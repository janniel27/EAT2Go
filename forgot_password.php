<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if (!is_local_request()) {
    http_response_code(403);
    exit('Password reset is available only through localhost.');
}
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

$message = '';
$resetUrl = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    if (!verify_csrf()) {
        $message = 'Your session expired. Refresh the page and try again.';
    } else {
        $message = 'If an account exists for that email, a reset link is ready below. It expires in 15 minutes.';
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $pdo = db();
            $statement = $pdo->prepare('SELECT id FROM users WHERE email=:email LIMIT 1');
            $statement->execute(['email' => $email]);
            $userId = $statement->fetchColumn();

            if ($userId !== false) {
                $token = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $token);
                $pdo->beginTransaction();
                try {
                    $delete = $pdo->prepare('DELETE FROM password_resets WHERE user_id=:user_id');
                    $delete->execute(['user_id' => (int)$userId]);
                    $insert = $pdo->prepare(
                        'INSERT INTO password_resets (user_id,token_hash,expires_at)
                         VALUES (:user_id,:token_hash,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE))'
                    );
                    $insert->execute(['user_id' => (int)$userId, 'token_hash' => $tokenHash]);
                    $pdo->commit();
                    $resetUrl = APP_BASE_URL . '/reset_password.php?token=' . rawurlencode($token);
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $exception;
                }
            }
        }
    }
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#F28C28"><title>Reset password — EAT2Go</title><link rel="stylesheet" href="auth.css?v=20261202-local-password-reset"></head><body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<div class="auth-wrap"><main class="auth-panel" id="main-content">
<div class="topline"><a class="brand" href="index.html" aria-label="EAT2Go home"><img class="brand-logo" src="assets/eat2go-logo.png" alt="EAT2Go"></a><a class="back" href="login.php">Log in</a></div>
<p class="eyebrow">ACCOUNT RECOVERY</p><h1>Forgot password?</h1><p class="subtitle">Enter the email address on your account to create a one-time reset link on this computer.</p>
<?php if ($message !== ''): ?><div class="message <?= $resetUrl !== '' ? 'success' : '' ?>" role="status"><?= e($message) ?></div><?php endif; ?>
<?php if ($resetUrl !== ''): ?><p class="reset-link"><a href="<?= e($resetUrl) ?>">Continue to reset your password</a></p><?php endif; ?>
<form method="post" action="forgot_password.php" autocomplete="on">
<input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<label class="field">Email address<input type="email" name="email" required autocomplete="email" value="<?= e($email) ?>"></label>
<button class="primary" type="submit">Create reset link</button>
</form>
<p class="small-note">This local reset page works only from this computer using localhost. Links expire after 15 minutes and can be used once.</p>
</main><aside class="auth-art" aria-hidden="true"><div class="art-food">🔐</div><div class="art-caption">Secure access<br><strong>starts here.</strong></div></aside></div>
</body></html>
