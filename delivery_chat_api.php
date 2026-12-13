<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function delivery_chat_json(array $payload, int $status = 200): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function delivery_chat_context(PDO $pdo, int $orderId, bool $lock = false): ?array {
    $lockClause = $lock ? ' FOR UPDATE' : '';
    $statement = $pdo->prepare(
        "SELECT o.order_id,d.delivery_id,c.user_id AS customer_user_id,r.user_id AS rider_user_id
         FROM orders o
         JOIN customer c ON c.customer_id=o.customer_id
         JOIN delivery d ON d.delivery_id=(
             SELECT MAX(current_delivery.delivery_id)
             FROM delivery current_delivery
             WHERE current_delivery.order_id=o.order_id
         )
         LEFT JOIN rider r ON r.rider_id=COALESCE(d.rider_id,o.rider_id)
         WHERE o.order_id=:order_id
           AND o.fulfillment_type='Delivery'
           AND o.status IN ('Ready for Pickup','Out for Delivery')
           AND d.delivery_status IN ('Assigned','Picked Up','In Transit')
         LIMIT 1" . $lockClause
    );
    $statement->execute(['order_id' => $orderId]);
    $context = $statement->fetch();
    return $context ?: null;
}

try {
    $sessionUser = current_user();
    if (!$sessionUser) delivery_chat_json(['message' => 'Sign in to use delivery chat.'], 401);

    $accountQuery = db()->prepare('SELECT id,full_name,role FROM users WHERE id=:id LIMIT 1');
    $accountQuery->execute(['id' => (int)($sessionUser['id'] ?? 0)]);
    $account = $accountQuery->fetch();
    if (!$account || !in_array($account['role'], ['Customer', 'Delivery Rider'], true)) {
        delivery_chat_json(['message' => 'Only the customer and assigned rider can use delivery chat.'], 403);
    }

    $orderId = filter_var(
        $_SERVER['REQUEST_METHOD'] === 'GET' ? ($_GET['order_id'] ?? null) : null,
        FILTER_VALIDATE_INT
    );
    $payload = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $payload = json_decode(file_get_contents('php://input'), true);
        if (!is_array($payload)) delivery_chat_json(['message' => 'Invalid request data.'], 400);
        $_POST['csrf_token'] = (string)($payload['csrf_token'] ?? '');
        if (!verify_csrf()) delivery_chat_json(['message' => 'Your session expired. Refresh the page and try again.'], 419);
        $orderId = filter_var($payload['order_id'] ?? null, FILTER_VALIDATE_INT);
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        delivery_chat_json(['message' => 'This request method is not supported.'], 405);
    }

    if (!$orderId || $orderId < 1) delivery_chat_json(['message' => 'Choose a valid order code.'], 422);

    $pdo = db();
    $context = delivery_chat_context($pdo, (int)$orderId);
    $userId = (int)$account['id'];
    $isParticipant = $context && (
        ($account['role'] === 'Customer' && (int)$context['customer_user_id'] === $userId)
        || ($account['role'] === 'Delivery Rider' && (int)$context['rider_user_id'] === $userId)
    );
    if (!$isParticipant) delivery_chat_json(['message' => 'Chat is available only to the customer and assigned rider for an active delivery.'], 404);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $afterId = filter_var($_GET['after_id'] ?? 0, FILTER_VALIDATE_INT);
        if ($afterId === false || $afterId < 0) delivery_chat_json(['message' => 'Invalid chat position.'], 422);
        $direction = (int)$afterId === 0 ? 'DESC' : 'ASC';
        $messageQuery = $pdo->prepare(
            "SELECT dm.message_id,dm.sender_user_id,u.full_name AS sender_name,
                    CASE WHEN dm.sender_user_id=:viewer_id THEN 1 ELSE 0 END AS is_mine,
                    dm.message_text,DATE_FORMAT(dm.created_at,'%Y-%m-%d %H:%i:%s') AS created_at
             FROM delivery_message dm
             JOIN users u ON u.id=dm.sender_user_id
             WHERE dm.delivery_id=:delivery_id AND dm.message_id>:after_id
             ORDER BY dm.message_id {$direction}
             LIMIT 100"
        );
        $messageQuery->execute([
            'viewer_id' => $userId,
            'delivery_id' => (int)$context['delivery_id'],
            'after_id' => (int)$afterId,
        ]);
        $messages = $messageQuery->fetchAll();
        if ((int)$afterId === 0) $messages = array_reverse($messages);
        delivery_chat_json([
            'messages' => $messages,
            'csrf_token' => csrf_token(),
        ]);
    }

    $message = trim((string)($payload['message'] ?? ''));
    if ($message === '' || strlen($message) > 4000
        || preg_match('//u', $message) !== 1
        || preg_match_all('/./us', $message, $characters) === false
        || count($characters[0]) > 1000
        || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $message) === 1) {
        delivery_chat_json(['message' => 'Enter a message of 1-1000 characters.'], 422);
    }

    $pdo->beginTransaction();
    $lockedContext = delivery_chat_context($pdo, (int)$orderId, true);
    $stillParticipant = $lockedContext && (
        ($account['role'] === 'Customer' && (int)$lockedContext['customer_user_id'] === $userId)
        || ($account['role'] === 'Delivery Rider' && (int)$lockedContext['rider_user_id'] === $userId)
    );
    if (!$stillParticipant) {
        $pdo->rollBack();
        delivery_chat_json(['message' => 'This delivery is no longer active for chat.'], 404);
    }
    $insert = $pdo->prepare(
        'INSERT INTO delivery_message (delivery_id,sender_user_id,message_text)
         VALUES (:delivery_id,:sender_user_id,:message_text)'
    );
    $insert->execute([
        'delivery_id' => (int)$lockedContext['delivery_id'],
        'sender_user_id' => $userId,
        'message_text' => $message,
    ]);
    $messageId = (int)$pdo->lastInsertId();
    $pdo->commit();

    delivery_chat_json([
        'message_id' => $messageId,
        'csrf_token' => csrf_token(),
        'message' => 'Message sent.',
    ]);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Delivery chat database error: ' . $exception->getMessage());
    delivery_chat_json(['message' => 'Delivery chat is temporarily unavailable. Please try again.'], 500);
}
