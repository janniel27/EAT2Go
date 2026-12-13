<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function rider_location_json(array $payload, int $status = 200): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        rider_location_json(['message' => 'This request method is not supported.'], 405);
    }

    $sessionUser = current_user();
    if (!$sessionUser) rider_location_json(['message' => 'Sign in as the assigned rider to share location.'], 401);

    $accountQuery = db()->prepare('SELECT id,role FROM users WHERE id=:id LIMIT 1');
    $accountQuery->execute(['id' => (int)($sessionUser['id'] ?? 0)]);
    $account = $accountQuery->fetch();
    if (!$account || $account['role'] !== 'Delivery Rider') {
        rider_location_json(['message' => 'Only delivery riders can share rider location.'], 403);
    }

    $payload = json_decode(file_get_contents('php://input'), true);
    if (!is_array($payload)) rider_location_json(['message' => 'Invalid request data.'], 400);
    $_POST['csrf_token'] = (string)($payload['csrf_token'] ?? '');
    if (!verify_csrf()) rider_location_json(['message' => 'Your session expired. Refresh the page and try again.'], 419);

    $action = (string)($payload['action'] ?? '');
    if (!in_array($action, ['share', 'stop'], true)) {
        rider_location_json(['message' => 'Choose a valid location-sharing action.'], 422);
    }
    $deliveryId = filter_var($payload['delivery_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$deliveryId || $deliveryId < 1) rider_location_json(['message' => 'Choose a valid delivery.'], 422);

    $riderQuery = db()->prepare('SELECT rider_id FROM rider WHERE user_id=:user_id LIMIT 1');
    $riderQuery->execute(['user_id' => (int)$account['id']]);
    $riderId = (int)$riderQuery->fetchColumn();
    if (!$riderId) rider_location_json(['message' => 'Your rider profile is not linked to this account.'], 403);

    $latitude = null;
    $longitude = null;
    $accuracy = null;
    if ($action === 'share') {
        $latitude = filter_var($payload['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $longitude = filter_var($payload['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $accuracyValue = filter_var($payload['accuracy'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($latitude === false || $longitude === false
            || $latitude < -90 || $latitude > 90
            || $longitude < -180 || $longitude > 180) {
            rider_location_json(['message' => 'The device returned an invalid GPS location.'], 422);
        }
        if (!eat2go_point_in_lianga((float)$latitude, (float)$longitude)) {
            rider_location_json(['message' => 'Rider GPS sharing is available only inside Lianga, Surigao del Sur.'], 422);
        }
        if ($accuracyValue !== false && $accuracyValue !== null) {
            if ($accuracyValue < 0 || $accuracyValue > 50000) {
                rider_location_json(['message' => 'The GPS accuracy value is invalid.'], 422);
            }
            $accuracy = $accuracyValue;
        }
    }

    $pdo = db();
    $pdo->beginTransaction();
    $activeDelivery = $pdo->prepare(
        "SELECT d.delivery_id
         FROM delivery d
         JOIN orders o ON o.order_id=d.order_id
         WHERE d.delivery_id=:delivery_id AND d.rider_id=:rider_id
           AND d.delivery_status IN ('Assigned','In Transit')
           AND o.fulfillment_type='Delivery'
           AND o.status IN ('Ready for Pickup','Out for Delivery')
         FOR UPDATE"
    );
    $activeDelivery->execute(['delivery_id' => $deliveryId, 'rider_id' => $riderId]);
    if (!$activeDelivery->fetchColumn()) {
        $pdo->rollBack();
        rider_location_json(['message' => 'Location sharing is available only for your assigned active delivery.'], 404);
    }

    if ($action === 'share') {
        $update = $pdo->prepare(
            'UPDATE delivery
             SET rider_latitude=:latitude,rider_longitude=:longitude,
                 rider_location_accuracy=:accuracy,rider_location_updated_at=NOW()
             WHERE delivery_id=:delivery_id AND rider_id=:rider_id'
        );
        $update->execute([
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy' => $accuracy,
            'delivery_id' => $deliveryId,
            'rider_id' => $riderId,
        ]);
    } else {
        $update = $pdo->prepare(
            'UPDATE delivery
             SET rider_latitude=NULL,rider_longitude=NULL,
                 rider_location_accuracy=NULL,rider_location_updated_at=NULL
             WHERE delivery_id=:delivery_id AND rider_id=:rider_id'
        );
        $update->execute(['delivery_id' => $deliveryId, 'rider_id' => $riderId]);
    }
    $pdo->commit();

    rider_location_json([
        'message' => $action === 'share' ? 'Your live location was updated.' : 'Live location sharing stopped.',
        'updated_at' => $action === 'share' ? date('Y-m-d H:i:s') : null,
    ]);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Rider location API database error: ' . $exception->getMessage());
    rider_location_json(['message' => 'Rider location sharing is temporarily unavailable. Please try again.'], 500);
}
