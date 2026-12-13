<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

function http_json(string $url, array $post = []): array {
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL is not enabled. Enable extension=curl in XAMPP php.ini and restart Apache.');
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    if ($post) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $response = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($response === false || $status < 200 || $status >= 300) {
        throw new RuntimeException('OAuth provider request failed. ' . $error . ' HTTP ' . $status);
    }
    $decoded = json_decode($response, true);
    if (!is_array($decoded)) throw new RuntimeException('OAuth provider returned an invalid response.');
    return $decoded;
}

try {
    $provider = (string)($_SESSION['oauth_provider'] ?? '');
    $expectedState = (string)($_SESSION['oauth_state'] ?? '');
    $state = (string)($_GET['state'] ?? '');
    $code = (string)($_GET['code'] ?? '');
    $role = (string)($_SESSION['oauth_role'] ?? 'Customer');
    unset($_SESSION['oauth_state'], $_SESSION['oauth_provider'], $_SESSION['oauth_role']);

    if ($expectedState === '' || $state === '' || !hash_equals($expectedState, $state)) {
        throw new RuntimeException('Sign-in verification failed. Please try again.');
    }
    if ($code === '') throw new RuntimeException('Sign-in was cancelled or no authorization code was returned.');

    if ($provider === 'google') {
        $token = http_json('https://oauth2.googleapis.com/token', [
            'code'=>$code,
            'client_id'=>GOOGLE_CLIENT_ID,
            'client_secret'=>GOOGLE_CLIENT_SECRET,
            'redirect_uri'=>APP_BASE_URL . '/oauth_callback.php',
            'grant_type'=>'authorization_code'
        ]);
        if (empty($token['access_token'])) throw new RuntimeException('Google did not return an access token.');
        $profile = http_json('https://www.googleapis.com/oauth2/v3/userinfo?access_token=' . urlencode($token['access_token']));
        $providerId = (string)($profile['sub'] ?? '');
        $email = strtolower((string)($profile['email'] ?? ''));
        $name = (string)($profile['name'] ?? 'EAT2Go User');
        if (empty($profile['email_verified'])) throw new RuntimeException('Google email must be verified.');
    } elseif ($provider === 'facebook') {
        $token = http_json('https://graph.facebook.com/v19.0/oauth/access_token?' . http_build_query([
            'client_id'=>FACEBOOK_APP_ID,
            'client_secret'=>FACEBOOK_APP_SECRET,
            'redirect_uri'=>APP_BASE_URL . '/oauth_callback.php',
            'code'=>$code
        ]));
        if (empty($token['access_token'])) throw new RuntimeException('Facebook did not return an access token.');
        $profile = http_json('https://graph.facebook.com/me?' . http_build_query([
            'fields'=>'id,name,email',
            'access_token'=>$token['access_token']
        ]));
        $providerId = (string)($profile['id'] ?? '');
        $email = strtolower((string)($profile['email'] ?? ''));
        $name = (string)($profile['name'] ?? 'EAT2Go User');
        if ($email === '') throw new RuntimeException('Facebook did not provide an email. Try email/password registration instead.');
    } else {
        throw new RuntimeException('Unknown sign-in provider.');
    }

    if ($providerId === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('The provider did not return a valid email and account ID.');
    }

    $pdo = db();
    $stmt = $pdo->prepare('SELECT id,full_name,email,role,provider,provider_id FROM users WHERE provider=:provider AND provider_id=:pid LIMIT 1');
    $stmt->execute(['provider'=>$provider, 'pid'=>$providerId]);
    $user = $stmt->fetch();
    $createdAccount = false;

    if (!$user) {
        // Link an existing email account only if it has no social provider ID; otherwise avoid silent account takeover.
        $stmt = $pdo->prepare('SELECT id,full_name,email,role,provider,provider_id FROM users WHERE email=:email LIMIT 1');
        $stmt->execute(['email'=>$email]);
        $existing = $stmt->fetch();
        if ($existing) {
            if (!empty($existing['provider_id']) && ($existing['provider'] !== $provider || $existing['provider_id'] !== $providerId)) {
                throw new RuntimeException('This email is linked to another sign-in method. Log in with the original method.');
            }
            $stmt = $pdo->prepare('UPDATE users SET provider=:provider,provider_id=:pid WHERE id=:id');
            $stmt->execute(['provider'=>$provider, 'pid'=>$providerId, 'id'=>$existing['id']]);
            $user = $existing;
            $user['provider'] = $provider;
            $user['provider_id'] = $providerId;
        } else {
            $allowedRoles = ['Customer', 'Delivery Rider', 'Staff', 'Store'];
            if (!in_array($role, $allowedRoles, true)) $role = 'Customer';
            $stmt = $pdo->prepare('INSERT INTO users (full_name,email,role,provider,provider_id) VALUES (:name,:email,:role,:provider,:pid)');
            $stmt->execute(['name'=>mb_substr($name,0,120), 'email'=>$email, 'role'=>$role, 'provider'=>$provider, 'pid'=>$providerId]);
            $user = ['id'=>(int)$pdo->lastInsertId(), 'full_name'=>$name, 'email'=>$email, 'role'=>$role, 'provider'=>$provider];
            $createdAccount = true;
        }
    }
    $loginUser = [
        'id'=>(int)$user['id'],
        'full_name'=>(string)$user['full_name'],
        'email'=>(string)$user['email'],
        'role'=>(string)$user['role'],
        'provider'=>$provider
    ];
    sync_role_profile($loginUser);
    if ($createdAccount && $loginUser['role'] === 'Customer') {
        create_customer_welcome_notification($pdo, (int)$loginUser['id']);
    }
    if ($loginUser['role'] === 'Store' && $createdAccount) {
        $pendingStore = $pdo->prepare(
            'UPDATE restaurant SET admin_approved=0 WHERE owner_user_id=:user_id'
        );
        $pendingStore->execute(['user_id' => (int)$loginUser['id']]);
    }
    if ($loginUser['role'] === 'Store' && !store_account_is_approved($pdo, (int)$loginUser['id'])) {
        $_SESSION['auth_notice'] = 'Your store account has been created and is waiting for admin approval. You can log in after it is approved.';
        header('Location: login.php?role=Store');
        exit;
    }
    session_regenerate_id(true);
    $_SESSION['user'] = $loginUser;
    set_remember_session_cookie(true);
    header('Location: ' . ($user['role'] === 'Customer'
        ? 'index.html?launch=1#store-dashboard'
        : 'dashboard.php'));
    exit;
} catch (Throwable $e) {
    http_response_code(400);
    ?><!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Sign-in error — EAT2Go</title><link rel="stylesheet" href="auth.css"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
</head><body><main class="auth-panel"><a class="brand" href="login.php" aria-label="EAT2Go login"><img class="brand-logo" src="assets/eat2go-logo.png" alt="EAT2Go"></a><div class="message"><?= e($e->getMessage()) ?></div><a href="login.php">Return to login</a></main><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous" defer></script>
</body></html><?php
}
