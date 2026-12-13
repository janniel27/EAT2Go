<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function customer_presence_json(array $payload, int $status = 200): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $sessionUser = current_user();
    if (!$sessionUser) customer_presence_json(['message' => 'Sign in to continue.'], 401);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (($sessionUser['role'] ?? '') !== 'Admin') {
            customer_presence_json(['message' => 'Only administrators can view customer online status.'], 403);
        }

        $pdo = db();
        $adminQuery = $pdo->prepare("SELECT id FROM users WHERE id=:id AND role='Admin' LIMIT 1");
        $adminQuery->execute(['id' => (int)($sessionUser['id'] ?? 0)]);
        if (!$adminQuery->fetchColumn()) {
            unset($_SESSION['user']);
            customer_presence_json(['message' => 'Administrator access could not be verified. Please sign in again.'], 403);
        }

        $statusQuery = $pdo->query(
            "SELECT c.customer_id,p.last_seen_at,
                    CASE WHEN p.last_seen_at >= DATE_SUB(NOW(), INTERVAL " . CUSTOMER_ONLINE_WINDOW_SECONDS . " SECOND)
                         THEN 1 ELSE 0 END AS is_online
             FROM customer c
             LEFT JOIN users u ON u.id=c.user_id AND u.role='Customer'
             LEFT JOIN customer_presence p ON p.user_id=u.id
             ORDER BY c.customer_id"
        );
        $customers = array_map(static function (array $customer): array {
            $lastSeen = $customer['last_seen_at'] !== null
                ? (string)$customer['last_seen_at']
                : null;
            return [
                'customer_id' => (int)$customer['customer_id'],
                'online' => (bool)$customer['is_online'],
                'last_seen_label' => $lastSeen !== null
                    ? date('M j, Y g:i A', strtotime($lastSeen))
                    : 'No online activity recorded',
            ];
        }, $statusQuery->fetchAll());
        customer_presence_json(['customers' => $customers]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        customer_presence_json(['message' => 'This request method is not supported.'], 405);
    }
    if (($sessionUser['role'] ?? '') !== 'Customer') {
        customer_presence_json(['message' => 'Only customer accounts can update customer presence.'], 403);
    }

    $payload = json_decode(file_get_contents('php://input'), true);
    if (!is_array($payload)) customer_presence_json(['message' => 'Invalid request data.'], 400);
    $_POST['csrf_token'] = (string)($payload['csrf_token'] ?? '');
    if (!verify_csrf()) {
        customer_presence_json(['message' => 'Your session expired. Refresh the page and try again.'], 419);
    }

    $accountQuery = db()->prepare("SELECT id FROM users WHERE id=:id AND role='Customer' LIMIT 1");
    $accountQuery->execute(['id' => (int)($sessionUser['id'] ?? 0)]);
    $userId = (int)$accountQuery->fetchColumn();
    if ($userId < 1) {
        unset($_SESSION['user']);
        customer_presence_json(['message' => 'Your customer account could not be verified. Please sign in again.'], 401);
    }

    $savePresence = db()->prepare(
        'INSERT INTO customer_presence (user_id,last_seen_at)
         VALUES (:user_id,NOW())
         ON DUPLICATE KEY UPDATE last_seen_at=NOW()'
    );
    $savePresence->execute(['user_id' => $userId]);
    customer_presence_json(['online' => true]);
} catch (PDOException $exception) {
    error_log('Customer presence API database error: ' . $exception->getMessage());
    customer_presence_json(['message' => 'Customer online status is temporarily unavailable. Please try again.'], 500);
}
