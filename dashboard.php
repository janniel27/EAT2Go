<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_login();
$user = current_user();
$role = (string)($user['role'] ?? 'Customer');
if ($role === 'Store' && !store_account_is_approved(db(), (int)($user['id'] ?? 0))) {
    unset($_SESSION['user']);
    $_SESSION['auth_notice'] = 'Your store account is waiting for admin approval. You can log in after it is approved.';
    header('Location: login.php?role=Store');
    exit;
}
sync_role_profile($user);
if ($role === 'Customer') {
    header('Location: index.html?launch=1#store-dashboard');
    exit;
}
$pdo = db();
$flashMessage = (string)($_SESSION['dashboard_flash'] ?? '');
$flashError = (bool)($_SESSION['dashboard_flash_error'] ?? false);
unset($_SESSION['dashboard_flash'], $_SESSION['dashboard_flash_error']);

function dashboard_redirect(string $message, bool $error = false, string $location = 'dashboard.php'): never {
    $_SESSION['dashboard_flash'] = $message;
    $_SESSION['dashboard_flash_error'] = $error;
    header('Location: ' . $location);
    exit;
}

function dashboard_customer_phone_uri(?string $phone): ?string {
    $number = preg_replace('/[\s().-]+/', '', trim((string)$phone));
    if (!is_string($number) || preg_match('/^\+?[0-9]{7,15}$/D', $number) !== 1) return null;
    return $number;
}

function dashboard_render_rider_customer_contact(?string $phone): void {
    $displayPhone = trim((string)$phone);
    $phoneUri = dashboard_customer_phone_uri($displayPhone);
    echo '<section class="rider-customer-contact" aria-label="Customer contact">';
    echo '<div class="rider-customer-contact-number"><span>Customer contact</span>';
    if ($displayPhone === '') {
        echo '<strong>Phone number not provided</strong>';
    } elseif ($phoneUri !== null) {
        echo '<a class="rider-customer-phone" href="tel:' . e($phoneUri) . '">' . e($displayPhone) . '</a>';
    } else {
        echo '<strong>' . e($displayPhone) . '</strong><small>Call and message links are unavailable for this number format.</small>';
    }
    echo '</div>';
    if ($phoneUri !== null) {
        echo '<div class="rider-customer-contact-actions">';
        echo '<a class="rider-customer-contact-action rider-customer-contact-action--call" href="tel:' . e($phoneUri) . '"><i class="bi bi-telephone-fill" aria-hidden="true"></i> Call</a>';
        echo '<a class="rider-customer-contact-action rider-customer-contact-action--message" href="sms:' . e($phoneUri) . '" title="Open the device SMS app"><i class="bi bi-chat-dots-fill" aria-hidden="true"></i> SMS</a>';
        echo '</div>';
    }
    echo '</section>';
}

function dashboard_save_image_upload(
    array $file,
    string $relativeDirectory,
    string $filenamePrefix,
    int $maxBytes,
    string $imageType
): ?array {
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) return null;
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('Each ' . $imageType . ' must be 2 MB or smaller.');
    }
    if ($error !== UPLOAD_ERR_OK) throw new RuntimeException('The image upload failed. Please choose the image again.');
    if ((int)($file['size'] ?? 0) < 1 || (int)$file['size'] > $maxBytes) {
        throw new RuntimeException('Choose a ' . $imageType . ' that is 2 MB or smaller.');
    }

    $temporaryPath = (string)($file['tmp_name'] ?? '');
    if (!is_uploaded_file($temporaryPath)) throw new RuntimeException('The image upload was invalid. Please choose it again.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $dimensions = @getimagesize($temporaryPath);
    if (!isset($extensions[$mime]) || $dimensions === false || $dimensions[0] > 6000 || $dimensions[1] > 6000) {
        throw new RuntimeException('Use a valid JPG, PNG, or WebP image no larger than 6000 x 6000 pixels.');
    }

    $directory = __DIR__ . '/' . $relativeDirectory;
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not prepare the image upload folder.');
    }
    $filename = $filenamePrefix . '_' . bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
    $destination = $directory . '/' . $filename;
    if (!move_uploaded_file($temporaryPath, $destination)) {
        throw new RuntimeException('Could not save the image. Please try again.');
    }

    return ['path' => $relativeDirectory . '/' . $filename, 'absolute_path' => $destination];
}

function dashboard_save_store_image(array $file, int $storeId, string $kind): ?array {
    return dashboard_save_image_upload(
        $file,
        'uploads/store_media',
        'store_' . $storeId . '_' . $kind,
        2 * 1024 * 1024,
        'store image'
    );
}

function dashboard_save_product_image(array $file, int $storeId): ?array {
    return dashboard_save_image_upload(
        $file,
        'uploads/product_media',
        'product_' . $storeId,
        2 * 1024 * 1024,
        'product photo'
    );
}

function dashboard_remove_uploaded_image(array $upload): void {
    $path = (string)($upload['absolute_path'] ?? '');
    if (is_file($path) && !unlink($path)) error_log('EAT2Go could not remove a temporary image upload.');
}

function dashboard_remove_store_upload(array $upload): void {
    dashboard_remove_uploaded_image($upload);
}

function dashboard_remove_replaced_image(?string $relativePath, string $relativeDirectory): void {
    if ($relativePath === null || !str_starts_with($relativePath, $relativeDirectory . '/')) return;
    $directory = realpath(__DIR__ . '/' . $relativeDirectory);
    $oldFile = realpath(__DIR__ . '/' . $relativePath);
    if ($directory !== false && $oldFile !== false && dirname($oldFile) === $directory && is_file($oldFile) && !unlink($oldFile)) {
        error_log('EAT2Go could not remove a replaced uploaded image.');
    }
}

function dashboard_remove_replaced_store_image(?string $relativePath): void {
    dashboard_remove_replaced_image($relativePath, 'uploads/store_media');
}

function dashboard_remove_replaced_product_image(?string $relativePath): void {
    dashboard_remove_replaced_image($relativePath, 'uploads/product_media');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        http_response_code(419);
        exit('Your session expired. Refresh the page and try again.');
    }

    $action = (string)($_POST['action'] ?? '');
    $userId = (int)$user['id'];
    $storeIdQuery = $pdo->prepare('SELECT restaurant_id FROM restaurant WHERE owner_user_id=:user_id LIMIT 1');
    $storeIdQuery->execute(['user_id' => $userId]);
    $ownedStoreId = (int)($storeIdQuery->fetchColumn() ?: 0);

    if ($action === 'save-role-profile' && $role === 'Delivery Rider') {
        $name = trim((string)($_POST['profile_name'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $vehicleNumber = trim((string)($_POST['vehicle_number'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120 || mb_strlen($phone) > 30 || mb_strlen($vehicleNumber) > 50) {
            dashboard_redirect('Enter a rider name and keep the phone and vehicle details within their length limits.', true, 'dashboard.php?view=profile');
        }

        $pdo->beginTransaction();
        $profileQuery = $pdo->prepare('SELECT rider_id FROM rider WHERE user_id=:user_id FOR UPDATE');
        $profileQuery->execute(['user_id' => $userId]);
        $riderId = (int)$profileQuery->fetchColumn();
        if (!$riderId) {
            $pdo->rollBack();
            dashboard_redirect('Your rider profile is not linked to this account. Contact an administrator.', true, 'dashboard.php?view=profile');
        }
        $saveProfile = $pdo->prepare('UPDATE rider SET name=:name,phone=:phone,vehicle_number=:vehicle WHERE rider_id=:id AND user_id=:user_id');
        $saveProfile->execute([
            'name' => $name,
            'phone' => $phone !== '' ? $phone : null,
            'vehicle' => $vehicleNumber !== '' ? $vehicleNumber : null,
            'id' => $riderId,
            'user_id' => $userId,
        ]);
        $saveUser = $pdo->prepare('UPDATE users SET full_name=:name WHERE id=:user_id');
        $saveUser->execute(['name' => $name, 'user_id' => $userId]);
        $pdo->commit();
        $_SESSION['user']['full_name'] = $name;
        dashboard_redirect('Rider profile updated.', false, 'dashboard.php?view=profile');
    }

    if ($action === 'save-role-profile' && $role === 'Store') {
        $restaurantName = trim((string)($_POST['restaurant_name'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));
        $contactNumber = trim((string)($_POST['contact_number'] ?? ''));
        $latitudeInput = trim((string)($_POST['restaurant_latitude'] ?? ''));
        $longitudeInput = trim((string)($_POST['restaurant_longitude'] ?? ''));
        if (!$ownedStoreId) {
            dashboard_redirect('Your store profile is not linked to this account. Contact an administrator.', true, 'dashboard.php?view=profile');
        }
        if ($restaurantName === '' || mb_strlen($restaurantName) > 150 || $address === '' || mb_strlen($address) > 255 || mb_strlen($contactNumber) > 30) {
            dashboard_redirect('Enter a store name and address, and keep the contact number within 30 characters.', true, 'dashboard.php?view=profile');
        }
        $restaurantLatitude = null;
        $restaurantLongitude = null;
        if ($latitudeInput !== '' || $longitudeInput !== '') {
            $restaurantLatitude = filter_var($latitudeInput, FILTER_VALIDATE_FLOAT);
            $restaurantLongitude = filter_var($longitudeInput, FILTER_VALIDATE_FLOAT);
            if ($restaurantLatitude === false || $restaurantLongitude === false
                || $restaurantLatitude < -90 || $restaurantLatitude > 90
                || $restaurantLongitude < -180 || $restaurantLongitude > 180) {
                dashboard_redirect('Choose a valid store map pin before saving.', true, 'dashboard.php?view=profile');
            }
            if (!eat2go_point_in_lianga((float)$restaurantLatitude, (float)$restaurantLongitude)) {
                dashboard_redirect('The store map pin must be inside Lianga, Surigao del Sur.', true, 'dashboard.php?view=profile');
            }
        }

        $currentStoreQuery = $pdo->prepare('SELECT logo,cover_image FROM restaurant WHERE restaurant_id=:id AND owner_user_id=:user_id');
        $currentStoreQuery->execute(['id' => $ownedStoreId, 'user_id' => $userId]);
        $currentStore = $currentStoreQuery->fetch();
        if (!$currentStore) {
            dashboard_redirect('Your store profile is no longer linked to this account. Contact an administrator.', true, 'dashboard.php?view=profile');
        }

        $newUploads = [];
        try {
            $logoUpload = dashboard_save_store_image($_FILES['store_logo'] ?? [], $ownedStoreId, 'logo');
            if ($logoUpload !== null) $newUploads[] = $logoUpload;
            $coverUpload = dashboard_save_store_image($_FILES['store_cover'] ?? [], $ownedStoreId, 'cover');
            if ($coverUpload !== null) $newUploads[] = $coverUpload;
        } catch (RuntimeException $exception) {
            foreach ($newUploads as $upload) dashboard_remove_store_upload($upload);
            dashboard_redirect($exception->getMessage(), true, 'dashboard.php?view=profile');
        } catch (Throwable $exception) {
            foreach ($newUploads as $upload) dashboard_remove_store_upload($upload);
            throw $exception;
        }

        try {
            $pdo->beginTransaction();
            $storeLock = $pdo->prepare('SELECT restaurant_id FROM restaurant WHERE restaurant_id=:id AND owner_user_id=:user_id FOR UPDATE');
            $storeLock->execute(['id' => $ownedStoreId, 'user_id' => $userId]);
            if (!$storeLock->fetchColumn()) {
                $pdo->rollBack();
                foreach ($newUploads as $upload) dashboard_remove_store_upload($upload);
                dashboard_redirect('Your store profile is no longer linked to this account. Contact an administrator.', true, 'dashboard.php?view=profile');
            }

            $saveProfile = $pdo->prepare('UPDATE restaurant SET restaurant_name=:name,address=:address,restaurant_latitude=:latitude,restaurant_longitude=:longitude,contact_number=:contact,logo=:logo,cover_image=:cover WHERE restaurant_id=:id AND owner_user_id=:user_id');
            $saveProfile->execute([
                'name' => $restaurantName,
                'address' => $address,
                'latitude' => $restaurantLatitude,
                'longitude' => $restaurantLongitude,
                'contact' => $contactNumber !== '' ? $contactNumber : null,
                'logo' => $logoUpload['path'] ?? $currentStore['logo'],
                'cover' => $coverUpload['path'] ?? $currentStore['cover_image'],
                'id' => $ownedStoreId,
                'user_id' => $userId,
            ]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            foreach ($newUploads as $upload) dashboard_remove_store_upload($upload);
            throw $exception;
        }

        if ($logoUpload !== null) dashboard_remove_replaced_store_image($currentStore['logo'] !== null ? (string)$currentStore['logo'] : null);
        if ($coverUpload !== null) dashboard_remove_replaced_store_image($currentStore['cover_image'] !== null ? (string)$currentStore['cover_image'] : null);
        dashboard_redirect('Store profile updated.', false, 'dashboard.php?view=profile');
    }

    if ($action === 'update-order' && in_array($role, ['Admin', 'Staff', 'Store'], true)) {
        $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
        $nextStatus = (string)($_POST['status'] ?? '');
        if (!$orderId) dashboard_redirect('Invalid order code.', true);
        $pdo->beginTransaction();
        $orderQuery = $pdo->prepare('SELECT order_id,order_code,status,fulfillment_type FROM orders WHERE order_id=:id FOR UPDATE');
        $orderQuery->execute(['id' => $orderId]);
        $order = $orderQuery->fetch();
        if (!$order) {
            $pdo->rollBack();
            dashboard_redirect('Order not found.', true);
        }
        if ($role === 'Store') {
            $scope = $pdo->prepare(
                'SELECT COUNT(DISTINCT p.restaurant_id) AS store_count,
                        SUM(CASE WHEN p.restaurant_id=:store_id THEN 1 ELSE 0 END) AS own_items
                 FROM order_item oi JOIN product p ON p.product_id=oi.product_id
                 WHERE oi.order_id=:order_id'
            );
            $scope->execute(['store_id' => $ownedStoreId, 'order_id' => $orderId]);
            $scopeData = $scope->fetch();
            if (!$ownedStoreId || (int)$scopeData['own_items'] < 1) {
                $pdo->rollBack();
                dashboard_redirect('You are not assigned to this order.', true);
            }
            if ((int)$scopeData['store_count'] !== 1) {
                $pdo->rollBack();
                dashboard_redirect('This order contains products from multiple stores and cannot be processed by one store. Ask the customer to cancel and reorder from a single store.', true);
            }
        }
        $transitions = [
            'Pending' => ['Confirmed'],
            'Confirmed' => ['Preparing'],
            'Preparing' => ['Ready for Pickup'],
            'Ready for Pickup' => $order['fulfillment_type'] === 'Pickup' ? ['Picked Up'] : [],
            'Out for Delivery' => [],
        ];
        if (in_array($role, ['Admin', 'Staff'], true)) {
            $transitions['Pending'][] = 'Cancelled';
            $transitions['Confirmed'][] = 'Cancelled';
            if ($order['fulfillment_type'] === 'Pickup') {
                $transitions['Ready for Pickup'] = ['Picked Up'];
            }
        }
        if (!in_array($nextStatus, $transitions[$order['status']] ?? [], true)) {
            $pdo->rollBack();
            dashboard_redirect('That order status transition is not allowed.', true);
        }
        $preparationEstimateMinutes = max(
            MINIMUM_PREPARATION_ESTIMATE_MINUTES,
            min(MAXIMUM_PREPARATION_ESTIMATE_MINUTES, DEFAULT_PREPARATION_ESTIMATE_MINUTES)
        );
        $estimate = $nextStatus === 'Preparing'
            ? date('Y-m-d H:i:s', time() + ($preparationEstimateMinutes * 60))
            : null;
        $updateOrder = $pdo->prepare('UPDATE orders SET status=:status,estimated_ready_at=COALESCE(:estimate,estimated_ready_at) WHERE order_id=:id');
        $updateOrder->execute(['status' => $nextStatus, 'estimate' => $estimate, 'id' => $orderId]);
        if (in_array($nextStatus, ['Preparing', 'Ready for Pickup', 'Picked Up'], true)) {
            create_customer_order_status_notification($pdo, $orderId, $nextStatus);
        }
        $pdo->commit();
        dashboard_redirect('Order code ' . $order['order_code'] . ' updated to ' . $nextStatus . '.', false, 'dashboard.php?view=orders&orders_tab=active');
    }

    if ($action === 'clear-store-order-history' && in_array($role, ['Store', 'Staff'], true)) {
        if ($role === 'Store' && !$ownedStoreId) {
            dashboard_redirect('Your store profile is not linked to this account. Contact an administrator.', true, 'dashboard.php?view=orders&orders_tab=history');
        }
        $targetStoreId = $ownedStoreId ?: 1;
        $clearHistory = $pdo->prepare(
            "INSERT IGNORE INTO store_order_history_hidden (restaurant_id,order_id)
             SELECT DISTINCT :hidden_restaurant_id,o.order_id
             FROM orders o
             JOIN order_item oi ON oi.order_id=o.order_id
             JOIN product p ON p.product_id=oi.product_id
             WHERE p.restaurant_id=:store_id
               AND o.status IN ('Delivered','Picked Up','Cancelled')"
        );
        $clearHistory->execute([
            'hidden_restaurant_id' => $targetStoreId,
            'store_id' => $targetStoreId,
        ]);
        $clearedCount = $clearHistory->rowCount();
        $message = $clearedCount
            ? sprintf('%d completed %s hidden from this store history. Order records were preserved.', $clearedCount, $clearedCount === 1 ? 'order' : 'orders')
            : 'This store history is already clear.';
        dashboard_redirect($message, false, 'dashboard.php?view=orders&orders_tab=history');
    }

    if ($action === 'update-payment' && in_array($role, ['Admin', 'Store', 'Staff'], true)) {
        $paymentId = filter_var($_POST['payment_id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string)($_POST['payment_status'] ?? '');
        if (!$paymentId || !in_array($status, ['Paid', 'Failed', 'Refunded'], true)) {
            dashboard_redirect('Choose a valid payment status.', true);
        }
        $update = $pdo->prepare("UPDATE payment SET payment_status=:status,payment_date=CASE WHEN :paid_status='Paid' THEN NOW() ELSE payment_date END WHERE payment_id=:id AND payment_status='Pending'");
        $update->execute(['status' => $status, 'paid_status' => $status, 'id' => $paymentId]);
        dashboard_redirect($update->rowCount() ? 'Payment status updated.' : 'Payment was not pending or could not be found.', !$update->rowCount());
    }

    if ($action === 'create-ingredient' && $role === 'Store') {
        $ingredientName = trim((string)($_POST['ingredient_name'] ?? ''));
        $unit = trim((string)($_POST['unit'] ?? ''));
        $openingQuantityInput = trim((string)($_POST['opening_quantity'] ?? '0'));
        $reorderLevelInput = trim((string)($_POST['reorder_level'] ?? '0'));
        $openingQuantity = filter_var($openingQuantityInput, FILTER_VALIDATE_FLOAT);
        $reorderLevel = filter_var($reorderLevelInput, FILTER_VALIDATE_FLOAT);
        if (!$ownedStoreId || $ingredientName === '' || mb_strlen($ingredientName) > 120 || $unit === '' || mb_strlen($unit) > 20
            || $openingQuantity === false || $openingQuantity < 0 || $openingQuantity > 999999999.999
            || $reorderLevel === false || $reorderLevel < 0 || $reorderLevel > 999999999.999) {
            dashboard_redirect('Enter a valid ingredient name, unit, opening stock, and low-stock threshold.', true, 'dashboard.php?view=menu');
        }

        try {
            $pdo->beginTransaction();
            $duplicate = $pdo->prepare('SELECT ingredient_id FROM store_ingredient WHERE restaurant_id=:restaurant AND ingredient_name=:name FOR UPDATE');
            $duplicate->execute(['restaurant' => $ownedStoreId, 'name' => $ingredientName]);
            if ($duplicate->fetchColumn()) {
                $pdo->rollBack();
                dashboard_redirect('That ingredient already exists in your inventory.', true, 'dashboard.php?view=menu');
            }
            $insertIngredient = $pdo->prepare('INSERT INTO store_ingredient (restaurant_id,ingredient_name,unit,stock_quantity,reorder_level) VALUES (:restaurant,:name,:unit,:quantity,:reorder_level)');
            $insertIngredient->execute([
                'restaurant' => $ownedStoreId,
                'name' => $ingredientName,
                'unit' => $unit,
                'quantity' => number_format($openingQuantity, 3, '.', ''),
                'reorder_level' => number_format($reorderLevel, 3, '.', ''),
            ]);
            $ingredientId = (int)$pdo->lastInsertId();
            if ($openingQuantity > 0) {
                $movement = $pdo->prepare('INSERT INTO store_ingredient_movement (ingredient_id,quantity_change,reason,created_by) VALUES (:ingredient,:change,:reason,:user_id)');
                $movement->execute([
                    'ingredient' => $ingredientId,
                    'change' => number_format($openingQuantity, 3, '.', ''),
                    'reason' => 'Opening stock',
                    'user_id' => $userId,
                ]);
            }
            $pdo->commit();
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($exception->getCode() === '23000') {
                dashboard_redirect('That ingredient already exists in your inventory.', true, 'dashboard.php?view=menu');
            }
            throw $exception;
        }
        dashboard_redirect('Ingredient added to inventory.', false, 'dashboard.php?view=menu');
    }

    if ($action === 'adjust-ingredient' && $role === 'Store') {
        $ingredientId = filter_var($_POST['ingredient_id'] ?? null, FILTER_VALIDATE_INT);
        $changeInput = trim((string)($_POST['quantity_change'] ?? ''));
        $reason = trim((string)($_POST['reason'] ?? ''));
        $quantityChange = filter_var($changeInput, FILTER_VALIDATE_FLOAT);
        if (!$ownedStoreId || !$ingredientId || $quantityChange === false || !is_finite((float)$quantityChange)
            || $quantityChange == 0 || abs($quantityChange) > 999999999.999 || mb_strlen($reason) > 160) {
            dashboard_redirect('Enter a non-zero valid stock adjustment and a reason of at most 160 characters.', true, 'dashboard.php?view=menu');
        }

        $pdo->beginTransaction();
        $ingredientQuery = $pdo->prepare('SELECT stock_quantity FROM store_ingredient WHERE ingredient_id=:ingredient AND restaurant_id=:restaurant FOR UPDATE');
        $ingredientQuery->execute(['ingredient' => $ingredientId, 'restaurant' => $ownedStoreId]);
        $ingredient = $ingredientQuery->fetch();
        if (!$ingredient) {
            $pdo->rollBack();
            dashboard_redirect('Ingredient not found in your store inventory.', true, 'dashboard.php?view=menu');
        }
        $updatedQuantity = round((float)$ingredient['stock_quantity'] + (float)$quantityChange, 3);
        if ($updatedQuantity < 0 || $updatedQuantity > 999999999.999) {
            $pdo->rollBack();
            dashboard_redirect('Stock must remain between zero and 999,999,999.999 units.', true, 'dashboard.php?view=menu');
        }
        $saveIngredient = $pdo->prepare('UPDATE store_ingredient SET stock_quantity=:quantity WHERE ingredient_id=:ingredient AND restaurant_id=:restaurant');
        $saveIngredient->execute([
            'quantity' => number_format($updatedQuantity, 3, '.', ''),
            'ingredient' => $ingredientId,
            'restaurant' => $ownedStoreId,
        ]);
        $saveMovement = $pdo->prepare('INSERT INTO store_ingredient_movement (ingredient_id,quantity_change,reason,created_by) VALUES (:ingredient,:change,:reason,:user_id)');
        $saveMovement->execute([
            'ingredient' => $ingredientId,
            'change' => number_format((float)$quantityChange, 3, '.', ''),
            'reason' => $reason !== '' ? $reason : null,
            'user_id' => $userId,
        ]);
        $pdo->commit();
        dashboard_redirect('Ingredient stock updated.', false, 'dashboard.php?view=menu');
    }

    if ($action === 'save-product' && in_array($role, ['Store', 'Staff'], true)) {
        if ($role === 'Store' && !$ownedStoreId) {
            dashboard_redirect('Your store profile is not linked to this account. Contact an administrator.', true, 'dashboard.php?view=menu');
        }
        $targetStoreId = $ownedStoreId ?: 1;
        $productIdInput = trim((string)($_POST['product_id'] ?? ''));
        $productId = $productIdInput === '' ? null : filter_var($productIdInput, FILTER_VALIDATE_INT);
        $name = trim((string)($_POST['name'] ?? ''));
        $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
        $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
        $stockInput = trim((string)($_POST['stock_quantity'] ?? ''));
        $stockQuantity = $stockInput === '' ? null : filter_var($stockInput, FILTER_VALIDATE_INT);
        $status = (string)($_POST['status'] ?? 'Available');
        if (($productIdInput !== '' && (!$productId || $productId < 1))
            || $name === '' || mb_strlen($name) > 150 || !$categoryId || $price === false || $price < 0
            || ($stockInput !== '' && ($stockQuantity === false || $stockQuantity < 0 || $stockQuantity > 4294967295))
            || !in_array($status, ['Available', 'Unavailable'], true)) {
            dashboard_redirect('Enter a valid product name, category, price, stock quantity, and availability.', true);
        }
        if ($productId !== null) {
            $currentProductQuery = $pdo->prepare('SELECT image FROM product WHERE product_id=:id AND restaurant_id=:restaurant LIMIT 1');
            $currentProductQuery->execute(['id' => $productId, 'restaurant' => $targetStoreId]);
            $currentProduct = $currentProductQuery->fetch();
            if (!$currentProduct) dashboard_redirect('Product not found in your menu.', true, 'dashboard.php?view=menu');

            try {
                $imageUpload = dashboard_save_product_image($_FILES['product_image'] ?? [], $targetStoreId);
            } catch (RuntimeException $exception) {
                dashboard_redirect($exception->getMessage(), true, 'dashboard.php?view=menu');
            }
            $imagePath = $imageUpload['path'] ?? $currentProduct['image'];
            try {
                $save = $pdo->prepare('UPDATE product SET name=:name,category_id=:category,price=:price,stock_quantity=:stock,status=:status,image=:image WHERE product_id=:id AND restaurant_id=:restaurant');
                $save->execute([
                    'name' => $name,
                    'category' => $categoryId,
                    'price' => $price,
                    'stock' => $stockQuantity,
                    'status' => $status,
                    'image' => $imagePath,
                    'id' => $productId,
                    'restaurant' => $targetStoreId,
                ]);
            } catch (Throwable $exception) {
                if ($imageUpload !== null) dashboard_remove_uploaded_image($imageUpload);
                throw $exception;
            }
            if ($imageUpload !== null) dashboard_remove_replaced_product_image($currentProduct['image'] !== null ? (string)$currentProduct['image'] : null);
            dashboard_redirect('Menu item saved.', false, 'dashboard.php?view=menu');
        }
        try {
            $imageUpload = dashboard_save_product_image($_FILES['product_image'] ?? [], $targetStoreId);
        } catch (RuntimeException $exception) {
            dashboard_redirect($exception->getMessage(), true, 'dashboard.php?view=menu');
        }
        try {
            $save = $pdo->prepare('INSERT INTO product (restaurant_id,category_id,name,price,stock_quantity,status,image) VALUES (:restaurant,:category,:name,:price,:stock,:status,:image)');
            $save->execute([
                'restaurant' => $targetStoreId,
                'category' => $categoryId,
                'name' => $name,
                'price' => $price,
                'stock' => $stockQuantity,
                'status' => $status,
                'image' => $imageUpload['path'] ?? null,
            ]);
        } catch (Throwable $exception) {
            if ($imageUpload !== null) dashboard_remove_uploaded_image($imageUpload);
            throw $exception;
        }
        dashboard_redirect('Menu item added.', false, 'dashboard.php?view=menu');
    }

    if ($action === 'assign-store' && $role === 'Admin') {
        $restaurantId = filter_var($_POST['restaurant_id'] ?? null, FILTER_VALIDATE_INT);
        $ownerId = filter_var($_POST['owner_user_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$restaurantId) dashboard_redirect('Choose a valid restaurant.', true);
        if ($ownerId) {
            $owner = $pdo->prepare("SELECT id FROM users WHERE id=:id AND role='Store' LIMIT 1");
            $owner->execute(['id' => $ownerId]);
            if (!$owner->fetchColumn()) dashboard_redirect('The selected account does not have the Store role.', true);
            $duplicate = $pdo->prepare('SELECT restaurant_id FROM restaurant WHERE owner_user_id=:owner AND restaurant_id<>:restaurant LIMIT 1');
            $duplicate->execute(['owner' => $ownerId, 'restaurant' => $restaurantId]);
            if ($duplicate->fetchColumn()) dashboard_redirect('That store account already owns a restaurant.', true);
        }
        $save = $pdo->prepare('UPDATE restaurant SET owner_user_id=:owner WHERE restaurant_id=:restaurant');
        $save->execute(['owner' => $ownerId ?: null, 'restaurant' => $restaurantId]);
        dashboard_redirect('Restaurant account assignment saved.');
    }

    if ($action === 'approve-store' && $role === 'Admin') {
        $restaurantId = filter_var($_POST['restaurant_id'] ?? null, FILTER_VALIDATE_INT);
        $requestedView = (string)($_POST['view'] ?? '');
        $redirectLocation = in_array($requestedView, ['restaurants', 'store-requests'], true)
            ? 'dashboard.php?view=' . $requestedView
            : 'dashboard.php?view=store-requests';
        if (!$restaurantId) dashboard_redirect('Choose a valid restaurant.', true, $redirectLocation);
        $approve = $pdo->prepare(
            'UPDATE restaurant SET admin_approved=1
             WHERE restaurant_id=:restaurant_id AND owner_user_id IS NOT NULL AND COALESCE(admin_approved,1)=0'
        );
        $approve->execute(['restaurant_id' => $restaurantId]);
        dashboard_redirect(
            $approve->rowCount() ? 'Store account approved. The owner can now log in.' : 'Store was already approved or has no linked owner.',
            !$approve->rowCount(),
            $redirectLocation
        );
    }

    if ($action === 'restaurant-status' && in_array($role, ['Admin', 'Store', 'Staff'], true)) {
        $requestedView = (string)($_POST['view'] ?? '');
        $redirectLocation = in_array($requestedView, ['overview', 'profile', 'restaurants'], true)
            ? 'dashboard.php?view=' . $requestedView
            : 'dashboard.php';
        $status = (string)($_POST['status'] ?? '');
        if ($role === 'Store') {
            if (!$ownedStoreId) {
                dashboard_redirect('Your store profile is not linked to this account. Contact an administrator.', true, $redirectLocation);
            }
            if (!in_array($status, ['Open', 'Closed'], true)) {
                dashboard_redirect('Store owners can only switch between Open and Closed.', true, $redirectLocation);
            }

            $currentStoreQuery = $pdo->prepare('SELECT status FROM restaurant WHERE restaurant_id=:id AND owner_user_id=:user_id LIMIT 1');
            $currentStoreQuery->execute(['id' => $ownedStoreId, 'user_id' => $userId]);
            $currentStatus = $currentStoreQuery->fetchColumn();
            if (!in_array($currentStatus, ['Open', 'Closed'], true)) {
                dashboard_redirect('Only an administrator can reactivate an inactive store.', true, $redirectLocation);
            }
            $expectedStatus = $currentStatus === 'Open' ? 'Closed' : 'Open';
            if ($status !== $expectedStatus) {
                dashboard_redirect('The store status has changed. Refresh and try again.', true, $redirectLocation);
            }

            $save = $pdo->prepare('UPDATE restaurant SET status=:status WHERE restaurant_id=:id AND owner_user_id=:user_id AND status=:current_status');
            $save->execute([
                'status' => $status,
                'id' => $ownedStoreId,
                'user_id' => $userId,
                'current_status' => $currentStatus,
            ]);
            if ($save->rowCount() !== 1) {
                dashboard_redirect('The store status has changed. Refresh and try again.', true, $redirectLocation);
            }
        } else {
            $restaurantId = filter_var($_POST['restaurant_id'] ?? null, FILTER_VALIDATE_INT) ?: ($ownedStoreId ?: 1);
            if (!$restaurantId || !in_array($status, ['Open', 'Closed', 'Inactive'], true)) {
                dashboard_redirect('Choose a valid restaurant status.', true, $redirectLocation);
            }
            $save = $pdo->prepare('UPDATE restaurant SET status=:status WHERE restaurant_id=:id');
            $save->execute(['status' => $status, 'id' => $restaurantId]);
        }
        dashboard_redirect('Restaurant availability updated to ' . $status . '. Customer storefront availability has been updated.', false, $redirectLocation);
    }

    if ($action === 'manage-complaint' && in_array($role, ['Admin', 'Store', 'Staff'], true)) {
        $complaintId = filter_var($_POST['complaint_id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string)($_POST['status'] ?? '');
        $response = trim((string)($_POST['admin_response'] ?? ''));
        $redirectLocation = (string)($_POST['view'] ?? '') === 'complaints'
            ? 'dashboard.php?view=complaints'
            : 'dashboard.php';
        if (!$complaintId || !in_array($status, ['Open', 'In Review', 'Resolved', 'Rejected'], true) || mb_strlen($response) > 5000) {
            dashboard_redirect('Enter a valid complaint status and response.', true, $redirectLocation);
        }
        $save = $pdo->prepare('UPDATE customer_complaints SET status=:status,admin_response=:response WHERE complaint_id=:id');
        $save->execute(['status' => $status, 'response' => $response ?: null, 'id' => $complaintId]);
        dashboard_redirect($save->rowCount() ? 'Complaint updated.' : 'No complaint changes were saved.', false, $redirectLocation);
    }

    if ($action === 'accept-delivery' && $role === 'Delivery Rider') {
        $deliveryId = filter_var($_POST['delivery_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$deliveryId) dashboard_redirect('Invalid delivery.', true);
        $pdo->beginTransaction();
        $riderQuery = $pdo->prepare("SELECT rider_id,status FROM rider WHERE user_id=:user_id FOR UPDATE");
        $riderQuery->execute(['user_id' => $userId]);
        $rider = $riderQuery->fetch();
        $deliveryQuery = $pdo->prepare(
            'SELECT d.delivery_id,d.order_id,d.rider_id,d.delivery_status,d.customer_latitude,d.customer_longitude,
                    o.status AS order_status,o.fulfillment_type,o.rider_id AS order_rider_id,
                    (SELECT estimate_restaurant.restaurant_latitude
                     FROM order_item estimate_item
                     JOIN product estimate_product ON estimate_product.product_id=estimate_item.product_id
                     JOIN restaurant estimate_restaurant ON estimate_restaurant.restaurant_id=estimate_product.restaurant_id
                     WHERE estimate_item.order_id=o.order_id
                     ORDER BY estimate_item.order_item_id LIMIT 1) AS restaurant_latitude,
                    (SELECT estimate_restaurant.restaurant_longitude
                     FROM order_item estimate_item
                     JOIN product estimate_product ON estimate_product.product_id=estimate_item.product_id
                     JOIN restaurant estimate_restaurant ON estimate_restaurant.restaurant_id=estimate_product.restaurant_id
                     WHERE estimate_item.order_id=o.order_id
                     ORDER BY estimate_item.order_item_id LIMIT 1) AS restaurant_longitude
             FROM delivery d JOIN orders o ON o.order_id=d.order_id
             WHERE d.delivery_id=:id FOR UPDATE'
        );
        $deliveryQuery->execute(['id' => $deliveryId]);
        $delivery = $deliveryQuery->fetch();
        $active = $rider
            ? $pdo->prepare(
                "SELECT 1
                 FROM orders o
                 LEFT JOIN delivery d ON d.order_id=o.order_id AND d.rider_id=:delivery_rider
                 WHERE (o.rider_id=:order_rider OR d.delivery_id IS NOT NULL)
                   AND o.status IN ('Ready for Pickup','Out for Delivery')
                 LIMIT 1"
            )
            : null;
        if ($active) {
            $active->execute([
                'delivery_rider' => $rider['rider_id'],
                'order_rider' => $rider['rider_id'],
            ]);
        }
        if (!$rider) {
            $pdo->rollBack();
            dashboard_redirect('Your rider profile could not be found. Contact an administrator.', true, 'dashboard.php?view=deliveries');
        }
        if ($rider['status'] !== 'Available' || ($active && $active->fetchColumn())) {
            $pdo->rollBack();
            dashboard_redirect('Finish your current delivery before accepting another request.', true, 'dashboard.php?view=deliveries');
        }
        if (!$delivery || $delivery['rider_id'] !== null || $delivery['order_rider_id'] !== null
            || $delivery['delivery_status'] !== 'Pending' || $delivery['order_status'] !== 'Ready for Pickup'
            || $delivery['fulfillment_type'] !== 'Delivery') {
            $pdo->rollBack();
            dashboard_redirect('This request was already claimed or is no longer ready. The request list has been refreshed.', true, 'dashboard.php?view=deliveries');
        }
        $restaurantLatitude = filter_var($delivery['restaurant_latitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $restaurantLongitude = filter_var($delivery['restaurant_longitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $customerLatitude = filter_var($delivery['customer_latitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $customerLongitude = filter_var($delivery['customer_longitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $coordinatesValid = $restaurantLatitude !== false && $restaurantLongitude !== false
            && $customerLatitude !== false && $customerLongitude !== false
            && is_finite((float)$restaurantLatitude) && is_finite((float)$restaurantLongitude)
            && is_finite((float)$customerLatitude) && is_finite((float)$customerLongitude)
            && $restaurantLatitude >= -90 && $restaurantLatitude <= 90
            && $customerLatitude >= -90 && $customerLatitude <= 90
            && $restaurantLongitude >= -180 && $restaurantLongitude <= 180
            && $customerLongitude >= -180 && $customerLongitude <= 180;
        $estimatedMinutes = null;
        if ($coordinatesValid) {
            $straightLineDistanceKm = straight_line_distance_km(
                (float)$restaurantLatitude,
                (float)$restaurantLongitude,
                (float)$customerLatitude,
                (float)$customerLongitude
            );
            $estimatedMinutes = estimated_delivery_minutes($straightLineDistanceKm);
        }
        $assignDelivery = $pdo->prepare("UPDATE delivery SET rider_id=:rider,delivery_status='Assigned',estimated_time=TIMESTAMPADD(MINUTE,:eta_minutes,NOW()) WHERE delivery_id=:id AND rider_id IS NULL AND delivery_status='Pending'");
        $assignDelivery->bindValue(':rider', (int)$rider['rider_id'], PDO::PARAM_INT);
        $assignDelivery->bindValue(
            ':eta_minutes',
            $estimatedMinutes,
            $estimatedMinutes === null ? PDO::PARAM_NULL : PDO::PARAM_INT
        );
        $assignDelivery->bindValue(':id', (int)$deliveryId, PDO::PARAM_INT);
        $assignDelivery->execute();
        if ($assignDelivery->rowCount() !== 1) {
            $pdo->rollBack();
            dashboard_redirect('This request was already claimed. The request list has been refreshed.', true, 'dashboard.php?view=deliveries');
        }
        $assignOrder = $pdo->prepare('UPDATE orders SET rider_id=:rider WHERE order_id=:id AND rider_id IS NULL');
        $assignOrder->execute(['rider' => $rider['rider_id'], 'id' => $delivery['order_id']]);
        if ($assignOrder->rowCount() !== 1) {
            $pdo->rollBack();
            dashboard_redirect('This request was already assigned. The request list has been refreshed.', true, 'dashboard.php?view=deliveries');
        }
        $pdo->prepare("UPDATE rider SET status='On Delivery' WHERE rider_id=:id")->execute(['id' => $rider['rider_id']]);
        $pdo->commit();
        dashboard_redirect('Delivery accepted. Update its status when you pick it up.', false, 'dashboard.php?view=deliveries');
    }

    if ($action === 'delivery-status' && $role === 'Delivery Rider') {
        $deliveryId = filter_var($_POST['delivery_id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string)($_POST['status'] ?? '');
        if (!$deliveryId) dashboard_redirect('Invalid delivery.', true, 'dashboard.php?view=deliveries');
        if (!in_array($status, ['In Transit', 'Delivered'], true)) {
            dashboard_redirect('Invalid delivery status.', true, 'dashboard.php?view=deliveries');
        }

        $distanceKm = null;
        $riderEarning = null;
        $distanceMethod = null;
        if ($status === 'Delivered') {
            $distanceMethod = (string)($_POST['distance_method'] ?? '');
            if ($distanceMethod === 'manual') {
                $manualDistance = filter_var($_POST['manual_distance_km'] ?? null, FILTER_VALIDATE_FLOAT);
                if ($manualDistance === false || !is_finite((float)$manualDistance) || $manualDistance < 0 || $manualDistance > 1000) {
                    dashboard_redirect('Enter a valid delivery distance from 0 to 1,000 km, or allow location access for a local GPS estimate.', true, 'dashboard.php?view=deliveries');
                }
                $distanceKm = round((float)$manualDistance, 2);
            } elseif ($distanceMethod === 'gps') {
                $pickupLatitude = filter_var($_POST['pickup_latitude'] ?? null, FILTER_VALIDATE_FLOAT);
                $pickupLongitude = filter_var($_POST['pickup_longitude'] ?? null, FILTER_VALIDATE_FLOAT);
                $dropoffLatitude = filter_var($_POST['dropoff_latitude'] ?? null, FILTER_VALIDATE_FLOAT);
                $dropoffLongitude = filter_var($_POST['dropoff_longitude'] ?? null, FILTER_VALIDATE_FLOAT);
                $coordinatesValid = $pickupLatitude !== false && $pickupLongitude !== false
                    && $dropoffLatitude !== false && $dropoffLongitude !== false
                    && is_finite((float)$pickupLatitude) && is_finite((float)$pickupLongitude)
                    && is_finite((float)$dropoffLatitude) && is_finite((float)$dropoffLongitude)
                    && $pickupLatitude >= -90 && $pickupLatitude <= 90 && $dropoffLatitude >= -90 && $dropoffLatitude <= 90
                    && $pickupLongitude >= -180 && $pickupLongitude <= 180 && $dropoffLongitude >= -180 && $dropoffLongitude <= 180;
                $coordinatesValid = $coordinatesValid
                    && eat2go_point_in_lianga((float)$pickupLatitude, (float)$pickupLongitude)
                    && eat2go_point_in_lianga((float)$dropoffLatitude, (float)$dropoffLongitude);
                if (!$coordinatesValid) {
                    dashboard_redirect('Pickup and delivery GPS points must be inside Lianga, Surigao del Sur. Enter the trip distance manually if a point is unavailable.', true, 'dashboard.php?view=deliveries');
                }
                $distanceKm = straight_line_distance_km((float)$pickupLatitude, (float)$pickupLongitude, (float)$dropoffLatitude, (float)$dropoffLongitude);
                if ($distanceKm > 1000) {
                    dashboard_redirect('The GPS distance is outside the supported 1,000 km limit. Enter a valid trip distance manually.', true, 'dashboard.php?view=deliveries');
                }
            } else {
                dashboard_redirect('Choose GPS or manual distance before completing the delivery.', true, 'dashboard.php?view=deliveries');
            }
            $riderEarning = round(RIDER_DELIVERY_BASE_FEE + ($distanceKm * RIDER_DELIVERY_RATE_PER_KM), 2);
        }

        $proofTmp = null;
        $proofExtension = null;
        if ($status === 'Delivered') {
            $proofUpload = $_FILES['proof_image'] ?? null;
            if (!is_array($proofUpload) || ($proofUpload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                dashboard_redirect('Take or choose a photo proof before marking this delivery complete.', true, 'dashboard.php?view=deliveries');
            }
            if (($proofUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                dashboard_redirect('The proof photo could not be uploaded. Try again with an image under 5 MB.', true, 'dashboard.php?view=deliveries');
            }
            if (($proofUpload['size'] ?? 0) < 1 || $proofUpload['size'] > 5 * 1024 * 1024) {
                dashboard_redirect('Choose a proof photo that is 5 MB or smaller.', true, 'dashboard.php?view=deliveries');
            }

            $proofTmp = (string)$proofUpload['tmp_name'];
            if (!is_uploaded_file($proofTmp)) {
                dashboard_redirect('The proof photo upload is invalid. Please try again.', true, 'dashboard.php?view=deliveries');
            }
            $proofMime = (new finfo(FILEINFO_MIME_TYPE))->file($proofTmp);
            $allowedProofTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $proofDimensions = @getimagesize($proofTmp);
            if (!isset($allowedProofTypes[$proofMime]) || $proofDimensions === false
                || $proofDimensions[0] > 6000 || $proofDimensions[1] > 6000) {
                dashboard_redirect('Use a valid JPG, PNG, or WebP proof photo no larger than 6000 × 6000 pixels.', true, 'dashboard.php?view=deliveries');
            }
            $proofExtension = $allowedProofTypes[$proofMime];
        }

        $proofFilename = $proofExtension
            ? 'delivery_' . $deliveryId . '_' . bin2hex(random_bytes(16)) . '.' . $proofExtension
            : null;
        $proofDestination = null;
        $pdo->beginTransaction();
        $riderQuery = $pdo->prepare('SELECT rider_id FROM rider WHERE user_id=:user_id FOR UPDATE');
        $riderQuery->execute(['user_id' => $userId]);
        $riderId = (int)$riderQuery->fetchColumn();
        if (!$riderId) {
            $pdo->rollBack();
            dashboard_redirect('Your rider profile could not be found.', true, 'dashboard.php?view=deliveries');
        }
        $deliveryQuery = $pdo->prepare('SELECT d.delivery_id,d.order_id,d.delivery_status,o.status AS order_status FROM delivery d JOIN orders o ON o.order_id=d.order_id WHERE d.delivery_id=:id AND d.rider_id=:rider FOR UPDATE');
        $deliveryQuery->execute(['id' => $deliveryId, 'rider' => $riderId]);
        $delivery = $deliveryQuery->fetch();
        $validTransition = $delivery && (
            ($delivery['delivery_status'] === 'Assigned' && $status === 'In Transit' && $delivery['order_status'] === 'Ready for Pickup')
            || ($delivery['delivery_status'] === 'In Transit' && $status === 'Delivered' && $delivery['order_status'] === 'Out for Delivery')
        );
        if (!$validTransition) {
            $pdo->rollBack();
            dashboard_redirect('This delivery has changed. Refresh your delivery list and try again.', true, 'dashboard.php?view=deliveries');
        }
        $nextOrderStatus = $status === 'In Transit' ? 'Out for Delivery' : 'Delivered';

        if ($status === 'Delivered') {
            $proofDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'delivery_proofs';
            if (!is_dir($proofDirectory) && !mkdir($proofDirectory, 0755, true) && !is_dir($proofDirectory)) {
                $pdo->rollBack();
                dashboard_redirect('Could not prepare secure photo-proof storage. Please try again later.', true, 'dashboard.php?view=deliveries');
            }
            $proofDestination = $proofDirectory . DIRECTORY_SEPARATOR . $proofFilename;
            if (!move_uploaded_file($proofTmp, $proofDestination)) {
                $pdo->rollBack();
                dashboard_redirect('Could not save the proof photo. Please try again.', true, 'dashboard.php?view=deliveries');
            }
        }

        try {
            $saveDelivery = $pdo->prepare('UPDATE delivery SET delivery_status=:status,actual_time=CASE WHEN :delivered_status=\'Delivered\' THEN NOW() ELSE actual_time END,rider_latitude=CASE WHEN :clear_location_latitude=\'Delivered\' THEN NULL ELSE rider_latitude END,rider_longitude=CASE WHEN :clear_location_longitude=\'Delivered\' THEN NULL ELSE rider_longitude END,rider_location_accuracy=CASE WHEN :clear_location_accuracy=\'Delivered\' THEN NULL ELSE rider_location_accuracy END,rider_location_updated_at=CASE WHEN :clear_location_updated_at=\'Delivered\' THEN NULL ELSE rider_location_updated_at END,proof_image=COALESCE(:proof_image,proof_image),distance_km=COALESCE(:distance_km,distance_km),rider_earning=COALESCE(:rider_earning,rider_earning),distance_method=COALESCE(:distance_method,distance_method) WHERE delivery_id=:id AND rider_id=:rider AND delivery_status=:current_status');
            $saveDelivery->execute([
                'status' => $status,
                'delivered_status' => $status,
                'clear_location_latitude' => $status,
                'clear_location_longitude' => $status,
                'clear_location_accuracy' => $status,
                'clear_location_updated_at' => $status,
                'proof_image' => $proofFilename,
                'distance_km' => $distanceKm,
                'rider_earning' => $riderEarning,
                'distance_method' => $distanceMethod,
                'id' => $deliveryId,
                'rider' => $riderId,
                'current_status' => $delivery['delivery_status'],
            ]);
            if ($saveDelivery->rowCount() !== 1) {
                $pdo->rollBack();
                if ($proofDestination !== null && is_file($proofDestination) && !unlink($proofDestination)) {
                    error_log('Could not remove an uncommitted delivery proof image: ' . $proofDestination);
                }
                dashboard_redirect('This delivery has already been updated. Refresh your delivery list.', true, 'dashboard.php?view=deliveries');
            }
            $saveOrder = $pdo->prepare('UPDATE orders SET status=:status WHERE order_id=:id AND status=:current_status');
            $saveOrder->execute([
                'status' => $nextOrderStatus,
                'id' => $delivery['order_id'],
                'current_status' => $delivery['order_status'],
            ]);
            if ($saveOrder->rowCount() !== 1) {
                $pdo->rollBack();
                if ($proofDestination !== null && is_file($proofDestination) && !unlink($proofDestination)) {
                    error_log('Could not remove an uncommitted delivery proof image: ' . $proofDestination);
                }
                dashboard_redirect('This order has already changed. Refresh your delivery list.', true, 'dashboard.php?view=deliveries');
            }
            create_customer_order_status_notification($pdo, (int)$delivery['order_id'], $nextOrderStatus);
            if ($status === 'Delivered') {
                $pdo->prepare("UPDATE rider SET status='Available' WHERE rider_id=:id")->execute(['id' => $riderId]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($proofDestination !== null && is_file($proofDestination) && !unlink($proofDestination)) {
                error_log('Could not remove an uncommitted delivery proof image: ' . $proofDestination);
            }
            throw $exception;
        }
        dashboard_redirect(
            $status === 'Delivered'
                ? sprintf('Delivery completed. Photo proof saved; %.2f km recorded and ₱%.2f rider income calculated.', $distanceKm, $riderEarning)
                : 'Delivery status updated. Pickup location is being held only in this browser to calculate a private GPS estimate.',
            false,
            $status === 'Delivered' ? 'dashboard.php?view=history' : 'dashboard.php?view=deliveries'
        );
    }

    dashboard_redirect('That action is not available for your role.', true);
}

$storeIdQuery = $pdo->prepare('SELECT restaurant_id FROM restaurant WHERE owner_user_id=:user_id LIMIT 1');
$storeIdQuery->execute(['user_id' => (int)$user['id']]);
$ownedStoreId = (int)($storeIdQuery->fetchColumn() ?: 0);
$riderQuery = $pdo->prepare('SELECT rider_id,status,name,phone,vehicle_number FROM rider WHERE user_id=:user_id LIMIT 1');
$riderQuery->execute(['user_id' => (int)$user['id']]);
$riderProfile = $riderQuery->fetch() ?: null;
$requestedView = strtolower(trim((string)($_GET['view'] ?? $_GET['page'] ?? 'overview')));
if ($role === 'Delivery Rider' && $riderProfile) {
    $activeOrderQuery = $pdo->prepare(
        "SELECT o.order_id,o.order_code,o.order_date,o.delivery_address,o.total_amount,o.status AS order_status,
                d.delivery_id,d.delivery_status,d.estimated_time,d.actual_time,d.proof_image,d.distance_km,
                d.rider_earning,d.distance_method,d.customer_latitude,d.customer_longitude,
                CASE WHEN d.delivery_status IN ('Assigned','In Transit')
                           AND d.rider_location_updated_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                     THEN d.rider_latitude ELSE NULL END AS rider_latitude,
                CASE WHEN d.delivery_status IN ('Assigned','In Transit')
                           AND d.rider_location_updated_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                     THEN d.rider_longitude ELSE NULL END AS rider_longitude,
                CASE WHEN d.delivery_status IN ('Assigned','In Transit')
                           AND d.rider_location_updated_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                     THEN d.rider_location_accuracy ELSE NULL END AS rider_location_accuracy,
                CASE WHEN d.delivery_status IN ('Assigned','In Transit')
                           AND d.rider_location_updated_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                     THEN DATE_FORMAT(d.rider_location_updated_at,'%Y-%m-%d %H:%i:%s') ELSE NULL END AS rider_location_updated_at,
                c.name AS customer_name,c.phone AS customer_phone,
                (SELECT r.restaurant_name
                 FROM order_item oi
                 JOIN product p ON p.product_id=oi.product_id
                 JOIN restaurant r ON r.restaurant_id=p.restaurant_id
                 WHERE oi.order_id=o.order_id
                 ORDER BY oi.order_item_id LIMIT 1) AS restaurant_name,
                (SELECT r.restaurant_latitude
                 FROM order_item oi
                 JOIN product p ON p.product_id=oi.product_id
                 JOIN restaurant r ON r.restaurant_id=p.restaurant_id
                 WHERE oi.order_id=o.order_id
                 ORDER BY oi.order_item_id LIMIT 1) AS restaurant_latitude,
                (SELECT r.restaurant_longitude
                 FROM order_item oi
                 JOIN product p ON p.product_id=oi.product_id
                 JOIN restaurant r ON r.restaurant_id=p.restaurant_id
                 WHERE oi.order_id=o.order_id
                 ORDER BY oi.order_item_id LIMIT 1) AS restaurant_longitude
         FROM orders o
         LEFT JOIN delivery d ON d.order_id=o.order_id AND d.rider_id=:delivery_rider
         JOIN customer c ON c.customer_id=o.customer_id
         WHERE (o.rider_id=:order_rider OR d.delivery_id IS NOT NULL)
           AND o.status IN ('Ready for Pickup','Out for Delivery')
         ORDER BY o.order_date DESC LIMIT 1"
    );
    $activeOrderQuery->execute([
        'delivery_rider' => $riderProfile['rider_id'],
        'order_rider' => $riderProfile['rider_id'],
    ]);
    $riderActiveOrder = $activeOrderQuery->fetch() ?: null;
    $riderCanAccept = $riderProfile['status'] === 'Available' && !$riderActiveOrder;
}
$categories = $pdo->query('SELECT category_id,category_name FROM category ORDER BY category_name')->fetchAll();
$menuProducts = [];
$orders = [];
$availableDeliveries = [];
$riderDeliveries = [];
$riderIncomeHistory = [];
$riderIncome = null;
$storeIncome = null;
$ingredients = [];
$ingredientMovements = [];
$restaurants = [];
$storeRequests = [];
$storeAccounts = [];
$accounts = [];
$complaints = [];
$customers = [];
$selectedCustomer = null;
$selectedCustomerComplaints = [];
$dashboardCounts = [];
if (in_array($role, ['Store', 'Staff'], true)) {
    $targetStoreId = $ownedStoreId ?: 1;
    $storeInfo = $pdo->prepare('SELECT restaurant_id,restaurant_name,status,address,restaurant_latitude,restaurant_longitude,contact_number,logo,cover_image FROM restaurant WHERE restaurant_id=:id LIMIT 1');
    $storeInfo->execute(['id' => $targetStoreId]);
    $myStore = $storeInfo->fetch() ?: null;

    $query = $pdo->prepare('SELECT product_id,name,category_id,price,stock_quantity,status,image FROM product WHERE restaurant_id=:id ORDER BY name');
    $query->execute(['id' => $targetStoreId]);
    $menuProducts = $query->fetchAll();

    $ordersQuery = $pdo->prepare(
        'SELECT o.order_id,o.order_code,o.order_date,o.total_amount,o.status,o.fulfillment_type,o.delivery_address,o.estimated_ready_at,
                c.name AS customer_name,
                GROUP_CONCAT(CONCAT(p.name,\' × \',oi.quantity) ORDER BY p.name SEPARATOR \', \') AS items,
                pay.payment_id,pay.payment_method,pay.payment_status,
                MAX(latest_delivery.actual_time) AS delivery_actual_time,
                MAX(CASE WHEN latest_delivery.delivery_status=\'Delivered\' AND latest_delivery.proof_image IS NOT NULL THEN 1 ELSE 0 END) AS has_delivery_proof,
                MAX(hidden_order.order_id IS NOT NULL) AS history_hidden
         FROM orders o JOIN customer c ON c.customer_id=o.customer_id
         JOIN order_item oi ON oi.order_id=o.order_id JOIN product p ON p.product_id=oi.product_id
         LEFT JOIN payment pay ON pay.order_id=o.order_id
         LEFT JOIN delivery latest_delivery ON latest_delivery.delivery_id=(
                SELECT MAX(proof_delivery.delivery_id)
                FROM delivery proof_delivery
                WHERE proof_delivery.order_id=o.order_id
         )
         LEFT JOIN store_order_history_hidden hidden_order
                ON hidden_order.restaurant_id=:hidden_store_id AND hidden_order.order_id=o.order_id
         WHERE p.restaurant_id=:store_id
         GROUP BY o.order_id,o.order_code,pay.payment_id ORDER BY o.order_date DESC LIMIT 50'
    );
    $ordersQuery->execute(['hidden_store_id' => $targetStoreId, 'store_id' => $targetStoreId]);
    $orders = $ordersQuery->fetchAll();

    $complaints = $pdo->query(
        'SELECT cc.complaint_id,cc.subject,cc.message,cc.status,cc.admin_response,cc.created_at,
                c.name AS customer_name,cc.order_id,o.order_code
         FROM customer_complaints cc JOIN customer c ON c.customer_id=cc.customer_id
         LEFT JOIN orders o ON o.order_id=cc.order_id
         ORDER BY FIELD(cc.status,\'Open\',\'In Review\',\'Resolved\',\'Rejected\'),cc.created_at DESC LIMIT 50'
    )->fetchAll();

    $storeMetrics = [
        'pending_orders' => 0,
        'prep_orders' => 0,
        'pending_payments' => 0,
        'total_menu_items' => count($menuProducts),
    ];
    foreach ($orders as $o) {
        if ($o['status'] === 'Pending') $storeMetrics['pending_orders']++;
        if (in_array($o['status'], ['Confirmed', 'Preparing'], true)) $storeMetrics['prep_orders']++;
        if (!empty($o['payment_status']) && $o['payment_status'] === 'Pending') $storeMetrics['pending_payments']++;
    }
    if ($role === 'Store' && $ownedStoreId) {
        $incomeQuery = $pdo->prepare(
            "SELECT COALESCE(SUM(oi.subtotal),0) AS lifetime_sales,
                    COALESCE(SUM(CASE
                WHEN COALESCE(completed_delivery.actual_time,pay.payment_date,o.order_date) >= DATE_FORMAT(CURDATE(),'%Y-%m-01')
                 AND COALESCE(completed_delivery.actual_time,pay.payment_date,o.order_date) < DATE_ADD(LAST_DAY(CURDATE()), INTERVAL 1 DAY)
                        THEN oi.subtotal ELSE 0 END),0) AS month_sales,
                    COUNT(DISTINCT o.order_id) AS lifetime_order_count,
                    COUNT(DISTINCT CASE
                WHEN COALESCE(completed_delivery.actual_time,pay.payment_date,o.order_date) >= DATE_FORMAT(CURDATE(),'%Y-%m-01')
                 AND COALESCE(completed_delivery.actual_time,pay.payment_date,o.order_date) < DATE_ADD(LAST_DAY(CURDATE()), INTERVAL 1 DAY)
                        THEN o.order_id END) AS month_order_count
             FROM orders o
             JOIN order_item oi ON oi.order_id=o.order_id
             JOIN product p ON p.product_id=oi.product_id
             JOIN payment pay ON pay.payment_id=(
                 SELECT MAX(latest_payment.payment_id) FROM payment latest_payment WHERE latest_payment.order_id=o.order_id
             )
             LEFT JOIN delivery completed_delivery ON completed_delivery.delivery_id=(
                 SELECT MAX(completed_delivery_id.delivery_id)
                 FROM delivery completed_delivery_id
                 WHERE completed_delivery_id.order_id=o.order_id AND completed_delivery_id.delivery_status='Delivered'
             )
             WHERE p.restaurant_id=:restaurant
               AND o.status IN ('Delivered','Picked Up')
               AND pay.payment_status='Paid'"
        );
        $incomeQuery->execute(['restaurant' => $ownedStoreId]);
        $storeIncome = $incomeQuery->fetch();

        $ingredientQuery = $pdo->prepare(
            'SELECT ingredient_id,ingredient_name,unit,stock_quantity,reorder_level,updated_at
             FROM store_ingredient WHERE restaurant_id=:restaurant
             ORDER BY (stock_quantity <= reorder_level) DESC,ingredient_name'
        );
        $ingredientQuery->execute(['restaurant' => $ownedStoreId]);
        $ingredients = $ingredientQuery->fetchAll();

        $movementQuery = $pdo->prepare(
            'SELECT m.quantity_change,m.reason,m.created_at,i.ingredient_name,i.unit
             FROM store_ingredient_movement m
             JOIN store_ingredient i ON i.ingredient_id=m.ingredient_id
             WHERE i.restaurant_id=:restaurant
             ORDER BY m.created_at DESC,m.movement_id DESC LIMIT 15'
        );
        $movementQuery->execute(['restaurant' => $ownedStoreId]);
        $ingredientMovements = $movementQuery->fetchAll();
    }
}
if ($role === 'Delivery Rider' && $riderProfile) {
    $query = $pdo->prepare(
        'SELECT d.delivery_id,o.order_id,o.order_code,o.order_date,o.delivery_address,o.total_amount,o.status AS order_status,
                d.delivery_status,d.estimated_time,d.actual_time,d.proof_image,d.distance_km,d.rider_earning,d.distance_method,
                c.name AS customer_name,
                r.restaurant_name
         FROM delivery d JOIN orders o ON o.order_id=d.order_id JOIN customer c ON c.customer_id=o.customer_id
         JOIN order_item oi ON oi.order_id=o.order_id JOIN product p ON p.product_id=oi.product_id
         JOIN restaurant r ON r.restaurant_id=p.restaurant_id
         WHERE d.rider_id=:rider AND d.delivery_status=\'Delivered\'
         GROUP BY d.delivery_id
         ORDER BY o.order_date DESC
         LIMIT 30'
    );
    $query->execute(['rider' => $riderProfile['rider_id']]);
    $riderDeliveries = $query->fetchAll();

    $riderIncomeQuery = $pdo->prepare(
        "SELECT COALESCE(SUM(rider_earning),0) AS lifetime_income,
                COALESCE(SUM(CASE
                    WHEN actual_time >= DATE_FORMAT(CURDATE(),'%Y-%m-01')
                     AND actual_time < DATE_ADD(LAST_DAY(CURDATE()), INTERVAL 1 DAY)
                    THEN rider_earning ELSE 0 END),0) AS month_income,
                COUNT(rider_earning) AS recorded_deliveries,
                COALESCE(SUM(distance_km),0) AS recorded_distance
         FROM delivery
         WHERE rider_id=:rider AND delivery_status='Delivered' AND rider_earning IS NOT NULL"
    );
    $riderIncomeQuery->execute(['rider' => $riderProfile['rider_id']]);
    $riderIncome = $riderIncomeQuery->fetch();

    $riderIncomeHistoryQuery = $pdo->prepare(
        "SELECT d.order_id,o.order_code,d.actual_time,d.distance_km,d.rider_earning,d.distance_method
         FROM delivery d JOIN orders o ON o.order_id=d.order_id
         WHERE d.rider_id=:rider AND d.delivery_status='Delivered'
         ORDER BY d.actual_time DESC,d.delivery_id DESC LIMIT 20"
    );
    $riderIncomeHistoryQuery->execute(['rider' => $riderProfile['rider_id']]);
    $riderIncomeHistory = $riderIncomeHistoryQuery->fetchAll();

    $availableDeliveries = $pdo->query(
        "SELECT d.delivery_id,o.order_id,o.order_code,o.order_date,o.delivery_address,o.total_amount,c.name AS customer_name,r.restaurant_name
         FROM delivery d JOIN orders o ON o.order_id=d.order_id
         JOIN customer c ON c.customer_id=o.customer_id
         JOIN order_item oi ON oi.order_id=o.order_id JOIN product p ON p.product_id=oi.product_id
         JOIN restaurant r ON r.restaurant_id=p.restaurant_id
         WHERE d.delivery_status='Pending' AND d.rider_id IS NULL AND o.rider_id IS NULL
           AND o.status='Ready for Pickup' AND o.fulfillment_type='Delivery'
         GROUP BY d.delivery_id ORDER BY o.order_date DESC"
    )->fetchAll();
}
if ($role === 'Admin') {
    $restaurants = $pdo->query(
        'SELECT r.restaurant_id,r.restaurant_name,r.status,COALESCE(r.admin_approved,1) AS admin_approved,
                r.owner_user_id,u.full_name AS owner_name
         FROM restaurant r LEFT JOIN users u ON u.id=r.owner_user_id ORDER BY r.restaurant_name'
    )->fetchAll();
    $storeRequests = $pdo->query(
        'SELECT r.restaurant_id,r.restaurant_name,r.address,r.contact_number,r.created_at,
                u.full_name AS owner_name,u.email AS owner_email
         FROM restaurant r
         JOIN users u ON u.id=r.owner_user_id
         WHERE COALESCE(r.admin_approved,1)=0
         ORDER BY r.created_at ASC,r.restaurant_id ASC'
    )->fetchAll();
    $storeAccounts = $pdo->query("SELECT id,full_name,email FROM users WHERE role='Store' ORDER BY full_name")->fetchAll();
    $accounts = $pdo->query(
        'SELECT u.id,u.full_name,u.email,u.role,u.provider,u.created_at,c.customer_id
         FROM users u
         LEFT JOIN customer c ON c.user_id=u.id
         ORDER BY u.created_at DESC LIMIT 50'
    )->fetchAll();
    $dashboardCounts = [
        'users' => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        'stores' => (int)$pdo->query('SELECT COUNT(*) FROM restaurant')->fetchColumn(),
        'orders' => (int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
        'pending_payments' => (int)$pdo->query("SELECT COUNT(*) FROM payment WHERE payment_status='Pending'")->fetchColumn(),
        'pending_store_requests' => count($storeRequests),
        'online_customers' => (int)$pdo->query(
            "SELECT COUNT(*)
             FROM customer_presence cp
             JOIN users u ON u.id=cp.user_id AND u.role='Customer'
             WHERE cp.last_seen_at >= DATE_SUB(NOW(), INTERVAL " . CUSTOMER_ONLINE_WINDOW_SECONDS . " SECOND)"
        )->fetchColumn(),
    ];
}
if (in_array($role, ['Admin', 'Staff'], true)) {
    $complaints = $pdo->query(
        'SELECT cc.complaint_id,cc.customer_id,cc.subject,cc.message,cc.status,cc.admin_response,cc.created_at,
                c.name AS customer_name,cc.order_id,o.order_code
         FROM customer_complaints cc JOIN customer c ON c.customer_id=cc.customer_id
         LEFT JOIN orders o ON o.order_id=cc.order_id
         ORDER BY FIELD(cc.status,\'Open\',\'In Review\',\'Resolved\',\'Rejected\'),cc.created_at DESC LIMIT 50'
    )->fetchAll();
}

if ($role === 'Admin' && $requestedView === 'customers') {
    $customerIdInput = trim((string)($_GET['customer_id'] ?? ''));
    if ($customerIdInput !== '') {
        $selectedCustomerId = filter_var($customerIdInput, FILTER_VALIDATE_INT);
        if ($selectedCustomerId === false || $selectedCustomerId < 1) {
            dashboard_redirect('Choose a valid customer.', true, 'dashboard.php?view=customers');
        }
        $selectedCustomerQuery = $pdo->prepare(
            "SELECT c.customer_id,c.name,c.email,c.phone,c.address,c.created_at,p.last_seen_at,
                    CASE WHEN p.last_seen_at >= DATE_SUB(NOW(), INTERVAL " . CUSTOMER_ONLINE_WINDOW_SECONDS . " SECOND)
                         THEN 1 ELSE 0 END AS is_online
             FROM customer c
             LEFT JOIN users u ON u.id=c.user_id AND u.role='Customer'
             LEFT JOIN customer_presence p ON p.user_id=u.id
             WHERE c.customer_id=:customer_id
             LIMIT 1"
        );
        $selectedCustomerQuery->execute(['customer_id' => $selectedCustomerId]);
        $selectedCustomer = $selectedCustomerQuery->fetch() ?: null;
        if (!$selectedCustomer) {
            dashboard_redirect('Customer not found.', true, 'dashboard.php?view=customers');
        }
        $customerComplaintsQuery = $pdo->prepare(
            'SELECT cc.complaint_id,cc.subject,cc.message,cc.status,cc.admin_response,cc.created_at,
                    cc.order_id,o.order_code
             FROM customer_complaints cc
             LEFT JOIN orders o ON o.order_id=cc.order_id
             WHERE cc.customer_id=:customer_id
             ORDER BY cc.created_at DESC,cc.complaint_id DESC'
        );
        $customerComplaintsQuery->execute(['customer_id' => $selectedCustomerId]);
        $selectedCustomerComplaints = $customerComplaintsQuery->fetchAll();
    } else {
        $customers = $pdo->query(
            "SELECT c.customer_id,c.name,c.email,c.phone,c.created_at,p.last_seen_at,
                    CASE WHEN p.last_seen_at >= DATE_SUB(NOW(), INTERVAL " . CUSTOMER_ONLINE_WINDOW_SECONDS . " SECOND)
                         THEN 1 ELSE 0 END AS is_online,
                    COUNT(cc.complaint_id) AS complaint_count
             FROM customer c
             LEFT JOIN users u ON u.id=c.user_id AND u.role='Customer'
             LEFT JOIN customer_presence p ON p.user_id=u.id
             LEFT JOIN customer_complaints cc ON cc.customer_id=c.customer_id
             GROUP BY c.customer_id,c.name,c.email,c.phone,c.created_at,p.last_seen_at
             ORDER BY is_online DESC,c.name ASC"
        )->fetchAll();
    }
}

$currentView = $requestedView;
if (in_array($role, ['Store', 'Staff'], true)) {
    $allowedViews = ['overview', 'orders', 'cashier', 'menu', 'complaints'];
    if ($role === 'Store') $allowedViews = array_merge($allowedViews, ['profile', 'income']);
    if (!in_array($currentView, $allowedViews, true)) $currentView = 'overview';
} elseif ($role === 'Delivery Rider') {
    $allowedViews = ['deliveries', 'requests', 'history', 'profile', 'income'];
    if (!in_array($currentView, $allowedViews, true)) $currentView = 'deliveries';
} elseif ($role === 'Admin') {
    $allowedViews = ['overview', 'restaurants', 'store-requests', 'customers', 'orders', 'complaints'];
    if (!in_array($currentView, $allowedViews, true)) $currentView = 'overview';
} else {
    $currentView = 'overview';
}
$ordersTab = (string)($_GET['orders_tab'] ?? 'active');
if (!in_array($ordersTab, ['active', 'history'], true)) $ordersTab = 'active';
$roleInfo = [
 'Customer' => ['icon'=>'bi-bag-heart','title'=>'Customer dashboard','subtitle'=>'Discover meals, follow your orders, and manage your account.'],
 'Delivery Rider' => ['icon'=>'bi-bicycle','title'=>'Rider dashboard','subtitle'=>'Review assigned deliveries and keep delivery status up to date.'],
 'Staff' => ['icon'=>'bi-clipboard2-check','title'=>'Staff dashboard','subtitle'=>'Review incoming orders and manage food preparation.'],
 'Store' => ['icon'=>'bi-shop','title'=>'Store dashboard','subtitle'=>'Manage your menu, availability, and store activity.'],
 'Admin' => ['icon'=>'bi-shield-check','title'=>'Admin dashboard','subtitle'=>'Review EAT2Go operations and account activity.']
];
$info = $roleInfo[$role] ?? $roleInfo['Customer'];
$profileName = trim((string)($user['full_name'] ?? 'EAT2Go User'));
$profileEmail = trim((string)($user['email'] ?? ''));
$nameParts = preg_split('/\s+/', $profileName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
$lastNamePart = $nameParts ? $nameParts[count($nameParts) - 1] : '';
$initials = $nameParts
    ? mb_strtoupper(mb_substr($nameParts[0], 0, 1) . (count($nameParts) > 1 ? mb_substr($lastNamePart, 0, 1) : ''))
    : 'E';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#FF8900"><title><?= e($info['title']) ?> — EAT2Go</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"><link rel="stylesheet" href="auth.css">
<?php if ($role === 'Delivery Rider' || ($role === 'Store' && $currentView === 'profile')): ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="location_map.css?v=20261203-road-routing">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<?php endif; ?>
<?php if ($role === 'Delivery Rider'): ?>
<link rel="stylesheet" href="delivery_chat.css?v=20261202-chat">
<?php endif; ?>
<style>
:root{--e2-orange:#FF8900;--e2-ink:#292929;--e2-muted:#777777;--e2-bg:#FFFFFF;--e2-line:#E5E5E5}body{background:#fff;color:var(--e2-ink);font-family:'DM Sans',sans-serif}.dashboard-shell{min-height:100vh}.dash-sidebar{width:255px;background:#fff;border-right:1px solid var(--e2-line);position:fixed;inset:0 auto 0 0;padding:26px 18px;display:flex;flex-direction:column;z-index:10}.dash-brand{display:flex;align-items:center;gap:10px;color:var(--e2-ink);font-weight:800;font-size:21px;text-decoration:none;padding:0 8px 28px}.dash-brand .brand-mark{display:grid;place-items:center;width:40px;height:40px;background:var(--e2-orange);color:#292929;border-radius:13px}.dash-brand-logo{width:54px;height:54px;object-fit:contain;flex:0 0 54px;border-radius:9px}.dash-brand small{display:block;font-size:8px;letter-spacing:2px;color:#aaa}.dash-nav-label{font-size:10px;letter-spacing:1.6px;font-weight:800;color:#a09a93;padding:12px 12px 8px}.dash-nav{display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:12px;color:#615c55;text-decoration:none;font-weight:700;margin:2px 0}.dash-nav i{font-size:18px;width:22px}.dash-nav.active,.dash-nav:hover{background:#FFF4E8;color:#292929}.dash-side-bottom{margin-top:auto}.dash-main{margin-left:255px;min-height:100vh}.dash-topbar{height:82px;background:#fff;border-bottom:1px solid var(--e2-line);display:flex;align-items:center;justify-content:space-between;padding:0 clamp(20px,4vw,48px);gap:18px}.dash-main-content{max-width:1400px;margin:auto;padding:clamp(20px,4vw,42px)}.dash-greeting{font-size:clamp(26px,3vw,36px);font-weight:800;letter-spacing:-1px}.dash-subtitle{color:var(--e2-muted)}.dash-card{background:#fff;border:1px solid var(--e2-line);border-radius:18px;padding:22px;height:100%;box-shadow:0 8px 22px #34281905}.dash-metric-icon{width:46px;height:46px;display:grid;place-items:center;border-radius:14px;background:#FFF4E8;color:#292929;font-size:22px}.dash-action{display:inline-flex;align-items:center;gap:8px;background:var(--e2-orange);color:#FFFFFF;border:0;border-radius:11px;padding:12px 16px;font-weight:800;text-decoration:none}.dash-action:hover{background:#E97900;color:#FFFFFF}.dash-action-outline{display:inline-flex;align-items:center;gap:8px;background:white;color:#292929;border:1px solid #E5E5E5;border-radius:11px;padding:11px 15px;font-weight:800;text-decoration:none}.dash-profile{width:42px;height:42px;border-radius:50%;display:grid;place-items:center;background:#FF8900;color:#FFFFFF;font-weight:800}.dash-pill{background:#FFF4E8;color:#292929;border-radius:20px;padding:7px 11px;font-size:12px;font-weight:800}.dash-banner{background:#FF8900;color:#FFFFFF;border-radius:20px;padding:clamp(24px,4vw,38px);overflow:hidden}.dash-banner h2{font-size:clamp(23px,3vw,32px);font-weight:800}.dash-banner p{color:#FFFFFF}.dash-table{--bs-table-bg:transparent}.dash-table th{color:#817a72;font-size:12px;text-transform:uppercase;letter-spacing:.7px}.small-muted{font-size:13px;color:var(--e2-muted)}.mobile-brand{display:none}@media(max-width:900px){.dash-sidebar{width:76px;padding:20px 10px}.dash-brand{justify-content:center;padding:0 0 24px}.dash-brand>span:last-child,.dash-nav-label,.dash-nav span,.dash-side-bottom .dash-nav span{display:none}.dash-nav{justify-content:center;padding:13px 8px}.dash-nav i{width:auto}.dash-main{margin-left:76px}.dash-nav[aria-label]{font-size:0}}@media(max-width:575px){.dash-topbar{height:58px;padding:0 14px}.dash-main-content{padding:12px 12px 85px}.dash-card{padding:14px}.dash-banner,.dash-account-cards{display:none!important}.dash-greeting{font-size:20px}.dash-sidebar{position:fixed;inset:auto 0 0;width:100%;height:68px;padding:4px 2px;flex-direction:row;justify-content:space-around;border-right:0;border-top:1px solid var(--e2-line);background:#fff!important;z-index:9999}.dash-brand,.dash-nav-label,.dash-side-bottom{display:none}.dash-nav{margin:0;flex:1;flex-direction:column;align-items:center;justify-content:center;gap:2px;font-size:9px;line-height:1.1;padding:5px 1px;border-radius:10px;text-align:center;color:#555}.dash-nav span{display:block;font-size:9px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:100%}.dash-nav i{font-size:18px;line-height:1}.dash-nav.active{background:#FFF4E8!important;color:#FF8900!important;font-weight:800}.dash-main{margin-left:0;padding-bottom:70px}.dash-topbar .topbar-email{display:none}}
.skip-link{position:absolute;top:8px;left:8px;z-index:9999;padding:10px 14px;background:#252321;color:#fff;border-radius:8px;transform:translateY(-160%)}.skip-link:focus{transform:translateY(0)}:focus-visible{outline:3px solid #873d00!important;outline-offset:3px!important}
:root{--e2-orange:#FF8900;--e2-ink:#292929;--e2-muted:#777777;--e2-bg:#FFFFFF;--e2-line:#E5E5E5;--forest-green:#FF8900;--soft-peach:#FFF4E8;--success-green:#777777;--error-red:#E53935}
body{background:var(--e2-bg);color:var(--e2-ink)}
.dash-sidebar,.dash-topbar,.dash-card{background:#FFFFFF;border-color:var(--e2-line)}
.dash-brand{color:#292929}
.dash-brand .brand-mark{background:var(--e2-orange);color:var(--e2-ink)}
.dash-nav.active,.dash-nav:hover{background:var(--soft-peach);color:#292929}
.dash-action,.dash-profile{background:var(--e2-orange);color:#FFFFFF}
.dash-action:hover{background:#E97900;color:var(--e2-ink)}
.dash-pill,.dash-metric-icon{background:var(--soft-peach);color:#292929}
.dash-banner{background:var(--e2-orange);color:#FFFFFF}
.dash-banner p{color:#FFFFFF}
.skip-link,:focus-visible{outline-color:#E97900!important}
.dash-nav-requests{position:relative}
.dash-nav-requests .dash-nav-count{position:absolute;top:6px;right:7px;display:grid;min-width:18px;height:18px;padding:0 4px;place-items:center;border:2px solid #fff;border-radius:999px;background:#E53935;color:#fff;font-size:10px;line-height:1;font-weight:800}
.dash-nav-counted{position:relative}
.dash-nav-counted .dash-nav-count{position:absolute;top:3px;left:28px;display:grid;min-width:17px;height:17px;padding:0 3px;place-items:center;border:2px solid #fff;border-radius:999px;background:#E53935;color:#fff;font-size:9px;line-height:1;font-weight:800;z-index:1}
@media(max-width:900px){.dash-nav-counted .dash-nav-count{top:0;left:calc(50% + 5px)}}
@media(max-width:575px){.dash-nav-requests>span:not(.dash-nav-count){display:none!important}.dash-nav-requests .dash-nav-count{top:0;right:calc(50% - 24px)}}
</style><style>
.store-orders-panel{border:1px solid #eee8df;border-radius:20px;padding:clamp(16px,2.4vw,28px);background:linear-gradient(180deg,#fffdfa 0,#fff 150px);box-shadow:0 12px 30px rgba(41,41,41,.045)}
.store-orders-heading{display:flex;align-items:center;justify-content:space-between;gap:16px;padding-bottom:20px;border-bottom:1px solid #f0ece6}
.store-orders-icon{width:48px;height:48px;display:grid;place-items:center;flex:0 0 48px;border-radius:15px;background:#fff0dd;color:#e97900;font-size:22px}
.store-orders-eyebrow{display:block;margin-bottom:4px;color:#a35a00;font-size:10px;font-weight:800;letter-spacing:1.4px}
.store-print-button{white-space:nowrap;padding:9px 13px}
.store-orders-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:18px 0 12px}
.store-order-tabs{display:flex;align-items:center;gap:8px;min-width:0}
.store-order-tab{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:10px 14px;border:1px solid transparent;border-radius:12px;color:#6b6259;text-decoration:none;font-size:13px;font-weight:800;white-space:nowrap;transition:background .16s ease,color .16s ease,border-color .16s ease}
.store-order-tab:hover{background:#fff7ed;color:#9a4d00}
.store-order-tab.active{background:#ff8900;color:#fff;box-shadow:0 5px 12px rgba(255,137,0,.2)}
.store-order-count{display:inline-grid;place-items:center;min-width:22px;height:22px;padding:0 6px;border-radius:99px;background:#f3eee7;color:#62584f;font-size:11px}
.store-order-tab.active .store-order-count{background:rgba(255,255,255,.24);color:#fff}
.store-clear-history-form{margin:0}
.store-clear-history{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:9px 12px;border:1px solid #f0c9c4;border-radius:11px;background:#fff;color:#a63229;font-size:12px;font-weight:800;white-space:nowrap;transition:background .16s ease,border-color .16s ease}
.store-clear-history:hover{background:#fff4f2;border-color:#dfa19a}
.store-clear-history:disabled{cursor:not-allowed;opacity:.55;background:#f8f6f3;border-color:#e5e0d9;color:#817a72}
.store-orders-hint{display:flex;align-items:flex-start;gap:8px;margin:0 0 16px;padding:10px 12px;border-radius:11px;background:#fff8ef;color:#78624a;font-size:12px;line-height:1.5}
.store-orders-hint i{margin-top:1px;color:#e97900}
.store-order-card{border-color:#eee9e2!important;border-left:3px solid #ffb34e!important;background:#fff;box-shadow:0 5px 16px rgba(41,41,41,.035);transition:box-shadow .16s ease,transform .16s ease}
.store-order-card:hover{box-shadow:0 9px 22px rgba(41,41,41,.075);transform:translateY(-1px)}
.store-order-card h4{color:#292929}
.store-order-card .small-muted{line-height:1.45}
.store-order-status{display:inline-flex;align-items:center;min-height:29px}
.store-order-status--pending{background:#fff4d6;color:#815700}
.store-order-status--confirmed{background:#e8f1ff;color:#2553a1}
.store-order-status--preparing{background:#fff0dd;color:#a35a00}
.store-order-status--ready-for-pickup,.store-order-status--picked-up,.store-order-status--delivered{background:#e8f7ed;color:#21633b}
.store-order-status--out-for-delivery{background:#e6f4f4;color:#087c7c}
.store-order-status--cancelled{background:#fff0ef;color:#a6332a}
.store-orders-empty{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;min-height:190px;padding:28px 16px;border:1px dashed #e5ddd3;border-radius:16px;background:#fffdfa;text-align:center}
.store-orders-empty>span{display:grid;place-items:center;width:44px;height:44px;margin-bottom:4px;border-radius:14px;background:#fff0dd;color:#e97900;font-size:20px}
.store-orders-empty strong{color:#292929}
.store-orders-empty p{margin:0;color:#777;font-size:13px}
@media(max-width:900px){.store-workspace-tabs{flex-wrap:nowrap;overflow-x:auto;overflow-y:hidden;scrollbar-width:thin;scrollbar-color:#f1bf79 transparent;-webkit-overflow-scrolling:touch}.store-workspace-tabs .nav-item{flex:0 0 auto}}
@media(max-width:575px){.store-workspace-tabs{display:none!important}.store-orders-heading{align-items:flex-start}.store-orders-heading h2{font-size:19px}.store-print-button{padding:8px 10px;font-size:12px}.store-orders-toolbar{align-items:stretch;flex-direction:column}.store-order-tabs{width:100%}.store-order-tab{flex:1;padding:9px 7px;font-size:12px}.store-clear-history-form{display:flex;justify-content:flex-end}.store-order-card>.d-flex>div:first-child{min-width:0}}
.profile-menu-toggle{display:inline-flex;align-items:center;gap:8px;padding:3px 10px 3px 3px;border:1px solid #eee8df;border-radius:999px;background:#fff;color:#72665a;font:inherit;cursor:pointer;transition:border-color .16s ease,box-shadow .16s ease}
.profile-menu-toggle:hover,.profile-menu-toggle.show{border-color:#ffd2a0;box-shadow:0 4px 14px rgba(41,41,41,.1)}
.profile-menu-toggle .dash-profile{width:38px;height:38px;font-size:13px}
.profile-menu-toggle>i{font-size:11px}
.profile-menu{width:min(300px,calc(100vw - 24px));margin-top:10px!important;padding:8px;border:1px solid #eee8df;border-radius:16px;box-shadow:0 14px 36px rgba(41,41,41,.16)}
.profile-menu-account{display:flex;align-items:center;gap:12px;padding:10px}
.profile-menu-avatar{display:grid;place-items:center;flex:0 0 42px;width:42px;height:42px;border-radius:50%;background:#fff0dd;color:#a35a00;font-size:13px;font-weight:800}
.profile-menu-identity{display:flex;flex-direction:column;min-width:0;gap:2px}
.profile-menu-identity strong{overflow-wrap:anywhere;color:#292929;font-size:14px}
.profile-menu-identity span,.profile-menu-email{color:#777;font-size:12px}
.profile-menu-email{padding:0 10px 8px;overflow-wrap:anywhere}
.profile-menu-logout{display:flex;align-items:center;gap:10px;padding:10px;border-radius:10px;color:#a63229;font-size:13px;font-weight:800;text-decoration:none}
.profile-menu-logout:hover{background:#fff0ee;color:#91251d}
.store-delivery-proof{margin-top:14px;padding:13px;border:1px solid #b9e4ca;border-radius:13px;background:#f2fbf5}
.store-delivery-proof-heading{display:flex;align-items:center;gap:7px;color:#21633b;font-weight:800}
.store-delivery-proof-time{margin:4px 0 10px;color:#587363;font-size:12px}
.store-delivery-proof-image{display:block;width:min(100%,360px);max-height:250px;border:1px solid #cfe7d7;border-radius:10px;background:#fff;object-fit:cover}
.store-delivery-proof-link{display:inline-block;margin-top:8px;color:#21633b;font-size:12px;font-weight:800}
.store-delivery-proof-missing{margin:12px 0 0;padding:10px 12px;border:1px solid #f0dfb8;border-radius:10px;background:#fff9e9;color:#725b27;font-size:12px}
.store-delivery-proof-pending{display:grid;gap:4px;margin-top:12px;padding:10px 12px;border:1px solid #cfe0f5;border-radius:10px;background:#f4f8ff;color:#315b8b;font-size:12px}
.store-delivery-proof-pending strong{display:flex;align-items:center;gap:6px}
.delivery-camera{display:grid;gap:9px;width:min(100%,360px)}
.delivery-camera-actions{display:flex;flex-wrap:wrap;gap:8px}
.delivery-camera-actions .dash-action,.delivery-camera-actions .dash-action-outline{padding:9px 12px;font-size:13px}
.delivery-camera-preview{display:block;width:100%;max-height:320px;aspect-ratio:4/3;border:1px solid var(--e2-line);border-radius:12px;background:#f7f4ef;object-fit:cover}
.delivery-camera-message{margin:0;min-height:1.4em}
.delivery-camera [hidden]{display:none!important}
.store-profile-workspace{padding:0!important;border:0!important;background:transparent!important;box-shadow:none!important}
.store-profile-page{display:grid;gap:18px}
.store-profile-heading{display:flex;align-items:center;gap:16px;padding:22px 24px;border:1px solid #f0e2d2;border-radius:20px;background:linear-gradient(115deg,#fff3e5 0%,#fffaf5 60%,#fff 100%)}
.store-profile-heading-icon{display:grid;place-items:center;flex:0 0 54px;width:54px;height:54px;border-radius:17px;background:#ff8900;color:#fff;font-size:23px;box-shadow:0 8px 18px rgba(255,137,0,.2)}
.store-profile-heading-copy{min-width:0}
.store-profile-eyebrow{margin:0 0 4px;color:#a35a00;font-size:10px;font-weight:900;letter-spacing:1.5px}
.store-profile-heading h2{margin:0;color:#292929;font-size:clamp(21px,2.4vw,27px);font-weight:850;letter-spacing:-.6px}
.store-profile-heading-copy>p:last-child{margin:4px 0 0;color:#756c62;font-size:13px}
.store-profile-status{display:inline-flex;align-items:center;gap:7px;margin-left:auto;padding:8px 12px;border:1px solid #e8eee8;border-radius:999px;background:#fff;color:#5a625b;font-size:12px;font-weight:800;white-space:nowrap}
.store-profile-status i{font-size:8px}
.store-profile-status.is-open{border-color:#cfe9d7;background:#f1faf3;color:#237342}
.store-profile-status.is-closed{border-color:#f1d8d5;background:#fff5f4;color:#a5443b}
.store-profile-preview{overflow:hidden;border:1px solid #eee7de;border-radius:19px;background:#fff;box-shadow:0 8px 22px rgba(52,40,25,.045)}
.store-profile-preview-cover{position:relative;height:132px;overflow:hidden;background:radial-gradient(circle at 82% 15%,rgba(255,255,255,.35) 0 8%,transparent 8.5%),linear-gradient(115deg,#f47b00,#ffad4d 58%,#ffd294)}
.store-profile-preview-cover::after{position:absolute;inset:30% 0 0;content:"";background:linear-gradient(180deg,transparent,rgba(41,32,20,.18))}
.store-profile-preview-cover img{display:block;width:100%;height:100%;object-fit:cover}
.store-profile-preview-cover img[hidden],.store-profile-preview-logo img[hidden],.store-profile-media-preview img[hidden]{display:none!important}
.store-profile-preview-label{position:absolute;z-index:1;right:14px;bottom:12px;display:inline-flex;align-items:center;gap:6px;padding:7px 10px;border:1px solid rgba(255,255,255,.42);border-radius:999px;background:rgba(38,30,22,.48);color:#fff;font-size:9px;font-weight:850;letter-spacing:.8px;backdrop-filter:blur(8px)}
.store-profile-preview-identity{display:flex;align-items:center;gap:14px;padding:0 20px 17px}
.store-profile-preview-logo{position:relative;display:grid;place-items:center;flex:0 0 70px;width:70px;height:70px;margin-top:-22px;border:4px solid #fff;border-radius:20px;background:#fff3e5;color:#b76500;font-size:25px;box-shadow:0 3px 12px rgba(41,41,41,.12);overflow:hidden}
.store-profile-preview-logo img{width:100%;height:100%;object-fit:cover}
.store-profile-preview-copy{display:grid;gap:2px;min-width:0;padding-top:10px}
.store-profile-preview-kicker{color:#ac650e;font-size:9px;font-weight:900;letter-spacing:1px}
.store-profile-preview-copy strong{overflow:hidden;color:#292929;font-size:16px;font-weight:850;text-overflow:ellipsis;white-space:nowrap}
.store-profile-preview-copy>span:last-child{overflow:hidden;color:#777;font-size:12px;text-overflow:ellipsis;white-space:nowrap}
.store-profile-preview-caption{display:inline-flex;align-items:center;gap:6px;margin-left:auto;padding-top:10px;color:#9a8e80;font-size:11px;font-weight:700;white-space:nowrap}
.store-profile-preview-caption i{color:#e97900}
.store-profile-form{display:grid;gap:16px}
.store-profile-panels{display:grid;grid-template-columns:minmax(0,1.08fr) minmax(300px,.92fr);align-items:start;gap:16px}
.store-profile-panel{min-width:0;padding:20px;border:1px solid #eee7de;border-radius:18px;background:#fff;box-shadow:0 7px 18px rgba(52,40,25,.035)}
.store-profile-panel-heading{display:flex;align-items:center;gap:12px;margin-bottom:19px}
.store-profile-panel-icon{display:grid;place-items:center;flex:0 0 40px;width:40px;height:40px;border-radius:13px;background:#fff2e2;color:#db7400;font-size:18px}
.store-profile-panel-heading h3{margin:0;color:#292929;font-size:15px;font-weight:850}
.store-profile-panel-heading p{margin:3px 0 0;color:#82796f;font-size:11px;line-height:1.4}
.store-profile-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px 12px}
.store-profile-field{min-width:0}
.store-profile-field-wide{grid-column:1/-1}
.store-profile-field>label{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:7px;color:#4b443d;font-size:12px;font-weight:800}
.store-profile-field>label span{color:#9a8e80;font-size:10px;font-weight:650}
.store-profile-control{min-height:44px;border-color:#e7e1d9;border-radius:11px;background:#fff;color:#292929;font-size:13px;box-shadow:none;transition:border-color .15s ease,box-shadow .15s ease}
.store-profile-control:focus{border-color:#ffad52;box-shadow:0 0 0 3px rgba(255,137,0,.12)}
.store-profile-control::placeholder{color:#aaa198}
textarea.store-profile-control{min-height:86px;resize:vertical}
.store-profile-email{position:relative}
.store-profile-email>i{position:absolute;z-index:1;top:50%;right:13px;color:#a29a90;transform:translateY(-50%)}
.store-profile-email .store-profile-control{padding-right:38px;background:#f8f6f3;color:#6b6259}
.store-profile-media-list{display:grid;gap:11px}
.store-profile-file{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.store-profile-dropzone{display:flex;align-items:center;gap:12px;min-height:94px;padding:11px;border:1px dashed #e6dbce;border-radius:14px;background:#fffdfa;cursor:pointer;transition:border-color .15s ease,background .15s ease,transform .15s ease}
.store-profile-dropzone:hover{border-color:#f3a342;background:#fff8f0;transform:translateY(-1px)}
.store-profile-file:focus-visible+.store-profile-dropzone{outline:3px solid rgba(255,137,0,.32);outline-offset:3px}
.store-profile-media-preview{display:grid;place-items:center;flex:0 0 68px;width:68px;height:68px;overflow:hidden;border:1px solid #f0e7dc;border-radius:14px;background:#fff0dd;color:#c36b00;font-size:22px}
.store-profile-media-preview.is-cover{flex-basis:96px;width:96px;height:68px;background:linear-gradient(135deg,#ffd79b,#ffad4d)}
.store-profile-media-preview img{width:100%;height:100%;object-fit:cover}
.store-profile-media-copy{display:grid;gap:3px;min-width:0}
.store-profile-media-copy>strong{color:#39332e;font-size:12px;font-weight:850}
.store-profile-media-copy>span:nth-child(2){color:#897f74;font-size:10px;line-height:1.35}
.store-profile-choose{display:inline-flex;align-items:center;gap:5px;margin-top:3px;color:#b85f00;font-size:10px;font-weight:850}
.store-profile-choose>span{overflow:hidden;max-width:145px;text-overflow:ellipsis;white-space:nowrap}
.store-profile-media-arrow{margin-left:auto;color:#b8aea2;font-size:12px}
.store-profile-media-note{display:flex;align-items:flex-start;gap:7px;margin:12px 0 0;color:#81766b;font-size:10px;line-height:1.5}
.store-profile-media-note>i{margin-top:1px;color:#d97b12}
.store-profile-actions{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:3px 2px 0}
.store-profile-actions>p{display:flex;align-items:flex-start;gap:7px;margin:0;color:#81766b;font-size:11px;line-height:1.5}
.store-profile-actions>p i{margin-top:1px;color:#578765}
.store-profile-actions .dash-action{justify-content:center;min-height:44px;padding:11px 18px;box-shadow:0 7px 15px rgba(255,137,0,.2)}
@media(max-width:900px){.store-profile-panels{grid-template-columns:1fr}}
@media(max-width:575px){.store-profile-heading{align-items:flex-start;flex-wrap:wrap;padding:17px}.store-profile-heading-icon{flex-basis:44px;width:44px;height:44px;border-radius:14px;font-size:20px}.store-profile-heading-copy{flex:1}.store-profile-heading-copy>p:last-child{font-size:12px}.store-profile-status{margin:0 0 0 60px}.store-profile-preview-cover{height:105px}.store-profile-preview-identity{gap:10px;padding:0 13px 14px}.store-profile-preview-logo{flex-basis:58px;width:58px;height:58px;border-radius:16px}.store-profile-preview-copy strong{font-size:14px}.store-profile-preview-caption{display:none}.store-profile-panel{padding:16px}.store-profile-fields{grid-template-columns:1fr}.store-profile-field-wide{grid-column:auto}.store-profile-actions{align-items:stretch;flex-direction:column}.store-profile-actions .dash-action{width:100%}}
@media print{.dash-sidebar,.dash-topbar,.store-orders-toolbar,.store-print-button,.store-order-card form{display:none!important}.dash-main{margin-left:0!important}.dash-main-content{max-width:none!important;padding:0!important}.store-orders-panel{border:0!important;box-shadow:none!important}}
</style><style>
.rider-order-status{display:inline-flex;align-items:center;margin:3px 0 8px;padding:6px 10px;border-radius:999px;background:#e8f7ed;color:#21633b;font-size:11px;font-weight:850;letter-spacing:.04em}
.rider-order-pricing{max-width:520px;padding:12px 14px;border:1px solid #eee8df;border-radius:12px;background:#fffdfa}
.rider-order-pricing p{display:flex;justify-content:space-between;gap:14px;margin:0 0 5px;color:#62584f;font-size:13px}
.rider-order-pricing p strong{text-align:right;color:#292929}
.rider-order-pricing small{display:block;color:#777;font-size:11px;line-height:1.45}
.rider-local-map{width:100%;padding:14px;border:1px solid #eee8df;border-radius:14px;background:#fffdfa}
.rider-local-map-header{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:10px}
.rider-local-map-header>div>strong{display:block;margin-bottom:2px;color:#292929}
.rider-local-map-actions{display:flex;flex:0 0 auto;gap:8px}
.rider-local-map-header .dash-action-outline{padding:8px 11px;font-size:12px}
.rider-local-map-canvas{width:100%;height:clamp(260px,38vw,420px);min-height:260px;border:1px solid #dcd5ca;border-radius:14px;background:#e8e4dc;overflow:hidden}
.rider-local-map-canvas:focus-visible{outline:3px solid #ff8900;outline-offset:3px}
.rider-local-map-legend{display:flex;flex-wrap:wrap;gap:14px;margin:9px 0;color:#62584f;font-size:11px;font-weight:700}
.rider-local-map-legend span{display:inline-flex;align-items:center;gap:6px}
.rider-map-dot{width:9px;height:9px;border-radius:50%}
.rider-map-dot--store{background:#ff8900}
.rider-map-dot--customer{background:#d93f35}
.rider-map-dot--pickup{background:#a97931}
.rider-map-dot--rider{background:#e97900}
.rider-local-map [data-street-map-result]{font-size:11px;line-height:1.5;overflow-wrap:anywhere}
.rider-current-delivery{padding:clamp(16px,3vw,26px);border:1px solid #f0dfc8;border-top:4px solid #ff8900;border-radius:18px;background:linear-gradient(145deg,#fffaf3 0%,#fff 58%);box-shadow:0 12px 28px rgba(100,65,20,.08)}
.rider-current-delivery-header{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin-bottom:18px}
.rider-current-eyebrow{display:flex;align-items:center;gap:8px;margin-bottom:6px;color:#a35a00;font-size:10px;font-weight:900;letter-spacing:1.5px}
.rider-current-eyebrow i{width:8px;height:8px;border-radius:50%;background:#21a366;box-shadow:0 0 0 4px rgba(33,163,102,.12)}
.rider-current-delivery-header h3{margin:0 0 4px;color:#292929;font-size:clamp(20px,3vw,26px);font-weight:850}
.rider-current-action{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:42px;padding:10px 14px;border-radius:11px;background:#ff8900;color:#292929;text-decoration:none;font-size:12px;font-weight:850;white-space:nowrap;box-shadow:0 5px 13px rgba(255,137,0,.18)}
.rider-current-action:hover{background:#e97900;color:#fff}
.rider-current-statuses{display:flex;flex-wrap:wrap;gap:9px;margin-bottom:16px}
.rider-current-statuses>div{display:grid;gap:2px;min-width:145px;padding:9px 12px;border:1px solid #efe8de;border-radius:11px;background:#fff}
.rider-current-statuses span,.rider-current-price-label{color:#8b8074;font-size:9px;font-weight:900;letter-spacing:1px}
.rider-current-statuses strong{color:#292929;font-size:13px}
.rider-current-details{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(180px,.8fr);gap:12px;margin-bottom:14px}
.rider-current-route,.rider-current-price{padding:14px;border:1px solid #efe8de;border-radius:13px;background:#fff}
.rider-current-stop{display:flex;align-items:flex-start;gap:10px}
.rider-current-stop-icon{display:grid;place-items:center;flex:0 0 34px;width:34px;height:34px;border-radius:11px}
.rider-current-stop-icon--pickup{background:#e8f7ed;color:#21633b}
.rider-current-stop-icon--dropoff{background:#fff0dd;color:#a35a00}
.rider-current-stop>div{display:grid;gap:2px;min-width:0}
.rider-current-stop>div>span{color:#8b8074;font-size:9px;font-weight:900;letter-spacing:.9px}
.rider-current-stop strong{color:#292929;font-size:13px;overflow-wrap:anywhere}
.rider-current-stop small{color:#777;font-size:11px}
.rider-current-route-line{width:1px;height:17px;margin:2px 0 2px 16px;border-left:1px dashed #d8cbb9}
.rider-current-price{display:flex;flex-direction:column;align-items:flex-start}
.rider-current-price>strong{color:#292929;font-size:12px}
.rider-current-price .rider-current-total{color:#a65300;font-size:25px;line-height:1.2}
.rider-current-price>small{margin-top:3px;color:#777;font-size:10px}
.rider-current-eta{display:flex;align-items:center;gap:6px;margin-top:auto;padding-top:12px;color:#357a52;font-size:11px;font-weight:800}
.rider-current-note{margin-top:11px;color:#777;font-size:11px}
.rider-customer-contact{display:flex;align-items:center;justify-content:space-between;gap:14px;margin:0 0 14px;padding:12px 14px;border:1px solid #eee4d6;border-radius:13px;background:#fff}
.rider-customer-contact-number{display:grid;gap:3px;min-width:0}
.rider-customer-contact-number>span{color:#8b8074;font-size:9px;font-weight:900;letter-spacing:1px;text-transform:uppercase}
.rider-customer-contact-number strong,.rider-customer-phone{color:#292929;font-size:13px;font-weight:800;overflow-wrap:anywhere}
.rider-customer-phone{text-decoration:none}
.rider-customer-phone:hover{text-decoration:underline}
.rider-customer-contact-number small{color:#777;font-size:10px}
.rider-customer-contact-actions{display:flex;flex-wrap:wrap;gap:8px}
.rider-customer-contact-action{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:38px;padding:8px 12px;border-radius:10px;text-decoration:none;font-size:12px;font-weight:850;white-space:nowrap}
.rider-customer-contact-action--call{background:#e8f7ed;color:#21633b}
.rider-customer-contact-action--message{background:#fff0dd;color:#8b4d00}
.rider-customer-contact-action:hover{filter:brightness(.95);color:inherit}
.rider-customer-contact-action:focus-visible,.rider-customer-phone:focus-visible{outline:3px solid #ff8900;outline-offset:3px}
.rider-proof-card{width:min(100%,420px);margin:14px 0 2px;padding:12px;border:1px solid #e8e2d9;border-radius:15px;background:linear-gradient(145deg,#fffdfa,#fff);box-shadow:0 6px 18px rgba(49,39,26,.05)}
.rider-proof-heading{display:flex;align-items:center;gap:10px;margin-bottom:10px}
.rider-proof-icon{display:grid;place-items:center;flex:0 0 38px;width:38px;height:38px;border-radius:12px;background:#e8f7ed;color:#21633b;font-size:16px}
.rider-proof-heading>div{display:grid;gap:2px;min-width:0}
.rider-proof-heading strong{color:#292929;font-size:12px;font-weight:850}
.rider-proof-heading small{color:#777;font-size:10px;overflow-wrap:anywhere}
.rider-proof-image-link{position:relative;display:grid;place-items:center;width:100%;height:220px;overflow:hidden;border:1px solid #e4e6e8;border-radius:11px;background:#f0f2f4;text-decoration:none}
.rider-proof-image{display:block;width:100%;height:100%;object-fit:contain;object-position:center;background:#f0f2f4}
.rider-proof-open{position:absolute;right:9px;bottom:9px;display:inline-flex;align-items:center;gap:6px;padding:7px 10px;border:1px solid rgba(255,255,255,.25);border-radius:999px;background:rgba(35,38,42,.86);color:#fff;font-size:10px;font-weight:800;opacity:0;transform:translateY(3px);transition:opacity .16s ease,transform .16s ease}
.rider-proof-image-link:hover .rider-proof-open,.rider-proof-image-link:focus-visible .rider-proof-open{opacity:1;transform:translateY(0)}
.rider-requests-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:4px 0 14px;padding-bottom:12px;border-bottom:1px solid #eee8df}
.rider-requests-heading>div>span{display:block;margin-bottom:3px;color:#a35a00;font-size:9px;font-weight:900;letter-spacing:1.3px}
.rider-requests-heading h3{color:#292929}
.rider-requests-count{padding:7px 10px;border-radius:999px;background:#fff4e8;color:#7a4c18;font-size:11px;font-weight:800;white-space:nowrap}
@media(max-width:575px){.rider-local-map{padding:10px}.rider-local-map-header{align-items:flex-start;flex-direction:column}.rider-local-map-actions{width:100%}.rider-local-map-actions .dash-action-outline{flex:1;justify-content:center}.rider-local-map-canvas{height:300px;min-height:260px}.rider-order-pricing p{font-size:12px}}
@media(max-width:640px){.rider-current-delivery-header{flex-direction:column}.rider-current-action{width:100%}.rider-current-details{grid-template-columns:1fr}.rider-current-price{min-height:170px}.rider-current-eta{margin-top:12px}}
@media(max-width:575px){.rider-customer-contact{align-items:flex-start;flex-direction:column}.rider-customer-contact-actions{width:100%}.rider-customer-contact-action{flex:1}}
@media(max-width:575px){.rider-proof-card{width:100%;padding:10px}.rider-proof-image-link{height:200px}.rider-proof-open{opacity:1;transform:none}}
</style>
<link rel="stylesheet" href="dashboard_theme.css?v=20261204-admin-store-assignment-v2">
<?php if (in_array($role, ['Store', 'Staff', 'Delivery Rider'], true)): ?>
<script src="dashboard_theme.js?v=20261202-theme-toggle"></script>
<?php endif; ?>
</head><body data-dashboard-role="<?= e(strtolower(str_replace(' ', '-', $role))) ?>"><a
 class="skip-link" href="#main-content">Skip to main content</a>
<div class="dashboard-shell">
    <aside class="dash-sidebar" aria-label="Main navigation">
        <a class="dash-brand" href="index.html" aria-label="EAT2Go home">
            <img class="dash-brand-logo" src="assets/eat2go-logo.png" alt="EAT2Go">
        </a>
        <div class="dash-nav-label">WORKSPACE</div>
        <?php if (in_array($role, ['Store', 'Staff'], true)): ?>
            <a class="dash-nav <?= $currentView === 'overview' ? 'active' : '' ?>" href="dashboard.php?view=overview"><i class="bi bi-grid-1x2-fill" aria-hidden="true"></i><span>Dashboard</span></a>
            <a class="dash-nav dash-nav-counted <?= $currentView === 'orders' ? 'active' : '' ?>" href="dashboard.php?view=orders" aria-label="Orders, <?= (int)($storeMetrics['prep_orders'] ?? 0) ?> in kitchen queue"><i class="bi bi-clipboard2-check" aria-hidden="true"></i><span class="dash-nav-count" aria-hidden="true"><?= (int)($storeMetrics['prep_orders'] ?? 0) > 99 ? '99+' : (int)($storeMetrics['prep_orders'] ?? 0) ?></span><span>Orders</span></a>
            <a class="dash-nav dash-nav-counted <?= $currentView === 'cashier' ? 'active' : '' ?>" href="dashboard.php?view=cashier" aria-label="Cashier, <?= (int)($storeMetrics['pending_payments'] ?? 0) ?> pending payments"><i class="bi bi-cash-stack" aria-hidden="true"></i><span class="dash-nav-count" aria-hidden="true"><?= (int)($storeMetrics['pending_payments'] ?? 0) > 99 ? '99+' : (int)($storeMetrics['pending_payments'] ?? 0) ?></span><span>Cashier</span></a>
            <a class="dash-nav dash-nav-counted <?= $currentView === 'menu' ? 'active' : '' ?>" href="dashboard.php?view=menu" aria-label="Menu, <?= (int)($storeMetrics['total_menu_items'] ?? 0) ?> items"><i class="bi bi-card-list" aria-hidden="true"></i><span class="dash-nav-count" aria-hidden="true"><?= (int)($storeMetrics['total_menu_items'] ?? 0) > 99 ? '99+' : (int)($storeMetrics['total_menu_items'] ?? 0) ?></span><span>Menu</span></a>
            <a class="dash-nav <?= $currentView === 'complaints' ? 'active' : '' ?>" href="dashboard.php?view=complaints"><i class="bi bi-chat-left-text" aria-hidden="true"></i><span>Support</span></a>
            <?php if ($role === 'Store'): ?><a class="dash-nav <?= $currentView === 'income' ? 'active' : '' ?>" href="dashboard.php?view=income"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i><span>Income</span></a><?php endif; ?>
            <?php if ($role === 'Store'): ?><a class="dash-nav <?= $currentView === 'profile' ? 'active' : '' ?>" href="dashboard.php?view=profile"><i class="bi bi-person-circle" aria-hidden="true"></i><span>Profile</span></a><?php endif; ?>
        <?php elseif ($role === 'Delivery Rider'): ?>
            <a class="dash-nav <?= $currentView === 'deliveries' ? 'active' : '' ?>" href="dashboard.php?view=deliveries"><i class="bi bi-bicycle" aria-hidden="true"></i><span>Deliveries</span></a>
            <a class="dash-nav dash-nav-requests <?= $currentView === 'requests' ? 'active' : '' ?>" href="dashboard.php?view=requests" aria-label="Available Requests: <?= count($availableDeliveries) ?> open" title="Available Requests">
                <i class="bi bi-clipboard2-check" aria-hidden="true"></i>
                <span>Requests</span>
                <?php if ($availableDeliveries): ?><span class="dash-nav-count" aria-hidden="true"><?= count($availableDeliveries) > 99 ? '99+' : count($availableDeliveries) ?></span><?php endif; ?>
            </a>
            <a class="dash-nav <?= $currentView === 'history' ? 'active' : '' ?>" href="dashboard.php?view=history"><i class="bi bi-clock-history" aria-hidden="true"></i><span>History</span></a>
            <a class="dash-nav <?= $currentView === 'income' ? 'active' : '' ?>" href="dashboard.php?view=income"><i class="bi bi-cash-coin" aria-hidden="true"></i><span>Income</span></a>
            <a class="dash-nav <?= $currentView === 'profile' ? 'active' : '' ?>" href="dashboard.php?view=profile"><i class="bi bi-person-circle" aria-hidden="true"></i><span>Profile</span></a>
        <?php elseif ($role === 'Admin'): ?>
            <a class="dash-nav <?= $currentView === 'overview' ? 'active' : '' ?>" href="dashboard.php?view=overview"><i class="bi bi-grid-1x2-fill" aria-hidden="true"></i><span>Dashboard</span></a>
            <a class="dash-nav <?= $currentView === 'restaurants' ? 'active' : '' ?>" href="dashboard.php?view=restaurants"><i class="bi bi-shop" aria-hidden="true"></i><span>Restaurants</span></a>
            <a class="dash-nav <?= $currentView === 'store-requests' ? 'active' : '' ?>" href="dashboard.php?view=store-requests"><i class="bi bi-person-plus" aria-hidden="true"></i><span>Store Requests</span><?php if (!empty($dashboardCounts['pending_store_requests'])): ?><span class="dash-nav-count" aria-label="<?= (int)$dashboardCounts['pending_store_requests'] ?> pending"><?= (int)$dashboardCounts['pending_store_requests'] > 99 ? '99+' : (int)$dashboardCounts['pending_store_requests'] ?></span><?php endif; ?></a>
            <a class="dash-nav dash-nav-counted <?= $currentView === 'customers' ? 'active' : '' ?>" href="dashboard.php?view=customers" data-online-customer-nav aria-label="Customers, <?= (int)($dashboardCounts['online_customers'] ?? 0) ?> online now"><i class="bi bi-people" aria-hidden="true"></i><span class="dash-nav-count" id="admin-online-customer-count" data-online-customer-count><?= (int)($dashboardCounts['online_customers'] ?? 0) ?></span><span>Customers</span></a>
            <a class="dash-nav <?= $currentView === 'orders' ? 'active' : '' ?>" href="dashboard.php?view=orders"><i class="bi bi-receipt" aria-hidden="true"></i><span>Orders</span></a>
            <a class="dash-nav <?= $currentView === 'complaints' ? 'active' : '' ?>" href="dashboard.php?view=complaints"><i class="bi bi-chat-left-text" aria-hidden="true"></i><span>Complaints</span></a>
        <?php else: ?>
            <a class="dash-nav active" href="dashboard.php?view=overview"><i class="bi bi-grid-1x2-fill" aria-hidden="true"></i><span>Dashboard</span></a>
        <?php endif; ?>
    </aside>
<div class="dash-main"><header class="dash-topbar"><div><div class="small-muted">EAT2Go workspace</div><strong><?= e($info['title']) ?></strong></div><div class="dash-topbar-actions">
<?php if (in_array($role, ['Store', 'Staff', 'Delivery Rider'], true)): ?>
<button class="dash-theme-toggle" type="button" data-dashboard-theme-toggle aria-label="Switch to dark mode" aria-pressed="false" title="Switch to dark mode"><i class="bi bi-moon-stars-fill" aria-hidden="true"></i></button>
<?php endif; ?>
<div class="dropdown"><button class="profile-menu-toggle" id="profile-menu-button" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-haspopup="true" aria-label="Account options for <?= e($profileName) ?>"><span class="dash-profile" aria-hidden="true"><?= e($initials) ?></span><i class="bi bi-chevron-down" aria-hidden="true"></i></button><div class="dropdown-menu dropdown-menu-end profile-menu" aria-labelledby="profile-menu-button"><div class="profile-menu-account"><span class="profile-menu-avatar" aria-hidden="true"><?= e($initials) ?></span><div class="profile-menu-identity"><strong><?= e($profileName) ?></strong><span><?= e($role) ?></span></div></div><div class="profile-menu-email"><?= e($profileEmail) ?></div><div class="dropdown-divider"></div><a class="profile-menu-logout" href="logout.php"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span>Log out</span></a></div></div></div></header>
<main class="dash-main-content" id="main-content" tabindex="-1"><div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4"><div><p class="text-uppercase fw-bold mb-2 dashboard-section-eyebrow" style="letter-spacing:1.8px;color:#ff7900">GOOD FOOD. GOOD MOOD.</p><h1 class="dash-greeting mb-2">Hello, <?= e($user['full_name']) ?>!</h1><p class="dash-subtitle mb-0"><?= e($info['subtitle']) ?></p></div><span class="dash-pill"><i class="bi bi-patch-check-fill me-1" aria-hidden="true"></i><?= e($role) ?></span></div>

<?php if ($currentView === 'overview'): ?>
<section class="dash-banner mb-4"><div class="row align-items-center g-3"><div class="col-md-8"><span class="badge rounded-pill text-bg-light mb-3" style="color:#9d4900!important">YOUR EAT2GO SPACE</span><h2><?= e($info['title']) ?></h2><p class="mb-4"><?= e($info['subtitle']) ?></p><?php if ($role === 'Customer'): ?><a class="btn btn-light fw-bold rounded-3 px-4" style="color:#9d4900" href="index.html?launch=1#store-dashboard">Explore food <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></a><?php elseif ($role === 'Store'): ?><a class="btn btn-light fw-bold rounded-3 px-4" style="color:#9d4900" href="catalog.php">View menu catalog <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></a><?php else: ?><a class="btn btn-light fw-bold rounded-3 px-4" style="color:#9d4900" href="dashboard.php?view=orders">Kitchen queue <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></a><?php endif; ?></div><div class="col-md-4 text-center"><i class="<?= e($info['icon']) ?>" style="font-size:clamp(80px,10vw,130px);opacity:.92" aria-hidden="true"></i></div></div></section>
<div class="row g-3 mb-4 dash-account-cards"><div class="col-12 col-md-6 col-xl-4"><article class="dash-card"><div class="d-flex justify-content-between align-items-start"><div><p class="small-muted mb-2">ACCOUNT STATUS</p><h3 class="h4 fw-bold mb-1">Active</h3><p class="small-muted mb-0">Your account is signed in.</p></div><div class="dash-metric-icon"><i class="bi bi-shield-check" aria-hidden="true"></i></div></div></article></div><div class="col-12 col-md-6 col-xl-4"><article class="dash-card"><div class="d-flex justify-content-between align-items-start"><div><p class="small-muted mb-2">ACCOUNT ROLE</p><h3 class="h4 fw-bold mb-1"><?= e($role) ?></h3><p class="small-muted mb-0">Workspace access type</p></div><div class="dash-metric-icon"><i class="<?= e($info['icon']) ?>" aria-hidden="true"></i></div></div></article></div><div class="col-12 col-md-6 col-xl-4"><article class="dash-card"><div class="d-flex justify-content-between align-items-start"><div><p class="small-muted mb-2">SIGN-IN METHOD</p><h3 class="h4 fw-bold mb-1"><?= e(ucfirst((string)($user['provider'] ?? 'local'))) ?></h3><p class="small-muted mb-0">Connected authentication</p></div><div class="dash-metric-icon"><i class="bi bi-key" aria-hidden="true"></i></div></div></article></div></div>
<?php endif; ?>

<section class="dash-card<?= $role === 'Store' && $currentView === 'profile' ? ' store-profile-workspace' : '' ?>" id="workspace-content">
<?php include __DIR__ . '/dashboard_workspace.php'; ?>
<?php if ($role === 'Delivery Rider'): ?><script src="delivery_chat.js?v=20261202-chat-order-code"></script><?php endif; ?>
<script src="lianga_area.js?v=20261203-lianga-only"></script>
<?php if ($role === 'Delivery Rider'): ?><script src="delivery_live_location.js?v=20261203-road-routing"></script><?php endif; ?>
<?php if ($role === 'Delivery Rider'): ?><script src="road_route.js?v=20261203-lianga-only"></script><?php endif; ?>
<?php if ($role === 'Delivery Rider'): ?><script src="delivery_camera.js?v=20261203-lianga-only-v3"></script><?php endif; ?>
<?php if ($role === 'Admin'): ?><h3 class="h5 fw-bold mt-5">Recent accounts</h3><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Joined</th></tr></thead><tbody><?php foreach ($accounts as $account): ?><tr><td><?php if ($account['role'] === 'Customer' && !empty($account['customer_id'])): ?><a class="fw-bold" href="dashboard.php?view=customers&amp;customer_id=<?= (int)$account['customer_id'] ?>"><?= e($account['full_name']) ?></a><?php else: ?><?= e($account['full_name']) ?><?php endif; ?></td><td><?= e($account['email']) ?></td><td><?= e($account['role']) ?></td><td><?= e($account['created_at']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<footer class="text-center small-muted mt-4">© 2026 EAT2Go · Good food, good mood.</footer></main></div></div>
<?php if ($role === 'Store' && $currentView === 'profile'): ?>
<script src="store_pin_map.js?v=20261203-lianga-only"></script>
<script>
(() => {
  const nameInput = document.getElementById('store-profile-name');
  const addressInput = document.getElementById('store-profile-address');
  const previewName = document.getElementById('store-preview-name');
  const previewAddress = document.getElementById('store-preview-address');
  const imageUrls = new Map();

  if (nameInput && previewName) {
    nameInput.addEventListener('input', () => {
      previewName.textContent = nameInput.value.trim() || 'Your store name';
    });
  }
  if (addressInput && previewAddress) {
    addressInput.addEventListener('input', () => {
      previewAddress.textContent = addressInput.value.trim() || 'Your store address';
    });
  }

  const bindImagePreview = (inputId, imageIds, placeholderIds, filenameId) => {
    const input = document.getElementById(inputId);
    if (!input) return;
    input.addEventListener('change', () => {
      const file = input.files && input.files[0];
      if (!file) return;

      const previousUrl = imageUrls.get(inputId);
      if (previousUrl) URL.revokeObjectURL(previousUrl);
      const imageUrl = URL.createObjectURL(file);
      imageUrls.set(inputId, imageUrl);
      imageIds.forEach(id => {
        const image = document.getElementById(id);
        if (image) {
          image.src = imageUrl;
          image.hidden = false;
        }
      });
      placeholderIds.forEach(id => {
        const placeholder = document.getElementById(id);
        if (placeholder) placeholder.hidden = true;
      });
      const filename = document.getElementById(filenameId);
      if (filename) filename.textContent = file.name;
    });
  };

  bindImagePreview('store-profile-logo', ['store-profile-logo-preview', 'store-preview-logo'], ['store-profile-logo-placeholder', 'store-preview-logo-placeholder'], 'store-profile-logo-filename');
  bindImagePreview('store-profile-cover', ['store-profile-cover-preview', 'store-preview-cover'], ['store-profile-cover-placeholder'], 'store-profile-cover-filename');
  window.addEventListener('beforeunload', () => imageUrls.forEach(url => URL.revokeObjectURL(url)));
})();
</script>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script></body></html>