<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function json_error(string $message, int $status): never {
    http_response_code($status);
    echo json_encode(['message' => $message]);
    exit;
}

$user = current_user();
if (!$user) json_error('Please log in before uploading a profile picture.', 401);
if (($user['role'] ?? '') !== 'Customer') json_error('Only customer accounts can upload a customer profile picture.', 403);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Method not allowed.', 405);
$_POST['csrf_token'] = (string)($_POST['csrf_token'] ?? '');
if (!verify_csrf()) json_error('Your session expired. Refresh the page and try again.', 419);
if (!isset($_FILES['profile_picture']) || !is_array($_FILES['profile_picture'])) json_error('Choose an image to upload.', 400);
$file = $_FILES['profile_picture'];
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) json_error('The upload failed. Please choose the image again.', 400);
if (($file['size'] ?? 0) < 1 || $file['size'] > 2 * 1024 * 1024) json_error('Choose an image smaller than 2 MB.', 413);

$tmp = (string)$file['tmp_name'];
if (!is_uploaded_file($tmp)) json_error('Invalid upload.', 400);
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($tmp);
$allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
if (!isset($allowed[$mime])) json_error('Use a JPG, PNG, or WebP image.', 415);
if (@getimagesize($tmp) === false) json_error('The uploaded file is not a valid image.', 415);

try {
    $pdo = db();
    $id = (int)$user['id'];
    $check = $pdo->prepare('SELECT customer_id, profile_picture FROM customer WHERE user_id = :id LIMIT 1');
    $check->execute(['id' => $id]);
    $customer = $check->fetch();
    if (!$customer) json_error('Customer profile not found. Please sign out and sign in again.', 404);

    $directory = __DIR__ . '/uploads/profile_pictures';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        json_error('Could not prepare the profile picture folder.', 500);
    }
    $filename = 'customer_' . $id . '_' . bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    $destination = $directory . '/' . $filename;
    if (!move_uploaded_file($tmp, $destination)) json_error('Could not save the uploaded image.', 500);
    $relativePath = 'uploads/profile_pictures/' . $filename;
    $update = $pdo->prepare('UPDATE customer SET profile_picture = :path WHERE user_id = :id');
    $update->execute(['path' => $relativePath, 'id' => $id]);

    $oldPath = (string)($customer['profile_picture'] ?? '');
    if ($oldPath !== '' && str_starts_with($oldPath, 'uploads/profile_pictures/')) {
        $oldFile = __DIR__ . '/' . $oldPath;
        if (is_file($oldFile) && realpath(dirname($oldFile)) === realpath($directory)) @unlink($oldFile);
    }
    echo json_encode(['profile_picture' => $relativePath]);
} catch (Throwable $exception) {
    if (isset($destination) && is_file($destination)) @unlink($destination);
    json_error('Could not save the profile picture. Check the database connection and try again.', 500);
}
