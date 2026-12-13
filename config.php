<?php
declare(strict_types=1);

function eat2go_env(string $name, string $default = ''): string {
    $value = getenv($name);
    return $value === false ? $default : $value;
}

$applicationEnvironment = strtolower(trim(eat2go_env('EAT2GO_APP_ENV', 'local')));
$isProduction = in_array($applicationEnvironment, ['production', 'prod'], true);
const REMEMBER_SESSION_LIFETIME_SECONDS = 2592000;

if ($isProduction) {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    error_reporting(E_ALL);
}

ini_set('session.gc_maxlifetime', (string) REMEMBER_SESSION_LIFETIME_SECONDS);
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isProduction
        || eat2go_env('EAT2GO_FORCE_HTTPS') === '1'
        || (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

/*
 * Local XAMPP defaults apply outside production. Set deployment values in the
 * server environment; never publish real OAuth secrets or commit them.
 */
define('DB_HOST', trim(eat2go_env('EAT2GO_DB_HOST', $isProduction ? '' : '127.0.0.1')));
define('DB_NAME', trim(eat2go_env('EAT2GO_DB_NAME', $isProduction ? '' : 'eat2go_db')));
define('DB_USER', eat2go_env('EAT2GO_DB_USER', $isProduction ? '' : 'root'));
define('DB_PASS', eat2go_env('EAT2GO_DB_PASS'));
const RIDER_DELIVERY_BASE_FEE = 5.00;
const RIDER_DELIVERY_RATE_PER_KM = 5.00;
const MINIMUM_PREPARATION_ESTIMATE_MINUTES = 10;
const DEFAULT_PREPARATION_ESTIMATE_MINUTES = 15;
const MAXIMUM_PREPARATION_ESTIMATE_MINUTES = 20;
const DELIVERY_ETA_ROUTE_DISTANCE_FACTOR = 1.3;
const DELIVERY_ETA_AVERAGE_SPEED_KMH = 20.0;
const DELIVERY_ETA_PICKUP_BUFFER_MINUTES = 5;
const DELIVERY_ETA_MINIMUM_MINUTES = 10;
const CUSTOMER_ONLINE_WINDOW_SECONDS = 90;

function eat2go_lianga_geometry(): array {
    static $geometry = null;
    if ($geometry !== null) return $geometry;

    $boundaryPath = __DIR__ . DIRECTORY_SEPARATOR . 'lianga_boundary.geojson';
    $boundaryJson = file_get_contents($boundaryPath);
    if ($boundaryJson === false) {
        throw new RuntimeException('The Lianga municipal boundary could not be loaded.');
    }

    $boundary = json_decode($boundaryJson, true, 512, JSON_THROW_ON_ERROR);
    $geometry = $boundary['features'][0]['geometry'] ?? null;
    if (!is_array($geometry)
        || !in_array($geometry['type'] ?? null, ['Polygon', 'MultiPolygon'], true)
        || !is_array($geometry['coordinates'] ?? null)) {
        throw new RuntimeException('The Lianga municipal boundary data is invalid.');
    }
    return $geometry;
}

function eat2go_point_in_ring(float $longitude, float $latitude, array $ring): bool {
    $inside = false;
    $vertexCount = count($ring);
    for ($index = 0, $previousIndex = $vertexCount - 1; $index < $vertexCount; $previousIndex = $index++) {
        $current = $ring[$index] ?? null;
        $previous = $ring[$previousIndex] ?? null;
        if (!is_array($current) || !is_array($previous)
            || !isset($current[0], $current[1], $previous[0], $previous[1])) {
            continue;
        }

        $currentLongitude = (float)$current[0];
        $currentLatitude = (float)$current[1];
        $previousLongitude = (float)$previous[0];
        $previousLatitude = (float)$previous[1];
        $crossProduct = ($longitude - $previousLongitude) * ($currentLatitude - $previousLatitude)
            - ($latitude - $previousLatitude) * ($currentLongitude - $previousLongitude);
        if (abs($crossProduct) <= 1.0e-10
            && $longitude >= min($previousLongitude, $currentLongitude) - 1.0e-10
            && $longitude <= max($previousLongitude, $currentLongitude) + 1.0e-10
            && $latitude >= min($previousLatitude, $currentLatitude) - 1.0e-10
            && $latitude <= max($previousLatitude, $currentLatitude) + 1.0e-10) {
            return true;
        }

        if (($currentLatitude > $latitude) !== ($previousLatitude > $latitude)) {
            $crossingLongitude = ($previousLongitude - $currentLongitude)
                * ($latitude - $currentLatitude)
                / ($previousLatitude - $currentLatitude)
                + $currentLongitude;
            if ($longitude < $crossingLongitude) $inside = !$inside;
        }
    }
    return $inside;
}

function eat2go_point_in_lianga(float $latitude, float $longitude): bool {
    if (!is_finite($latitude) || !is_finite($longitude)
        || $latitude < -90 || $latitude > 90
        || $longitude < -180 || $longitude > 180) {
        return false;
    }

    $geometry = eat2go_lianga_geometry();
    $polygons = $geometry['type'] === 'Polygon'
        ? [$geometry['coordinates']]
        : $geometry['coordinates'];
    foreach ($polygons as $polygon) {
        if (!is_array($polygon) || !isset($polygon[0])
            || !eat2go_point_in_ring($longitude, $latitude, $polygon[0])) {
            continue;
        }
        $insideHole = false;
        foreach (array_slice($polygon, 1) as $hole) {
            if (eat2go_point_in_ring($longitude, $latitude, $hole)) {
                $insideHole = true;
                break;
            }
        }
        if (!$insideHole) return true;
    }
    return false;
}

define('APP_BASE_URL', rtrim(trim(eat2go_env(
    'EAT2GO_APP_BASE_URL',
    $isProduction ? '' : 'http://localhost/EAT2Go'
)), '/'));

define('GOOGLE_CLIENT_ID', eat2go_env('EAT2GO_GOOGLE_CLIENT_ID'));
define('GOOGLE_CLIENT_SECRET', eat2go_env('EAT2GO_GOOGLE_CLIENT_SECRET'));
define('FACEBOOK_APP_ID', eat2go_env('EAT2GO_FACEBOOK_APP_ID'));
define('FACEBOOK_APP_SECRET', eat2go_env('EAT2GO_FACEBOOK_APP_SECRET'));
define('EAT2GO_AUTO_MIGRATE', eat2go_env('EAT2GO_AUTO_MIGRATE', $isProduction ? '0' : '1') === '1');

if ($isProduction) {
    $requiredProductionSettings = [
        'EAT2GO_DB_HOST' => DB_HOST,
        'EAT2GO_DB_NAME' => DB_NAME,
        'EAT2GO_DB_USER' => DB_USER,
        'EAT2GO_DB_PASS' => DB_PASS,
        'EAT2GO_APP_BASE_URL' => APP_BASE_URL,
    ];
    $missingProductionSettings = [];
    foreach ($requiredProductionSettings as $name => $value) {
        if ($value === '') $missingProductionSettings[] = $name;
    }
    if ($missingProductionSettings !== []) {
        throw new RuntimeException(
            'Production configuration is incomplete. Set: ' . implode(', ', $missingProductionSettings) . '.'
        );
    }
    if (strtolower(DB_USER) === 'root') {
        throw new RuntimeException('Production must use a dedicated database account, not root.');
    }
    if (strtolower((string)parse_url(APP_BASE_URL, PHP_URL_SCHEME)) !== 'https') {
        throw new RuntimeException('Production EAT2GO_APP_BASE_URL must use HTTPS.');
    }
}

function generate_order_code(): string {
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($index = 0; $index < 6; $index++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $code;
}

function generate_store_order_code(PDO $pdo, int $restaurantId): string {
    if ($restaurantId < 1 || !$pdo->inTransaction()) {
        throw new InvalidArgumentException('Order codes require an active checkout transaction and a valid store.');
    }

    $storeLock = $pdo->prepare('SELECT restaurant_id FROM restaurant WHERE restaurant_id=:restaurant_id FOR UPDATE');
    $storeLock->execute(['restaurant_id' => $restaurantId]);
    if (!$storeLock->fetchColumn()) {
        throw new RuntimeException('The store could not be verified while generating the order code.');
    }

    $existingCode = $pdo->prepare(
        'SELECT 1 FROM orders WHERE order_store_id=:restaurant_id AND order_code=:order_code LIMIT 1 FOR UPDATE'
    );
    for ($attempt = 0; $attempt < 100; $attempt++) {
        $code = generate_order_code();
        $existingCode->execute(['restaurant_id' => $restaurantId, 'order_code' => $code]);
        if (!$existingCode->fetchColumn()) return $code;
    }
    throw new RuntimeException('A unique order code could not be generated. Please try again.');
}

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    static $migrated = false;
    if (!$migrated && EAT2GO_AUTO_MIGRATE) {
        $migrated = true;
        if (!$pdo->query("SHOW COLUMNS FROM restaurant LIKE 'admin_approved'")->fetch()) {
            $pdo->exec("ALTER TABLE restaurant ADD COLUMN admin_approved TINYINT(1) NOT NULL DEFAULT 1");
        }
        if (!$pdo->query("SHOW COLUMNS FROM rider LIKE 'admin_approved'")->fetch()) {
            $pdo->exec("ALTER TABLE rider ADD COLUMN admin_approved TINYINT(1) NOT NULL DEFAULT 1");
        }
        if (!$pdo->query("SHOW COLUMNS FROM product LIKE 'stock_quantity'")->fetch()) {
            $pdo->exec('ALTER TABLE product ADD COLUMN stock_quantity INT UNSIGNED NULL DEFAULT NULL');
        }
        if (!$pdo->query("SHOW COLUMNS FROM customer LIKE 'profile_picture'")->fetch()) {
            $pdo->exec('ALTER TABLE customer ADD COLUMN profile_picture VARCHAR(255) NULL');
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS carts (
                cart_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                customer_id INT UNSIGNED NOT NULL UNIQUE,
                restaurant_id INT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_cart_customer FOREIGN KEY (customer_id) REFERENCES customer(customer_id) ON DELETE CASCADE,
                CONSTRAINT fk_cart_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurant(restaurant_id) ON DELETE SET NULL
            ) ENGINE=InnoDB'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS cart_items (
                cart_item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                cart_id INT UNSIGNED NOT NULL,
                product_id INT UNSIGNED NOT NULL,
                quantity SMALLINT UNSIGNED NOT NULL,
                UNIQUE KEY unique_cart_product (cart_id, product_id),
                CONSTRAINT fk_cart_item_cart FOREIGN KEY (cart_id) REFERENCES carts(cart_id) ON DELETE CASCADE,
                CONSTRAINT fk_cart_item_product FOREIGN KEY (product_id) REFERENCES product(product_id) ON DELETE RESTRICT
            ) ENGINE=InnoDB'
        );
        $proofImageColumn = $pdo->query("SHOW COLUMNS FROM delivery LIKE 'proof_image'")->fetch();
        if (!$proofImageColumn) {
            $pdo->exec('ALTER TABLE delivery ADD COLUMN proof_image VARCHAR(255) NULL AFTER actual_time');
        }
        $storeCoverImageColumn = $pdo->query("SHOW COLUMNS FROM restaurant LIKE 'cover_image'")->fetch();
        if (!$storeCoverImageColumn) {
            $pdo->exec('ALTER TABLE restaurant ADD COLUMN cover_image VARCHAR(255) NULL AFTER logo');
        }
        $restaurantColumns = $pdo->query('SHOW COLUMNS FROM restaurant')->fetchAll(PDO::FETCH_COLUMN, 0);
        $restaurantColumnsToEnsure = [
            'restaurant_latitude' => 'DECIMAL(10,7) NULL AFTER address',
            'restaurant_longitude' => 'DECIMAL(10,7) NULL AFTER restaurant_latitude',
        ];
        foreach ($restaurantColumnsToEnsure as $column => $definition) {
            if (!in_array($column, $restaurantColumns, true)) {
                $pdo->exec('ALTER TABLE restaurant ADD COLUMN ' . $column . ' ' . $definition);
                $restaurantColumns[] = $column;
            }
        }
        $deliveryColumns = $pdo->query('SHOW COLUMNS FROM delivery')->fetchAll(PDO::FETCH_COLUMN, 0);
        $deliveryColumnsToEnsure = [
            'customer_latitude' => 'DECIMAL(10,7) NULL AFTER delivery_address',
            'customer_longitude' => 'DECIMAL(10,7) NULL AFTER customer_latitude',
            'rider_latitude' => 'DECIMAL(10,7) NULL AFTER customer_longitude',
            'rider_longitude' => 'DECIMAL(10,7) NULL AFTER rider_latitude',
            'rider_location_accuracy' => 'DECIMAL(8,2) NULL AFTER rider_longitude',
            'rider_location_updated_at' => 'DATETIME NULL AFTER rider_location_accuracy',
            'distance_km' => 'DECIMAL(8,2) NULL AFTER proof_image',
            'rider_earning' => 'DECIMAL(10,2) NULL AFTER distance_km',
            'distance_method' => 'VARCHAR(20) NULL AFTER rider_earning',
        ];
        foreach ($deliveryColumnsToEnsure as $column => $definition) {
            if (!in_array($column, $deliveryColumns, true)) {
                $pdo->exec('ALTER TABLE delivery ADD COLUMN ' . $column . ' ' . $definition);
                $deliveryColumns[] = $column;
            }
        }
        $orderCodeColumn = $pdo->query("SHOW COLUMNS FROM orders LIKE 'order_code'")->fetch();
        $orderCodeNeedsBackfill = false;
        if (!$orderCodeColumn) {
            $pdo->exec('ALTER TABLE orders ADD COLUMN order_code CHAR(6) NULL AFTER order_id');
            $orderCodeColumn = ['Null' => 'YES', 'Type' => 'char(6)'];
            $orderCodeNeedsBackfill = true;
        }
        $orderStoreColumn = $pdo->query("SHOW COLUMNS FROM orders LIKE 'order_store_id'")->fetch();
        if (!$orderStoreColumn) {
            $pdo->exec('ALTER TABLE orders ADD COLUMN order_store_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER order_code');
            $orderCodeNeedsBackfill = true;
        }
        $globalOrderCodeIndex = $pdo->query("SHOW INDEX FROM orders WHERE Key_name='uq_orders_order_code'")->fetch();
        if (($orderCodeColumn['Type'] ?? '') !== 'char(6)'
            || ($orderCodeColumn['Null'] ?? 'YES') === 'YES'
            || $globalOrderCodeIndex
            || $orderCodeNeedsBackfill) {
            $ordersMissingCodes = $pdo->query(
                "SELECT o.order_id,
                        CASE WHEN COUNT(DISTINCT p.restaurant_id)=1 THEN MIN(p.restaurant_id) ELSE 0 END AS order_store_id
                 FROM orders o
                 LEFT JOIN order_item oi ON oi.order_id=o.order_id
                 LEFT JOIN product p ON p.product_id=oi.product_id
                 GROUP BY o.order_id"
            )->fetchAll();
            $existingOrderCode = $pdo->prepare('SELECT 1 FROM orders WHERE order_code=:order_code LIMIT 1 FOR UPDATE');
            $saveOrderCode = $pdo->prepare('UPDATE orders SET order_code=:order_code,order_store_id=:order_store_id WHERE order_id=:order_id');
            foreach ($ordersMissingCodes as $missingOrder) {
                $orderCode = null;
                for ($attempt = 0; $attempt < 100; $attempt++) {
                    $candidate = generate_order_code();
                    $existingOrderCode->execute(['order_code' => $candidate]);
                    if (!$existingOrderCode->fetchColumn()) {
                        $orderCode = $candidate;
                        break;
                    }
                }
                if ($orderCode === null) {
                    throw new RuntimeException('Could not generate a unique code while migrating existing orders.');
                }
                $saveOrderCode->execute([
                    'order_code' => $orderCode,
                    'order_store_id' => (int)$missingOrder['order_store_id'],
                    'order_id' => (int)$missingOrder['order_id'],
                ]);
            }
            $pdo->exec('ALTER TABLE orders MODIFY COLUMN order_code CHAR(6) NOT NULL');
        }
        if ($globalOrderCodeIndex) {
            $pdo->exec('ALTER TABLE orders DROP INDEX uq_orders_order_code');
        }
        $storeOrderCodeIndex = $pdo->query("SHOW INDEX FROM orders WHERE Key_name='uq_orders_store_code'")->fetch();
        if (!$storeOrderCodeIndex) {
            $pdo->exec('ALTER TABLE orders ADD UNIQUE KEY uq_orders_store_code (order_store_id,order_code)');
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS store_ingredient (
                ingredient_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                restaurant_id INT UNSIGNED NOT NULL,
                ingredient_name VARCHAR(120) NOT NULL,
                unit VARCHAR(20) NOT NULL,
                stock_quantity DECIMAL(12,3) NOT NULL DEFAULT 0.000,
                reorder_level DECIMAL(12,3) NOT NULL DEFAULT 0.000,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY unique_store_ingredient (restaurant_id, ingredient_name),
                INDEX idx_store_ingredient_stock (restaurant_id, stock_quantity),
                CONSTRAINT fk_store_ingredient_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurant(restaurant_id) ON DELETE CASCADE
            ) ENGINE=InnoDB'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS store_ingredient_movement (
                movement_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                ingredient_id INT UNSIGNED NOT NULL,
                quantity_change DECIMAL(12,3) NOT NULL,
                reason VARCHAR(160) NULL,
                created_by INT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_ingredient_movement_date (ingredient_id, created_at),
                CONSTRAINT fk_ingredient_movement_ingredient FOREIGN KEY (ingredient_id) REFERENCES store_ingredient(ingredient_id) ON DELETE CASCADE,
                CONSTRAINT fk_ingredient_movement_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS restaurant_review (
                review_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                restaurant_id INT UNSIGNED NOT NULL,
                customer_id INT UNSIGNED NOT NULL,
                rating TINYINT UNSIGNED NOT NULL,
                review_text VARCHAR(1000) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY unique_restaurant_customer_review (restaurant_id, customer_id),
                INDEX idx_restaurant_review_date (restaurant_id, created_at),
                CONSTRAINT fk_review_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurant(restaurant_id) ON DELETE CASCADE,
                CONSTRAINT fk_review_customer FOREIGN KEY (customer_id) REFERENCES customer(customer_id) ON DELETE CASCADE,
                CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5)
            ) ENGINE=InnoDB'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS delivery_message (
                message_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                delivery_id INT UNSIGNED NOT NULL,
                sender_user_id INT UNSIGNED NOT NULL,
                message_text VARCHAR(1000) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_delivery_message_thread (delivery_id, message_id),
                CONSTRAINT fk_delivery_message_delivery FOREIGN KEY (delivery_id) REFERENCES delivery(delivery_id) ON DELETE CASCADE,
                CONSTRAINT fk_delivery_message_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS customer_notification (
                notification_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                order_id INT UNSIGNED NULL,
                event_key VARCHAR(80) NOT NULL,
                notification_type ENUM(\'welcome\',\'order_preparing\',\'order_ready\',\'order_on_the_way\',\'order_delivered\',\'order_picked_up\') NOT NULL,
                title VARCHAR(120) NOT NULL,
                message VARCHAR(255) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                read_at DATETIME NULL,
                UNIQUE KEY uq_customer_notification_event (user_id,event_key),
                INDEX idx_customer_notification_inbox (user_id,read_at,created_at),
                CONSTRAINT fk_customer_notification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                CONSTRAINT fk_customer_notification_order FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE
            ) ENGINE=InnoDB'
        );
        $notificationTypeColumn = $pdo->query("SHOW COLUMNS FROM customer_notification LIKE 'notification_type'")->fetch();
        $notificationType = "enum('welcome','order_preparing','order_ready','order_on_the_way','order_delivered','order_picked_up')";
        if ($notificationTypeColumn && strtolower((string)$notificationTypeColumn['Type']) !== $notificationType) {
            $pdo->exec(
                "ALTER TABLE customer_notification
                 MODIFY notification_type ENUM('welcome','order_preparing','order_ready','order_on_the_way','order_delivered','order_picked_up') NOT NULL"
            );
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS password_resets (
                user_id INT UNSIGNED NOT NULL PRIMARY KEY,
                token_hash CHAR(64) NOT NULL UNIQUE,
                expires_at DATETIME NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_password_resets_expiry (expires_at),
                CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS customer_presence (
                user_id INT UNSIGNED NOT NULL PRIMARY KEY,
                last_seen_at DATETIME NOT NULL,
                INDEX idx_customer_presence_last_seen (last_seen_at),
                CONSTRAINT fk_customer_presence_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB'
        );
    }

    return $pdo;
}

function create_customer_welcome_notification(PDO $pdo, int $userId): void {
    if ($userId < 1) {
        throw new InvalidArgumentException('A valid customer account is required for a welcome notification.');
    }

    $statement = $pdo->prepare(
        "INSERT INTO customer_notification
            (user_id,event_key,notification_type,title,message)
         VALUES (:user_id,'welcome','welcome','Welcome to EAT2Go!','Browse your favorite foods and enjoy a taste of childhood.')
         ON DUPLICATE KEY UPDATE notification_id=notification_id"
    );
    $statement->execute(['user_id' => $userId]);
}

function create_customer_order_status_notification(PDO $pdo, int $orderId, string $status): void {
    if ($orderId < 1) {
        throw new InvalidArgumentException('A valid order is required for a status notification.');
    }

    $notificationTypes = [
        'Preparing' => 'order_preparing',
        'Ready for Pickup' => 'order_ready',
        'Out for Delivery' => 'order_on_the_way',
        'Delivered' => 'order_delivered',
        'Picked Up' => 'order_picked_up',
    ];
    if (!isset($notificationTypes[$status])) {
        throw new InvalidArgumentException('This order status does not have a customer notification.');
    }

    $orderQuery = $pdo->prepare(
        'SELECT c.user_id,o.order_code,o.fulfillment_type,o.total_amount,
                LEFT(COALESCE(NULLIF(r.restaurant_name,\'\'),\'your store\'),60) AS restaurant_name,
                pay.payment_method,pay.amount AS payment_amount,pay.payment_status
         FROM orders o
         JOIN customer c ON c.customer_id=o.customer_id
         LEFT JOIN restaurant r ON r.restaurant_id=o.order_store_id
         LEFT JOIN payment pay ON pay.payment_id=(
             SELECT latest_payment.payment_id
             FROM payment latest_payment
             WHERE latest_payment.order_id=o.order_id
             ORDER BY latest_payment.payment_id DESC
             LIMIT 1
         )
         WHERE o.order_id=:order_id
         LIMIT 1'
    );
    $orderQuery->execute(['order_id' => $orderId]);
    $order = $orderQuery->fetch();
    if (!$order || (int)($order['user_id'] ?? 0) < 1) {
        return;
    }

    $orderLabel = 'Order #' . trim((string)$order['order_code']);
    $restaurantName = (string)$order['restaurant_name'];
    $title = '';
    $message = '';
    switch ($status) {
        case 'Preparing':
            $title = 'Your order is being prepared';
            $message = $orderLabel . ' from ' . $restaurantName . ' is now being prepared.';
            break;
        case 'Ready for Pickup':
            $title = 'Your order is ready';
            $message = $orderLabel . (
                $order['fulfillment_type'] === 'Delivery'
                    ? ' from ' . $restaurantName . ' is prepared and waiting for a rider.'
                    : ' from ' . $restaurantName . ' is ready for pickup.'
            );
            break;
        case 'Out for Delivery':
            $title = 'Your order is on the way';
            $amount = number_format((float)($order['payment_amount'] ?? $order['total_amount']), 2, '.', ',');
            $paymentAmount = '₱' . $amount;
            $paymentMethod = trim((string)($order['payment_method'] ?? ''));
            $paymentStatus = (string)($order['payment_status'] ?? 'Pending');
            $message = $orderLabel . ' from ' . $restaurantName . ' is on the way.';
            if ($paymentStatus === 'Paid') {
                $message .= ' Payment of ' . $paymentAmount . (
                    $paymentMethod !== '' ? ' via ' . $paymentMethod : ''
                ) . ' is already marked paid.';
            } elseif ($paymentStatus === 'Failed') {
                $message .= ' Payment is marked failed; contact the store about ' . $paymentAmount . (
                    $paymentMethod !== '' ? ' via ' . $paymentMethod : ''
                ) . '.';
            } elseif ($paymentMethod === 'Cash on Delivery') {
                $message .= ' Please prepare ' . $paymentAmount . ' for cash on delivery.';
            } else {
                $message .= ' Payment due: ' . $paymentAmount . (
                    $paymentMethod !== '' ? ' via ' . $paymentMethod : ''
                ) . '.';
            }
            break;
        case 'Delivered':
            $title = 'Your order was delivered';
            $message = $orderLabel . ' from ' . $restaurantName . ' has been delivered.';
            break;
        case 'Picked Up':
            $title = 'Your order was picked up';
            $message = $orderLabel . ' from ' . $restaurantName . ' has been picked up.';
            break;
    }

    $eventKeys = [
        'Preparing' => 'order-preparing:',
        'Ready for Pickup' => 'order-ready:',
        'Out for Delivery' => 'order-on-the-way:',
        'Delivered' => 'order-delivered:',
        'Picked Up' => 'order-picked-up:',
    ];
    $insertNotification = $pdo->prepare(
        'INSERT INTO customer_notification
            (user_id,order_id,event_key,notification_type,title,message)
         VALUES (:user_id,:order_id,:event_key,:notification_type,:title,:message)
         ON DUPLICATE KEY UPDATE notification_id=notification_id'
    );
    $insertNotification->execute([
        'user_id' => (int)$order['user_id'],
        'order_id' => $orderId,
        'event_key' => $eventKeys[$status] . $orderId,
        'notification_type' => $notificationTypes[$status],
        'title' => $title,
        'message' => $message,
    ]);
}

function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function straight_line_distance_km(float $startLatitude, float $startLongitude, float $endLatitude, float $endLongitude): float {
    $earthRadiusKm = 6371.0088;
    $latitudeDelta = deg2rad($endLatitude - $startLatitude);
    $longitudeDelta = deg2rad($endLongitude - $startLongitude);
    $startLatitudeRadians = deg2rad($startLatitude);
    $endLatitudeRadians = deg2rad($endLatitude);
    $haversine = sin($latitudeDelta / 2) ** 2
        + cos($startLatitudeRadians) * cos($endLatitudeRadians) * sin($longitudeDelta / 2) ** 2;
    $haversine = min(1.0, max(0.0, $haversine));
    return round(2 * $earthRadiusKm * atan2(sqrt($haversine), sqrt(1 - $haversine)), 2);
}

function estimated_delivery_minutes(float $straightLineDistanceKm): int {
    $estimatedRoadDistanceKm = $straightLineDistanceKm * DELIVERY_ETA_ROUTE_DISTANCE_FACTOR;
    return max(
        DELIVERY_ETA_MINIMUM_MINUTES,
        (int) ceil(DELIVERY_ETA_PICKUP_BUFFER_MINUTES
            + ($estimatedRoadDistanceKm / DELIVERY_ETA_AVERAGE_SPEED_KMH * 60))
    );
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): bool {
    return isset($_POST['csrf_token'], $_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], (string) $_POST['csrf_token']);
}

function current_user(): ?array {
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

function store_account_is_approved(PDO $pdo, int $userId): bool {
    if ($userId < 1) return false;
    $statement = $pdo->prepare('SELECT admin_approved FROM restaurant WHERE owner_user_id=:user_id LIMIT 1');
    $statement->execute(['user_id' => $userId]);
    $approval = $statement->fetchColumn();
    return $approval !== false && ($approval === null || (int)$approval === 1);
}

function require_login(): void {
    if (!current_user()) {
        header('Location: login.php');
        exit;
    }
}

function safe_return_to(?string $value): ?string {
    return $value === 'index.html?launch=1#store-dashboard' ? $value : null;
}

function is_local_request(): bool {
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true);
}

function set_remember_session_cookie(bool $remember): void {
    $params = session_get_cookie_params();
    setcookie(session_name(), session_id(), [
        'expires' => $remember ? time() + REMEMBER_SESSION_LIFETIME_SECONDS : 0,
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);
}

/** Keep ERD role tables linked to the central authentication account. */
function sync_role_profile(array $user): void {
    if (empty($user['id']) || empty($user['role'])) return;
    $pdo = db();
    $id = (int)$user['id'];
    $name = (string)($user['full_name'] ?? 'EAT2Go User');
    $email = (string)($user['email'] ?? '');
    $role = (string)$user['role'];
    if ($role === 'Customer') {
        $q = $pdo->prepare('INSERT INTO customer (user_id,name,email,password) VALUES (:id,:name,:email,:password) ON DUPLICATE KEY UPDATE name=VALUES(name), email=VALUES(email)');
        $q->execute(['id'=>$id,'name'=>$name,'email'=>$email,'password'=>null]);
    } elseif ($role === 'Delivery Rider') {
        $q = $pdo->prepare('INSERT INTO rider (user_id,name) VALUES (:id,:name) ON DUPLICATE KEY UPDATE name=VALUES(name)');
        $q->execute(['id'=>$id,'name'=>$name]);
    } elseif (in_array($role, ['Staff','Store','Admin'], true)) {
        $q = $pdo->prepare('INSERT INTO admin (user_id,name,email,role) VALUES (:id,:name,:email,:role) ON DUPLICATE KEY UPDATE name=VALUES(name), email=VALUES(email), role=VALUES(role)');
        $q->execute(['id'=>$id,'name'=>$name,'email'=>$email,'role'=>$role]);
        if (in_array($role, ['Store', 'Staff'], true)) {
            $check = $pdo->prepare('SELECT restaurant_id, restaurant_name FROM restaurant WHERE owner_user_id = :id LIMIT 1');
            $check->execute(['id' => $id]);
            $existing = $check->fetch();

            $customStoreName = trim((string)($user['store_name'] ?? ($_POST['store_name'] ?? '')));
            $storeAddress = trim((string)($user['store_address'] ?? ''));
            if ($existing) {
                if ($customStoreName !== '' && $existing['restaurant_name'] !== $customStoreName) {
                    $up = $pdo->prepare('UPDATE restaurant SET restaurant_name = :sname WHERE restaurant_id = :rid');
                    $up->execute(['sname' => $customStoreName, 'rid' => $existing['restaurant_id']]);
                }
            } else {
                if ($customStoreName === '') {
                    $customStoreName = trim($name) !== '' ? (preg_match('/kitchen|store|cafe|shop|bar|bakery|restaurant|eatery|diner/i', $name) ? trim($name) : trim($name) . "'s Kitchen") : 'EAT2Go Kitchen';
                }
                $unassigned = $pdo->prepare('SELECT restaurant_id FROM restaurant WHERE owner_user_id IS NULL LIMIT 1');
                $unassigned->execute();
                $unassignedId = $unassigned->fetchColumn();
                if ($unassignedId) {
                    if ($storeAddress !== '') {
                        $assign = $pdo->prepare('UPDATE restaurant SET owner_user_id = :id, restaurant_name = :sname, address = :address WHERE restaurant_id = :rid');
                        $assign->execute(['id' => $id, 'sname' => $customStoreName, 'address' => $storeAddress, 'rid' => $unassignedId]);
                    } else {
                        $assign = $pdo->prepare('UPDATE restaurant SET owner_user_id = :id, restaurant_name = :sname WHERE restaurant_id = :rid');
                        $assign->execute(['id' => $id, 'sname' => $customStoreName, 'rid' => $unassignedId]);
                    }
                } else {
                    $createStore = $pdo->prepare(
                        'INSERT INTO restaurant (owner_user_id, restaurant_name, address, status, description)
                         VALUES (:id, :store_name, :address, \'Open\', \'Freshly prepared local favorites.\')'
                    );
                    $createStore->execute([
                        'id' => $id,
                        'store_name' => $customStoreName,
                        'address' => $storeAddress !== '' ? $storeAddress : 'Lianga, Surigao del Sur',
                    ]);
                    $newRestaurantId = (int)$pdo->lastInsertId();

                    $insertProduct = $pdo->prepare(
                        'INSERT INTO product (restaurant_id, category_id, name, description, price, status)
                         VALUES (:rid, :cid, :pname, :pdesc, :price, \'Available\')'
                    );
                    $insertProduct->execute([
                        'rid' => $newRestaurantId,
                        'cid' => 1,
                        'pname' => $customStoreName . ' Special Combo',
                        'pdesc' => 'Delicious signature meal freshly prepared.',
                        'price' => 119.00
                    ]);
                    $insertProduct->execute([
                        'rid' => $newRestaurantId,
                        'cid' => 3,
                        'pname' => $customStoreName . ' Refreshing Drink',
                        'pdesc' => 'Chilled house drink.',
                        'price' => 59.00
                    ]);
                }
            }
        }
    }
}
