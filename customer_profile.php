<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$user = current_user();
if (!$user) {
    http_response_code(401);
    echo json_encode(['message' => 'Please log in first to view or update customer information.']);
    exit;
}
if (($user['role'] ?? '') !== 'Customer') {
    http_response_code(403);
    echo json_encode(['message' => 'Customer information is available to customer accounts only.']);
    exit;
}

try {
    $pdo = db();
    $stmt = $pdo->prepare('SELECT u.id, u.full_name, u.email, c.phone, c.address, c.profile_picture FROM users u LEFT JOIN customer c ON c.user_id = u.id WHERE u.id = :id LIMIT 1');
    $stmt->execute(['id' => (int)$user['id']]);
    $profile = $stmt->fetch();
    if (!$profile) {
        http_response_code(404);
        echo json_encode(['message' => 'Customer profile was not found. Please sign out and register or sign in again.']);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        echo json_encode([
            'full_name' => $profile['full_name'],
            'email' => $profile['email'],
            'phone' => $profile['phone'] ?? '',
            'address' => $profile['address'] ?? '',
            'profile_picture' => $profile['profile_picture'] ?? '',
            'csrf_token' => csrf_token()
        ]);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['message' => 'Method not allowed.']);
        exit;
    }

    $payload = json_decode(file_get_contents('php://input'), true);
    if (!is_array($payload)) {
        http_response_code(400);
        echo json_encode(['message' => 'Invalid request data.']);
        exit;
    }
    $_POST['csrf_token'] = (string)($payload['csrf_token'] ?? '');
    if (!verify_csrf()) {
        http_response_code(419);
        echo json_encode(['message' => 'Your session expired. Refresh the page and try again.']);
        exit;
    }

    $name = trim((string)($payload['full_name'] ?? ''));
    $email = strtolower(trim((string)($payload['email'] ?? '')));
    $phone = trim((string)($payload['phone'] ?? ''));
    $address = trim((string)($payload['address'] ?? ''));
    if ($name === '' || mb_strlen($name) > 120) {
        http_response_code(422);
        echo json_encode(['message' => 'Enter your full name (maximum 120 characters).']);
        exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
        http_response_code(422);
        echo json_encode(['message' => 'Enter a valid email address.']);
        exit;
    }
    if (mb_strlen($phone) > 30 || mb_strlen($address) > 255) {
        http_response_code(422);
        echo json_encode(['message' => 'Phone number must be at most 30 characters and address at most 255 characters.']);
        exit;
    }

    $pdo->beginTransaction();
    $updateUser = $pdo->prepare('UPDATE users SET full_name = :name, email = :email WHERE id = :id');
    $updateUser->execute(['name' => $name, 'email' => $email, 'id' => (int)$user['id']]);
    $updateCustomer = $pdo->prepare('INSERT INTO customer (user_id, name, email, phone, address) VALUES (:id, :name, :email, :phone, :address) ON DUPLICATE KEY UPDATE name = VALUES(name), email = VALUES(email), phone = VALUES(phone), address = VALUES(address)');
    $updateCustomer->execute(['id' => (int)$user['id'], 'name' => $name, 'email' => $email, 'phone' => $phone !== '' ? $phone : null, 'address' => $address !== '' ? $address : null]);
    $pdo->commit();

    $_SESSION['user']['full_name'] = $name;
    $_SESSION['user']['email'] = $email;
    echo json_encode(['full_name' => $name, 'email' => $email, 'phone' => $phone, 'address' => $address, 'profile_picture' => $profile['profile_picture'] ?? '', 'csrf_token' => csrf_token()]);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    http_response_code($exception->getCode() === '23000' ? 409 : 500);
    echo json_encode(['message' => $exception->getCode() === '23000' ? 'That email address is already used by another account.' : 'Database error. Confirm the EAT2Go database has been imported and try again.']);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['message' => 'Could not load or save customer information.']);
}
