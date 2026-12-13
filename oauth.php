<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$provider = (string)($_GET['provider'] ?? '');
$role = (string)($_GET['role'] ?? 'Customer');
$allowedRoles = ['Customer', 'Delivery Rider', 'Staff', 'Store'];
if (!in_array($role, $allowedRoles, true)) $role = 'Customer';

if ($provider === 'google') {
    if (GOOGLE_CLIENT_ID === '' || GOOGLE_CLIENT_SECRET === '') {
        http_response_code(503);
        exit('Google sign-in is not configured yet. Add GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in config.php.');
    }
    $authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id'=>GOOGLE_CLIENT_ID,
        'redirect_uri'=>APP_BASE_URL . '/oauth_callback.php',
        'response_type'=>'code',
        'scope'=>'openid email profile',
        'state'=>bin2hex(random_bytes(24)),
        'include_granted_scopes'=>'true'
    ]);
    $_SESSION['oauth_state'] = parse_url($authUrl, PHP_URL_QUERY);
    // Store state separately so the callback can verify it.
    parse_str((string)parse_url($authUrl, PHP_URL_QUERY), $query);
    $_SESSION['oauth_state'] = $query['state'];
    $_SESSION['oauth_provider'] = 'google';
    $_SESSION['oauth_role'] = $role;
    header('Location: ' . $authUrl);
    exit;
}
if ($provider === 'facebook') {
    if (FACEBOOK_APP_ID === '' || FACEBOOK_APP_SECRET === '') {
        http_response_code(503);
        exit('Facebook sign-in is not configured yet. Add FACEBOOK_APP_ID and FACEBOOK_APP_SECRET in config.php.');
    }
    $authUrl = 'https://www.facebook.com/v19.0/dialog/oauth?' . http_build_query([
        'client_id'=>FACEBOOK_APP_ID,
        'redirect_uri'=>APP_BASE_URL . '/oauth_callback.php',
        'response_type'=>'code',
        'scope'=>'email,public_profile',
        'state'=>bin2hex(random_bytes(24))
    ]);
    parse_str((string)parse_url($authUrl, PHP_URL_QUERY), $query);
    $_SESSION['oauth_state'] = $query['state'];
    $_SESSION['oauth_provider'] = 'facebook';
    $_SESSION['oauth_role'] = $role;
    header('Location: ' . $authUrl);
    exit;
}
http_response_code(400);
exit('Unknown sign-in provider.');
