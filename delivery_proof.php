<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

$user = current_user();
if (!$user) {
    http_response_code(401);
    exit('Please log in to view this delivery proof.');
}

$orderId = filter_var($_GET['order_id'] ?? null, FILTER_VALIDATE_INT);
if (!$orderId || $orderId < 1) {
    http_response_code(404);
    exit('Delivery proof not found.');
}

$pdo = db();
$role = (string)($user['role'] ?? '');
if ($role === 'Customer') {
    $proofQuery = $pdo->prepare(
        'SELECT d.proof_image,o.order_code
         FROM delivery d
         JOIN orders o ON o.order_id=d.order_id
         JOIN customer c ON c.customer_id=o.customer_id
         WHERE o.order_id=:order_id AND c.user_id=:user_id AND d.delivery_status=\'Delivered\'
         ORDER BY d.delivery_id DESC LIMIT 1'
    );
    $proofQuery->execute(['order_id' => $orderId, 'user_id' => (int)$user['id']]);
} elseif ($role === 'Delivery Rider') {
    $proofQuery = $pdo->prepare(
        'SELECT d.proof_image,o.order_code
         FROM delivery d
         JOIN orders o ON o.order_id=d.order_id
         JOIN rider r ON r.rider_id=d.rider_id
         WHERE d.order_id=:order_id AND r.user_id=:user_id AND d.delivery_status=\'Delivered\'
         ORDER BY d.delivery_id DESC LIMIT 1'
    );
    $proofQuery->execute(['order_id' => $orderId, 'user_id' => (int)$user['id']]);
} elseif ($role === 'Store') {
    $proofQuery = $pdo->prepare(
        'SELECT d.proof_image,o.order_code
         FROM delivery d
         JOIN orders o ON o.order_id=d.order_id
         WHERE d.order_id=:order_id
           AND d.delivery_status=\'Delivered\'
           AND d.delivery_id=(
               SELECT MAX(latest_delivery.delivery_id)
               FROM delivery latest_delivery
               WHERE latest_delivery.order_id=d.order_id
           )
           AND EXISTS (
               SELECT 1
               FROM order_item oi
               JOIN product p ON p.product_id=oi.product_id
               JOIN restaurant r ON r.restaurant_id=p.restaurant_id
               WHERE oi.order_id=d.order_id AND r.owner_user_id=:user_id
           )
         LIMIT 1'
    );
    $proofQuery->execute(['order_id' => $orderId, 'user_id' => (int)$user['id']]);
} elseif (in_array($role, ['Admin', 'Staff'], true)) {
    $proofQuery = $pdo->prepare(
        'SELECT d.proof_image,o.order_code
         FROM delivery d JOIN orders o ON o.order_id=d.order_id
         WHERE d.order_id=:order_id AND d.delivery_status=\'Delivered\'
         ORDER BY d.delivery_id DESC LIMIT 1'
    );
    $proofQuery->execute(['order_id' => $orderId]);
} else {
    http_response_code(404);
    exit('Delivery proof not found.');
}

$proof = $proofQuery->fetch();
$filename = $proof['proof_image'] ?? null;
$orderCode = $proof['order_code'] ?? '';
if (!is_string($filename) || $filename === '' || basename($filename) !== $filename
    || !is_string($orderCode) || $orderCode === '') {
    http_response_code(404);
    exit('Delivery proof not found.');
}

$proofDirectory = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'delivery_proofs');
$proofPath = $proofDirectory === false
    ? false
    : realpath($proofDirectory . DIRECTORY_SEPARATOR . $filename);
if ($proofDirectory === false || $proofPath === false || dirname($proofPath) !== $proofDirectory || !is_file($proofPath)) {
    http_response_code(404);
    exit('Delivery proof not found.');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($proofPath);
$allowedTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
if (!is_string($mime) || !isset($allowedTypes[$mime])) {
    http_response_code(415);
    exit('Unsupported delivery proof image.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($proofPath));
$safeOrderCode = preg_replace('/[^A-Z0-9-]/', '', strtoupper($orderCode));
header('Content-Disposition: inline; filename="delivery-proof-' . $safeOrderCode . '.' . $allowedTypes[$mime] . '"');
readfile($proofPath);
exit;
