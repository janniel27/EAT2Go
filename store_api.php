<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function store_json(array $payload, int $status = 200): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function store_customer(): ?array {
    $user = current_user();
    if (!$user || ($user['role'] ?? '') !== 'Customer') return null;

    $account = db()->prepare(
        "SELECT id,full_name,email,role FROM users WHERE id=:id AND role='Customer' LIMIT 1"
    );
    $account->execute(['id' => (int)($user['id'] ?? 0)]);
    $user = $account->fetch();
    if (!$user) {
        unset($_SESSION['user']);
        return null;
    }

    sync_role_profile($user);
    return $user;
}

function store_login_url(): string {
    $returnTo = 'index.html?launch=1#store-dashboard';
    return 'login.php?role=Customer&return_to=' . rawurlencode($returnTo);
}

function store_product(int $id): ?array {
    $statement = db()->prepare(
        "SELECT p.product_id,p.restaurant_id,p.name,p.description,p.price,p.image,p.status,p.stock_quantity,
                c.category_name,r.restaurant_name
         FROM product p
         JOIN category c ON c.category_id=p.category_id
         JOIN restaurant r ON r.restaurant_id=p.restaurant_id
         WHERE p.product_id=:id AND p.status='Available' AND r.status='Open'
           AND (r.admin_approved IS NULL OR r.admin_approved=1)
           AND (p.stock_quantity IS NULL OR p.stock_quantity > 0)
         LIMIT 1"
    );
    $statement->execute(['id' => $id]);
    $product = $statement->fetch();
    return $product ?: null;
}

function store_customer_id(array $user): int {
    $statement = db()->prepare('SELECT customer_id FROM customer WHERE user_id=:user_id LIMIT 1');
    $statement->execute(['user_id' => (int)$user['id']]);
    return (int)$statement->fetchColumn();
}

function store_customer_notification_response(int $userId): array {
    $statement = db()->prepare(
        'SELECT notification_id,notification_type,title,message,order_id,created_at,read_at
         FROM customer_notification
         WHERE user_id=:user_id
         ORDER BY created_at DESC,notification_id DESC
         LIMIT 30'
    );
    $statement->execute(['user_id' => $userId]);
    $notifications = $statement->fetchAll();

    $unreadStatement = db()->prepare(
        'SELECT COUNT(*) FROM customer_notification WHERE user_id=:user_id AND read_at IS NULL'
    );
    $unreadStatement->execute(['user_id' => $userId]);

    return [
        'notifications' => $notifications,
        'unread_count' => (int)$unreadStatement->fetchColumn(),
    ];
}

function store_review_summary(int $restaurantId, int $customerId): array {
    $summaryQuery = db()->prepare(
        'SELECT COUNT(*) AS review_count,COALESCE(AVG(rating),0) AS average_rating
         FROM restaurant_review WHERE restaurant_id=:restaurant_id'
    );
    $summaryQuery->execute(['restaurant_id' => $restaurantId]);
    $summary = $summaryQuery->fetch() ?: ['review_count' => 0, 'average_rating' => 0];

    $reviewsQuery = db()->prepare(
        "SELECT COALESCE(NULLIF(SUBSTRING_INDEX(TRIM(c.name),' ',1),''),'Customer') AS reviewer_name,
                rr.rating,rr.review_text,rr.created_at
         FROM restaurant_review rr
         JOIN customer c ON c.customer_id=rr.customer_id
         WHERE rr.restaurant_id=:restaurant_id
         ORDER BY rr.created_at DESC,rr.review_id DESC
         LIMIT 50"
    );
    $reviewsQuery->execute(['restaurant_id' => $restaurantId]);

    $myReview = null;
    $canReview = false;
    if ($customerId > 0) {
        $myReviewQuery = db()->prepare(
            'SELECT rating,review_text,created_at,updated_at
             FROM restaurant_review WHERE restaurant_id=:restaurant_id AND customer_id=:customer_id LIMIT 1'
        );
        $myReviewQuery->execute(['restaurant_id' => $restaurantId, 'customer_id' => $customerId]);
        $myReview = $myReviewQuery->fetch() ?: null;
        $canReview = $myReview !== null;
        if (!$canReview) {
            $completedOrderQuery = db()->prepare(
                "SELECT 1
                 FROM orders o
                 JOIN order_item oi ON oi.order_id=o.order_id
                 JOIN product p ON p.product_id=oi.product_id
                 WHERE o.customer_id=:customer_id
                   AND p.restaurant_id=:restaurant_id
                   AND o.status IN ('Delivered','Picked Up')
                 LIMIT 1"
            );
            $completedOrderQuery->execute(['customer_id' => $customerId, 'restaurant_id' => $restaurantId]);
            $canReview = (bool)$completedOrderQuery->fetchColumn();
        }
    }

    return [
        'average_rating' => round((float)$summary['average_rating'], 1),
        'review_count' => (int)$summary['review_count'],
        'reviews' => $reviewsQuery->fetchAll(),
        'my_review' => $myReview,
        'can_review' => $canReview,
    ];
}

function store_cart_id(int $customerId): int {
    $statement = db()->prepare(
        'INSERT INTO carts (customer_id) VALUES (:customer_id)
         ON DUPLICATE KEY UPDATE cart_id=LAST_INSERT_ID(cart_id)'
    );
    $statement->execute(['customer_id' => $customerId]);
    return (int)db()->lastInsertId();
}

function store_money_cents(string|int|float|null $amount): int {
    $value = (string)($amount ?? '0');
    if (!preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $value, $parts)) {
        throw new RuntimeException('Invalid monetary value returned by the database.');
    }
    return ((int)$parts[1] * 100) + (int)str_pad($parts[2] ?? '', 2, '0');
}

function store_cents_decimal(int $cents): string {
    return intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
}

function store_cart_payload(int $customerId): array {
    $cartId = store_cart_id($customerId);
    $statement = db()->prepare(
        "SELECT ci.quantity,p.product_id,p.restaurant_id,p.name,p.description,p.price,p.image,p.status,p.stock_quantity,
                c.category_name,r.restaurant_name,r.status AS restaurant_status
         FROM cart_items ci
         JOIN product p ON p.product_id=ci.product_id
         JOIN category c ON c.category_id=p.category_id
         JOIN restaurant r ON r.restaurant_id=p.restaurant_id
         WHERE ci.cart_id=:cart_id
         ORDER BY ci.cart_item_id"
    );
    $statement->execute(['cart_id' => $cartId]);
    $items = [];
    foreach ($statement->fetchAll() as $product) {
        $stock = $product['stock_quantity'] === null ? null : (int)$product['stock_quantity'];
        $available = $product['status'] === 'Available'
            && $product['restaurant_status'] === 'Open'
            && ($stock === null || $stock > 0);
        $items[] = [
            'product_id' => (int)$product['product_id'],
            'restaurant_id' => (int)$product['restaurant_id'],
            'name' => (string)$product['name'],
            'description' => (string)($product['description'] ?? ''),
            'price' => (string)$product['price'],
            'image' => (string)($product['image'] ?? ''),
            'category' => (string)$product['category_name'],
            'restaurant' => (string)$product['restaurant_name'],
            'quantity' => (int)$product['quantity'],
            'stock_quantity' => $stock,
            'available' => $available,
        ];
    }
    return $items;
}

function store_cart_summary(array $items, string $fulfillment = 'Delivery'): array {
    $quantity = 0;
    $subtotalCents = 0;
    $stores = [];
    foreach ($items as $item) {
        $itemQuantity = (int)$item['quantity'];
        $restaurantId = (int)$item['restaurant_id'];
        $lineCents = store_money_cents((string)$item['price']) * $itemQuantity;
        $quantity += $itemQuantity;
        $subtotalCents += $lineCents;
        if (!isset($stores[$restaurantId])) {
            $stores[$restaurantId] = [
                'restaurant_id' => $restaurantId,
                'restaurant_name' => (string)$item['restaurant'],
                'item_count' => 0,
                'product_count' => 0,
                'subtotal_cents' => 0,
            ];
        }
        $stores[$restaurantId]['item_count'] += $itemQuantity;
        $stores[$restaurantId]['product_count']++;
        $stores[$restaurantId]['subtotal_cents'] += $lineCents;
    }
    $deliveryCents = 0;
    foreach ($stores as &$store) {
        $store['delivery_fee_cents'] = $fulfillment === 'Delivery'
            && $store['subtotal_cents'] < 49900 ? 3500 : 0;
        $deliveryCents += $store['delivery_fee_cents'];
    }
    unset($store);
    return [
        'item_count' => $quantity,
        'product_count' => count($items),
        'store_count' => count($stores),
        'stores' => array_values($stores),
        'subtotal_cents' => $subtotalCents,
        'delivery_fee_cents' => $deliveryCents,
        'service_fee_cents' => 0,
        'discount_cents' => 0,
        'total_cents' => $subtotalCents + $deliveryCents,
    ];
}

function store_cart_response(int $customerId): array {
    $items = store_cart_payload($customerId);
    return [
        'items' => $items,
        'summary' => store_cart_summary($items),
    ];
}

function store_sync_cart_restaurant(PDO $pdo, int $cartId): void {
    $storesQuery = $pdo->prepare(
        'SELECT DISTINCT p.restaurant_id
         FROM cart_items ci
         JOIN product p ON p.product_id=ci.product_id
         WHERE ci.cart_id=:cart_id'
    );
    $storesQuery->execute(['cart_id' => $cartId]);
    $restaurantIds = array_map('intval', $storesQuery->fetchAll(PDO::FETCH_COLUMN));
    $restaurantId = count($restaurantIds) === 1 ? $restaurantIds[0] : null;
    $update = $pdo->prepare('UPDATE carts SET restaurant_id=:restaurant_id WHERE cart_id=:cart_id');
    $update->execute(['restaurant_id' => $restaurantId, 'cart_id' => $cartId]);
}

function store_change_cart(int $customerId, int $productId, int $quantity, bool $increment = false): void {
    if ($productId < 1 || $quantity < 0 || $quantity > 99) {
        throw new InvalidArgumentException('Quantity must be between 0 and 99.');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $cartId = store_cart_id($customerId);
        $cartLock = $pdo->prepare('SELECT cart_id FROM carts WHERE cart_id=:cart_id FOR UPDATE');
        $cartLock->execute(['cart_id' => $cartId]);
        $itemQuery = $pdo->prepare('SELECT quantity FROM cart_items WHERE cart_id=:cart_id AND product_id=:product_id FOR UPDATE');
        $itemQuery->execute(['cart_id' => $cartId, 'product_id' => $productId]);
        $existingQuantity = $itemQuery->fetchColumn();

        if ($increment) {
            $quantity += (int)($existingQuantity ?: 0);
        }
        if ($quantity > 99) {
            throw new InvalidArgumentException('A product quantity cannot exceed 99.');
        }
        if ($quantity === 0) {
            if ($increment) {
                throw new OutOfBoundsException('That cart item could not be found.');
            }
            $delete = $pdo->prepare('DELETE FROM cart_items WHERE cart_id=:cart_id AND product_id=:product_id');
            $delete->execute(['cart_id' => $cartId, 'product_id' => $productId]);
            store_sync_cart_restaurant($pdo, $cartId);
            $pdo->commit();
            return;
        }

        $productQuery = $pdo->prepare(
            "SELECT restaurant_id,status,stock_quantity FROM product WHERE product_id=:product_id FOR UPDATE"
        );
        $productQuery->execute(['product_id' => $productId]);
        $product = $productQuery->fetch();
        $storeQuery = $pdo->prepare('SELECT status FROM restaurant WHERE restaurant_id=:restaurant_id');
        if ($product) {
            $storeQuery->execute(['restaurant_id' => $product['restaurant_id']]);
            $storeStatus = $storeQuery->fetchColumn();
        } else {
            $storeStatus = false;
        }
        if (!$product || $product['status'] !== 'Available' || $storeStatus !== 'Open') {
            throw new DomainException('This product is no longer available.');
        }
        if ($product['stock_quantity'] !== null && $quantity > (int)$product['stock_quantity']) {
            throw new DomainException('Only ' . (int)$product['stock_quantity'] . ' of this product remain in stock.');
        }

        $upsert = $pdo->prepare(
            'INSERT INTO cart_items (cart_id,product_id,quantity) VALUES (:cart_id,:product_id,:quantity)
             ON DUPLICATE KEY UPDATE quantity=VALUES(quantity)'
        );
        $upsert->execute(['cart_id' => $cartId, 'product_id' => $productId, 'quantity' => $quantity]);
        store_sync_cart_restaurant($pdo, $cartId);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

try {
    $action = (string)($_GET['action'] ?? '');
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'store_statuses') {
        $statusStatement = db()->query(
            "SELECT restaurant_id,status
             FROM restaurant
             WHERE status IN ('Open','Closed') AND (admin_approved IS NULL OR admin_approved = 1)
             ORDER BY restaurant_id"
        );
        store_json(['stores' => $statusStatement->fetchAll()]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'catalog') {
        $statement = db()->query(
            "SELECT p.product_id,p.name,p.description,p.price,p.image,p.status,p.stock_quantity,
                    COALESCE(sales.quantity_sold,0) AS quantity_sold,
                    c.category_name,r.restaurant_id,r.restaurant_name
             FROM product p
             JOIN category c ON c.category_id=p.category_id
             JOIN restaurant r ON r.restaurant_id=p.restaurant_id
             LEFT JOIN (
                 SELECT oi.product_id,SUM(oi.quantity) AS quantity_sold
                 FROM order_item oi
                 JOIN orders o ON o.order_id=oi.order_id
                 WHERE o.status IN ('Delivered','Picked Up')
                 GROUP BY oi.product_id
             ) sales ON sales.product_id=p.product_id
             WHERE r.status='Open' AND (r.admin_approved IS NULL OR r.admin_approved = 1)
             ORDER BY c.category_name,p.name"
        );
        $storeStatement = db()->query(
            "SELECT r.restaurant_id,r.restaurant_name,r.address,r.contact_number,r.description,r.logo,r.cover_image,r.status,
                    r.restaurant_latitude,r.restaurant_longitude,
                    COALESCE(popular.completed_orders_30d,0) AS completed_orders_30d,
                    COALESCE(review_summary.average_rating,0) AS average_rating,
                    COALESCE(review_summary.review_count,0) AS review_count,
                    SUM(CASE WHEN p.status='Available' AND (p.stock_quantity IS NULL OR p.stock_quantity > 0) THEN 1 ELSE 0 END) AS available_products
             FROM restaurant r
             LEFT JOIN product p ON p.restaurant_id=r.restaurant_id
             LEFT JOIN (
                 SELECT restaurant_id,AVG(rating) AS average_rating,COUNT(*) AS review_count
                 FROM restaurant_review GROUP BY restaurant_id
             ) review_summary ON review_summary.restaurant_id=r.restaurant_id
             LEFT JOIN (
                 SELECT p.restaurant_id,COUNT(DISTINCT o.order_id) AS completed_orders_30d
                 FROM orders o
                 JOIN order_item oi ON oi.order_id=o.order_id
                 JOIN product p ON p.product_id=oi.product_id
                 WHERE o.status IN ('Delivered','Picked Up')
                   AND o.order_date >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 30 DAY)
                 GROUP BY p.restaurant_id
             ) popular ON popular.restaurant_id=r.restaurant_id
             WHERE r.status IN ('Open','Closed') AND (r.admin_approved IS NULL OR r.admin_approved = 1)
             GROUP BY r.restaurant_id,r.restaurant_name,r.address,r.contact_number,r.description,r.logo,r.cover_image,r.status,
                      r.restaurant_latitude,r.restaurant_longitude,
                      popular.completed_orders_30d,review_summary.average_rating,review_summary.review_count
             ORDER BY CASE WHEN r.status='Open' THEN 0 ELSE 1 END,
                      completed_orders_30d DESC,available_products DESC,r.restaurant_name"
        );
        store_json([
            'products' => $statement->fetchAll(),
            'stores' => $storeStatement->fetchAll(),
            'csrf_token' => csrf_token(),
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'reviews') {
        $restaurantId = filter_var($_GET['restaurant_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$restaurantId || $restaurantId < 1) {
            store_json(['message' => 'Choose a valid store.'], 422);
        }
        $restaurantQuery = db()->prepare('SELECT restaurant_id FROM restaurant WHERE restaurant_id=:restaurant_id LIMIT 1');
        $restaurantQuery->execute(['restaurant_id' => $restaurantId]);
        if (!$restaurantQuery->fetchColumn()) store_json(['message' => 'Store not found.'], 404);
        $user = store_customer();
        $customerId = $user ? store_customer_id($user) : 0;
        store_json(store_review_summary((int)$restaurantId, $customerId));
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'state') {
        $sessionUser = current_user();
        if ($sessionUser && ($sessionUser['role'] ?? '') !== 'Customer') {
            store_json([
                'authenticated' => false,
                'items' => [],
                'csrf_token' => csrf_token(),
                'message' => 'Sign in with a customer account to use the shopping cart.',
            ]);
        }
        $user = store_customer();
        if (!$user) {
            store_json(['authenticated' => false, 'items' => [], 'summary' => store_cart_summary([]), 'csrf_token' => csrf_token()]);
        }

        $pending = $_SESSION['store_pending_add'] ?? null;
        $pendingMessage = '';
        if (is_array($pending)) {
            $id = (int)($pending['product_id'] ?? 0);
            $quantity = max(1, min(99, (int)($pending['quantity'] ?? 1)));
            if ($id > 0 && store_product($id)) {
                try {
                    store_change_cart(store_customer_id($user), $id, $quantity, true);
                    $pendingMessage = 'Product successfully added to your cart!';
                } catch (DomainException|InvalidArgumentException $exception) {
                    $pendingMessage = $exception->getMessage();
                }
            } else {
                $pendingMessage = 'That product is no longer available.';
            }
            unset($_SESSION['store_pending_add']);
        }

        $customerQuery = db()->prepare('SELECT phone,address FROM customer WHERE user_id=:user_id LIMIT 1');
        $customerQuery->execute(['user_id' => (int)$user['id']]);
        $customerDetails = $customerQuery->fetch() ?: [];
        $cart = store_cart_response(store_customer_id($user));
        store_json([
            'authenticated' => true,
            'user' => [
                'id' => (int)$user['id'],
                'full_name' => (string)$user['full_name'],
                'email' => (string)$user['email'],
                'phone' => (string)($customerDetails['phone'] ?? ''),
                'address' => (string)($customerDetails['address'] ?? ''),
            ],
            'items' => $cart['items'],
            'summary' => $cart['summary'],
            'csrf_token' => csrf_token(),
            'message' => $pendingMessage,
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'orders') {
        $sessionUser = current_user();
        if ($sessionUser && ($sessionUser['role'] ?? '') !== 'Customer') {
            store_json(['message' => 'Only customer accounts can view customer orders.'], 403);
        }
        $user = store_customer();
        if (!$user) store_json(['message' => 'Please log in to view your orders.'], 401);
        $statement = db()->prepare(
            "SELECT o.order_id,o.order_code,o.order_date,o.total_amount,o.status,o.delivery_address,o.fulfillment_type,o.estimated_ready_at,
                    d.estimated_time,d.actual_time,d.delivery_status,
                    COALESCE(SUM(oi.quantity),0) AS item_count,
                    GROUP_CONCAT(DISTINCT r.restaurant_name ORDER BY r.restaurant_name SEPARATOR ', ') AS restaurant_name,
                    COUNT(DISTINCT r.restaurant_id) AS restaurant_count,
                    (SELECT GROUP_CONCAT(CONCAT(history_product.name,' × ',history_item.quantity)
                                         ORDER BY history_item.order_item_id SEPARATOR ', ')
                     FROM order_item history_item
                     JOIN product history_product ON history_product.product_id=history_item.product_id
                     WHERE history_item.order_id=o.order_id) AS item_summary,
                    (SELECT payment_method FROM payment WHERE order_id=o.order_id LIMIT 1) AS payment_method,
                    MAX(hidden_order.order_id IS NOT NULL) AS history_hidden
             FROM orders o
             JOIN customer c ON c.customer_id=o.customer_id
             LEFT JOIN customer_order_history_hidden hidden_order
                    ON hidden_order.customer_id=c.customer_id AND hidden_order.order_id=o.order_id
             LEFT JOIN order_item oi ON oi.order_id=o.order_id
             LEFT JOIN product p ON p.product_id=oi.product_id
             LEFT JOIN restaurant r ON r.restaurant_id=p.restaurant_id
             LEFT JOIN delivery d ON d.delivery_id=(
                 SELECT MAX(tracking_delivery.delivery_id)
                 FROM delivery tracking_delivery
                 WHERE tracking_delivery.order_id=o.order_id
             )
             WHERE c.user_id=:user_id
             GROUP BY o.order_id,o.order_code,o.order_date,o.total_amount,o.status,o.delivery_address,
                      o.fulfillment_type,o.estimated_ready_at,d.estimated_time,d.actual_time,d.delivery_status
             ORDER BY o.order_date DESC,o.order_id DESC"
        );
        $statement->execute(['user_id' => (int)$user['id']]);
        store_json(['orders' => $statement->fetchAll()]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'notifications') {
        $sessionUser = current_user();
        if ($sessionUser && ($sessionUser['role'] ?? '') !== 'Customer') {
            store_json(['message' => 'Only customer accounts can view customer notifications.'], 403);
        }
        $user = store_customer();
        if (!$user) store_json(['message' => 'Please log in to view your notifications.'], 401);
        store_json(store_customer_notification_response((int)$user['id']));
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'order_tracking') {
        $sessionUser = current_user();
        if ($sessionUser && ($sessionUser['role'] ?? '') !== 'Customer') {
            store_json(['message' => 'Only customer accounts can track customer orders.'], 403);
        }
        $user = store_customer();
        if (!$user) store_json(['message' => 'Please log in to track your order.'], 401);
        $orderId = filter_var($_GET['order_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$orderId || $orderId < 1) {
            store_json(['message' => 'Choose a valid order code.'], 422);
        }
        $statement = db()->prepare(
            "SELECT o.order_id,o.order_code,o.order_date,o.total_amount,o.status,o.delivery_address,o.fulfillment_type,o.estimated_ready_at,
                    d.delivery_status,d.estimated_time,d.actual_time,d.customer_latitude,d.customer_longitude,
                    CASE WHEN d.rider_id IS NOT NULL AND d.rider_location_updated_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                              AND d.delivery_status IN ('Assigned','Picked Up','In Transit')
                              AND o.status IN ('Ready for Pickup','Out for Delivery')
                         THEN d.rider_latitude ELSE NULL END AS rider_latitude,
                    CASE WHEN d.rider_id IS NOT NULL AND d.rider_location_updated_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                              AND d.delivery_status IN ('Assigned','Picked Up','In Transit')
                              AND o.status IN ('Ready for Pickup','Out for Delivery')
                         THEN d.rider_longitude ELSE NULL END AS rider_longitude,
                    CASE WHEN d.rider_id IS NOT NULL AND d.rider_location_updated_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                              AND d.delivery_status IN ('Assigned','Picked Up','In Transit')
                              AND o.status IN ('Ready for Pickup','Out for Delivery')
                         THEN d.rider_location_accuracy ELSE NULL END AS rider_location_accuracy,
                    CASE WHEN d.rider_id IS NOT NULL AND d.rider_location_updated_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                              AND d.delivery_status IN ('Assigned','Picked Up','In Transit')
                              AND o.status IN ('Ready for Pickup','Out for Delivery')
                         THEN DATE_FORMAT(d.rider_location_updated_at,'%Y-%m-%d %H:%i:%s') ELSE NULL END AS rider_location_updated_at,
                    CASE WHEN d.delivery_status='Delivered' AND d.proof_image IS NOT NULL
                         THEN CONCAT('delivery_proof.php?order_id=',o.order_id) ELSE NULL END AS proof_url,
                    COALESCE(d.rider_id,o.rider_id) AS assigned_rider_id,
                    assigned_rider.name AS rider_name,assigned_rider.phone AS rider_phone,
                    assigned_rider.vehicle_number AS rider_vehicle,
                    (SELECT GROUP_CONCAT(DISTINCT tracking_restaurant.restaurant_name
                                         ORDER BY tracking_restaurant.restaurant_name SEPARATOR ', ')
                     FROM order_item tracking_item
                     JOIN product tracking_product ON tracking_product.product_id=tracking_item.product_id
                     JOIN restaurant tracking_restaurant ON tracking_restaurant.restaurant_id=tracking_product.restaurant_id
                     WHERE tracking_item.order_id=o.order_id) AS restaurant_name,
                    (SELECT GROUP_CONCAT(DISTINCT tracking_restaurant.address
                                         ORDER BY tracking_restaurant.address SEPARATOR '; ')
                     FROM order_item tracking_item
                     JOIN product tracking_product ON tracking_product.product_id=tracking_item.product_id
                     JOIN restaurant tracking_restaurant ON tracking_restaurant.restaurant_id=tracking_product.restaurant_id
                     WHERE tracking_item.order_id=o.order_id) AS restaurant_address,
                    (SELECT pin_restaurant.restaurant_latitude
                     FROM order_item pin_item
                     JOIN product pin_product ON pin_product.product_id=pin_item.product_id
                     JOIN restaurant pin_restaurant ON pin_restaurant.restaurant_id=pin_product.restaurant_id
                     WHERE pin_item.order_id=o.order_id
                     ORDER BY pin_item.order_item_id LIMIT 1) AS restaurant_latitude,
                    (SELECT pin_restaurant.restaurant_longitude
                     FROM order_item pin_item
                     JOIN product pin_product ON pin_product.product_id=pin_item.product_id
                     JOIN restaurant pin_restaurant ON pin_restaurant.restaurant_id=pin_product.restaurant_id
                     WHERE pin_item.order_id=o.order_id
                     ORDER BY pin_item.order_item_id LIMIT 1) AS restaurant_longitude
             FROM orders o
             JOIN customer c ON c.customer_id=o.customer_id
             LEFT JOIN delivery d ON d.delivery_id=(
                 SELECT MAX(tracking_delivery.delivery_id)
                 FROM delivery tracking_delivery
                 WHERE tracking_delivery.order_id=o.order_id
             )
             LEFT JOIN rider assigned_rider ON assigned_rider.rider_id=COALESCE(d.rider_id,o.rider_id)
             WHERE c.user_id=:user_id AND o.order_id=:order_id
             LIMIT 1"
        );
        $statement->execute(['user_id' => (int)$user['id'], 'order_id' => $orderId]);
        $order = $statement->fetch();
        if (!$order) store_json(['message' => 'Order not found.'], 404);
        store_json(['order' => $order]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'complaints') {
        $user = store_customer();
        if (!$user) store_json(['message' => 'Please log in to view your complaints.', 'login_url' => store_login_url()], 401);
        $statement = db()->prepare(
            'SELECT cc.complaint_id,cc.order_id,o.order_code,cc.subject,cc.message,cc.status,cc.admin_response,cc.created_at
             FROM customer_complaints cc JOIN customer c ON c.customer_id=cc.customer_id
             LEFT JOIN orders o ON o.order_id=cc.order_id
             WHERE c.user_id=:user_id ORDER BY cc.created_at DESC'
        );
        $statement->execute(['user_id' => (int)$user['id']]);
        store_json(['complaints' => $statement->fetchAll()]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        store_json(['message' => 'Method not allowed.'], 405);
    }

    $payload = json_decode(file_get_contents('php://input'), true);
    if (!is_array($payload)) store_json(['message' => 'Invalid request data.'], 400);
    $_POST['csrf_token'] = (string)($payload['csrf_token'] ?? '');
    if (!verify_csrf()) store_json(['message' => 'Your session expired. Refresh the page and try again.'], 419);

    $sessionUser = current_user();
    $action = (string)($payload['action'] ?? '');
    if ($sessionUser && ($sessionUser['role'] ?? '') !== 'Customer' && $action !== 'add') {
        store_json(['message' => 'Only customer accounts can perform this action.'], 403);
    }
    $user = store_customer();
    if ($action === 'mark_notifications_read') {
        if (!$user) store_json(['message' => 'Please log in to update your notifications.'], 401);
        $notificationId = null;
        if (array_key_exists('notification_id', $payload) && $payload['notification_id'] !== null) {
            $notificationId = filter_var($payload['notification_id'], FILTER_VALIDATE_INT);
            if (!$notificationId || $notificationId < 1) {
                store_json(['message' => 'Choose a valid notification.'], 422);
            }
        }
        if ($notificationId !== null) {
            $markRead = db()->prepare(
                'UPDATE customer_notification SET read_at=COALESCE(read_at,CURRENT_TIMESTAMP)
                 WHERE notification_id=:notification_id AND user_id=:user_id'
            );
            $markRead->execute([
                'notification_id' => $notificationId,
                'user_id' => (int)$user['id'],
            ]);
        } else {
            $markRead = db()->prepare(
                'UPDATE customer_notification SET read_at=CURRENT_TIMESTAMP
                 WHERE user_id=:user_id AND read_at IS NULL'
            );
            $markRead->execute(['user_id' => (int)$user['id']]);
        }
        store_json(store_customer_notification_response((int)$user['id']));
    }

    if ($action === 'clear_all_notifications') {
        if (!$user) store_json(['message' => 'Please log in to clear your notifications.'], 401);
        $clearNotifications = db()->prepare('DELETE FROM customer_notification WHERE user_id=:user_id');
        $clearNotifications->execute(['user_id' => (int)$user['id']]);
        store_json(store_customer_notification_response((int)$user['id']));
    }

    if ($action === 'submit_review') {
        if (!$user) {
            store_json([
                'message' => 'Please sign in as a customer to review this store.',
                'login_url' => store_login_url(),
            ], 401);
        }
        $restaurantId = filter_var($payload['restaurant_id'] ?? null, FILTER_VALIDATE_INT);
        $rating = filter_var($payload['rating'] ?? null, FILTER_VALIDATE_INT);
        $reviewTextInput = $payload['review_text'] ?? '';
        if (!is_string($reviewTextInput)) {
            store_json(['message' => 'Enter a valid written review.'], 422);
        }
        $reviewText = trim($reviewTextInput);
        if (!$restaurantId || $restaurantId < 1 || !$rating || $rating < 1 || $rating > 5) {
            store_json(['message' => 'Choose a store and a rating from 1 to 5 stars.'], 422);
        }
        if (preg_match('/\A.{0,1000}\z/us', $reviewText) !== 1) {
            store_json(['message' => 'Reviews must be 1,000 characters or fewer.'], 422);
        }
        $restaurantQuery = db()->prepare('SELECT restaurant_id FROM restaurant WHERE restaurant_id=:restaurant_id LIMIT 1');
        $restaurantQuery->execute(['restaurant_id' => $restaurantId]);
        if (!$restaurantQuery->fetchColumn()) store_json(['message' => 'Store not found.'], 404);
        $customerId = store_customer_id($user);
        if ($customerId < 1) {
            store_json(['message' => 'Your customer profile could not be found. Sign out and sign in again.'], 409);
        }
        $before = store_review_summary((int)$restaurantId, $customerId);
        if (!$before['can_review']) {
            store_json(['message' => 'You can review a store after one of your orders is marked Delivered or Picked Up.'], 403);
        }
        $reviewQuery = db()->prepare(
            'INSERT INTO restaurant_review (restaurant_id,customer_id,rating,review_text)
             VALUES (:restaurant_id,:customer_id,:rating,:review_text)
             ON DUPLICATE KEY UPDATE rating=VALUES(rating),review_text=VALUES(review_text),updated_at=CURRENT_TIMESTAMP'
        );
        $reviewQuery->execute([
            'restaurant_id' => (int)$restaurantId,
            'customer_id' => $customerId,
            'rating' => (int)$rating,
            'review_text' => $reviewText === '' ? null : $reviewText,
        ]);
        store_json([
            ...store_review_summary((int)$restaurantId, $customerId),
            'csrf_token' => csrf_token(),
            'message' => $before['my_review'] ? 'Your review has been updated.' : 'Thanks! Your review has been posted.',
        ]);
    }
    if ($action === 'cancel_order') {
        if (!$user) store_json(['message' => 'Please log in to cancel an order.'], 401);
        $orderId = (int)($payload['order_id'] ?? 0);
        $pdo = db();
        $stmt = $pdo->prepare("SELECT o.status,o.order_code FROM orders o JOIN customer c ON c.customer_id=o.customer_id WHERE o.order_id=:oid AND c.user_id=:uid LIMIT 1");
        $stmt->execute(['oid' => $orderId, 'uid' => (int)$user['id']]);
        $order = $stmt->fetch();
        if (!$order) store_json(['message' => 'Order not found.'], 404);
        if ($order['status'] !== 'Pending') {
            store_json(['message' => 'Order cancellation is allowed ONLY when status is Pending. Your order is already in preparation or beyond.'], 400);
        }
        $cancel = $pdo->prepare("UPDATE orders SET status='Cancelled' WHERE order_id=:oid");
        $cancel->execute(['oid' => $orderId]);
        store_json(['message' => 'Order code ' . $order['order_code'] . ' has been cancelled successfully.']);
    }

    if ($action === 'share_delivery_pin') {
        if (!$user) store_json(['message' => 'Please log in as a customer to share your delivery pin.'], 401);
        $orderId = filter_var($payload['order_id'] ?? null, FILTER_VALIDATE_INT);
        $latitudeInput = $payload['customer_latitude'] ?? null;
        $longitudeInput = $payload['customer_longitude'] ?? null;
        if (!$orderId || $orderId < 1 || !is_numeric($latitudeInput) || !is_numeric($longitudeInput)) {
            store_json(['message' => 'Choose an order and share a valid GPS location.'], 422);
        }
        $latitude = (float)$latitudeInput;
        $longitude = (float)$longitudeInput;
        if (!is_finite($latitude) || !is_finite($longitude)
            || $latitude < -90 || $latitude > 90
            || $longitude < -180 || $longitude > 180) {
            store_json(['message' => 'The GPS pin is outside the valid coordinate range.'], 422);
        }
        if (!eat2go_point_in_lianga($latitude, $longitude)) {
            store_json(['message' => 'The delivery GPS pin must be inside Lianga, Surigao del Sur.'], 422);
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $deliveryQuery = $pdo->prepare(
                'SELECT d.delivery_id,d.delivery_status,d.rider_id,d.rider_latitude,d.rider_longitude,
                        d.rider_location_updated_at,o.fulfillment_type,o.status,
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
                 FROM orders o
                 JOIN customer c ON c.customer_id=o.customer_id
                 JOIN delivery d ON d.delivery_id=(
                     SELECT MAX(current_delivery.delivery_id)
                     FROM delivery current_delivery
                     WHERE current_delivery.order_id=o.order_id
                 )
                 WHERE o.order_id=:order_id AND c.user_id=:user_id
                 FOR UPDATE'
            );
            $deliveryQuery->execute(['order_id' => $orderId, 'user_id' => (int)$user['id']]);
            $delivery = $deliveryQuery->fetch();
            if (!$delivery) {
                $pdo->rollBack();
                store_json(['message' => 'Order not found.'], 404);
            }
            $activeOrderStatuses = ['Pending', 'Confirmed', 'Preparing', 'Ready for Pickup', 'Out for Delivery'];
            $activeDeliveryStatuses = ['Pending', 'Assigned', 'In Transit'];
            if ($delivery['fulfillment_type'] !== 'Delivery'
                || !in_array($delivery['status'], $activeOrderStatuses, true)
                || !in_array($delivery['delivery_status'], $activeDeliveryStatuses, true)) {
                $pdo->rollBack();
                store_json(['message' => 'This order is no longer accepting delivery location updates.'], 409);
            }

            $savePin = $pdo->prepare(
                'UPDATE delivery
                 SET customer_latitude=:latitude,customer_longitude=:longitude
                 WHERE delivery_id=:delivery_id'
            );
            $savePin->execute([
                'latitude' => number_format($latitude, 7, '.', ''),
                'longitude' => number_format($longitude, 7, '.', ''),
                'delivery_id' => (int)$delivery['delivery_id'],
            ]);

            if (in_array($delivery['delivery_status'], ['Assigned', 'In Transit'], true)) {
                $originLatitude = filter_var($delivery['restaurant_latitude'] ?? null, FILTER_VALIDATE_FLOAT);
                $originLongitude = filter_var($delivery['restaurant_longitude'] ?? null, FILTER_VALIDATE_FLOAT);
                if ($delivery['delivery_status'] === 'In Transit') {
                    $riderLatitude = filter_var($delivery['rider_latitude'] ?? null, FILTER_VALIDATE_FLOAT);
                    $riderLongitude = filter_var($delivery['rider_longitude'] ?? null, FILTER_VALIDATE_FLOAT);
                    $riderLocationUpdatedAt = strtotime((string)($delivery['rider_location_updated_at'] ?? ''));
                    if ($riderLatitude !== false && $riderLongitude !== false
                        && $riderLocationUpdatedAt !== false && $riderLocationUpdatedAt >= time() - 60) {
                        $originLatitude = $riderLatitude;
                        $originLongitude = $riderLongitude;
                    }
                }
                $originCoordinatesValid = $originLatitude !== false && $originLongitude !== false
                    && is_finite((float)$originLatitude) && is_finite((float)$originLongitude)
                    && $originLatitude >= -90 && $originLatitude <= 90
                    && $originLongitude >= -180 && $originLongitude <= 180;
                if ($originCoordinatesValid) {
                    $straightLineDistanceKm = straight_line_distance_km(
                        (float)$originLatitude,
                        (float)$originLongitude,
                        $latitude,
                        $longitude
                    );
                    $etaMinutes = estimated_delivery_minutes($straightLineDistanceKm);
                    $updateEta = $pdo->prepare(
                        'UPDATE delivery
                         SET estimated_time=TIMESTAMPADD(MINUTE,:eta_minutes,NOW())
                         WHERE delivery_id=:delivery_id'
                    );
                    $updateEta->execute([
                        'eta_minutes' => $etaMinutes,
                        'delivery_id' => (int)$delivery['delivery_id'],
                    ]);
                }
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
        store_json(['message' => 'Your GPS pin was saved with the order and will be visible to its assigned rider.']);
    }

    if (!$user) {
        if ($action === 'add') {
            $id = filter_var($payload['product_id'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($payload['quantity'] ?? 1, FILTER_VALIDATE_INT);
            if (!$id || !$quantity || $quantity < 1 || $quantity > 99) {
                store_json(['message' => 'Choose a valid product quantity.'], 422);
            }
            if (!store_product((int)$id)) store_json(['message' => 'This product is no longer available.'], 404);
            $_SESSION['store_pending_add'] = ['product_id' => (int)$id, 'quantity' => (int)$quantity];
            store_json(['message' => 'Log in to add this product to your cart.', 'login_url' => store_login_url()], 401);
        }
        if ($action === 'complaint') {
            store_json(['message' => 'Please log in as a customer to contact support.', 'login_url' => store_login_url()], 401);
        }
        store_json(['message' => 'Please log in to use your shopping cart.', 'login_url' => store_login_url()], 401);
    }

    if ($action === 'clear_order_history') {
        $statement = db()->prepare(
            "INSERT IGNORE INTO customer_order_history_hidden (customer_id,order_id)
             SELECT c.customer_id,o.order_id
             FROM customer c
             JOIN orders o ON o.customer_id=c.customer_id
             LEFT JOIN delivery d ON d.delivery_id=(
                 SELECT MAX(tracking_delivery.delivery_id)
                 FROM delivery tracking_delivery
                 WHERE tracking_delivery.order_id=o.order_id
             )
             WHERE c.user_id=:user_id
               AND (o.status IN ('Delivered','Picked Up','Cancelled') OR d.delivery_status='Delivered')"
        );
        $statement->execute(['user_id' => (int)$user['id']]);
        $clearedCount = $statement->rowCount();
        $message = $clearedCount
            ? sprintf('%d %s hidden from your order history. Order records were preserved.', $clearedCount, $clearedCount === 1 ? 'order' : 'orders')
            : 'Your order history is already clear.';
        store_json(['message' => $message, 'cleared_count' => $clearedCount]);
    }

    if ($action === 'complaint') {
        $subject = trim((string)($payload['subject'] ?? ''));
        $message = trim((string)($payload['message'] ?? ''));
        $orderId = filter_var($payload['order_id'] ?? null, FILTER_VALIDATE_INT);
        if ($subject === '' || mb_strlen($subject) > 120 || $message === '' || mb_strlen($message) > 5000) {
            store_json(['message' => 'Enter a subject and describe the issue in 5,000 characters or fewer.'], 422);
        }
        $customerQuery = db()->prepare('SELECT customer_id FROM customer WHERE user_id=:user_id LIMIT 1');
        $customerQuery->execute(['user_id' => (int)$user['id']]);
        $customerId = (int)$customerQuery->fetchColumn();
        if ($orderId) {
            $orderQuery = db()->prepare('SELECT 1 FROM orders WHERE order_id=:order_id AND customer_id=:customer_id');
            $orderQuery->execute(['order_id' => $orderId, 'customer_id' => $customerId]);
            if (!$orderQuery->fetchColumn()) store_json(['message' => 'The selected order was not found on your account.'], 422);
        }
        $insert = db()->prepare('INSERT INTO customer_complaints (customer_id,order_id,subject,message) VALUES (:customer_id,:order_id,:subject,:message)');
        $insert->execute(['customer_id' => $customerId, 'order_id' => $orderId ?: null, 'subject' => $subject, 'message' => $message]);
        store_json(['message' => 'Your complaint has been sent to EAT2Go support.', 'complaint_id' => (int)db()->lastInsertId()], 201);
    }

    if ($action === 'add') {
        $id = filter_var($payload['product_id'] ?? null, FILTER_VALIDATE_INT);
        $quantity = filter_var($payload['quantity'] ?? 1, FILTER_VALIDATE_INT);
        if (!$id || !$quantity || $quantity < 1 || $quantity > 99) {
            store_json(['message' => 'Choose a valid product quantity.'], 422);
        }
        $product = store_product((int)$id);
        if (!$product) store_json(['message' => 'This product is no longer available.'], 404);
        store_change_cart(store_customer_id($user), (int)$id, (int)$quantity, true);
        $cart = store_cart_response(store_customer_id($user));
        store_json([...$cart, 'csrf_token' => csrf_token(), 'message' => 'Product successfully added to your cart!']);
    }

    if ($action === 'quantity' || $action === 'remove' || $action === 'clear') {
        $customerId = store_customer_id($user);
        $cartId = store_cart_id($customerId);
        if ($action === 'clear') {
            $pdo = db();
            $pdo->beginTransaction();
            $delete = $pdo->prepare('DELETE FROM cart_items WHERE cart_id=:cart_id');
            $delete->execute(['cart_id' => $cartId]);
            $clearStore = $pdo->prepare('UPDATE carts SET restaurant_id=NULL WHERE cart_id=:cart_id');
            $clearStore->execute(['cart_id' => $cartId]);
            $pdo->commit();
            store_json([...store_cart_response($customerId), 'csrf_token' => csrf_token()]);
        }
        $id = filter_var($payload['product_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) {
            store_json(['message' => 'That cart item could not be found.'], 404);
        }
        if ($action === 'remove') {
            $quantity = 0;
        } else {
            $quantity = filter_var($payload['quantity'] ?? null, FILTER_VALIDATE_INT);
            if ($quantity === false || $quantity < 0 || $quantity > 99) {
                store_json(['message' => 'Quantity must be between 0 and 99.'], 422);
            }
        }
        store_change_cart($customerId, (int)$id, (int)$quantity);
        store_json([...store_cart_response($customerId), 'csrf_token' => csrf_token()]);
    }

    if ($action === 'checkout') {
        $name = trim((string)($payload['name'] ?? ''));
        $phone = trim((string)($payload['phone'] ?? ''));
        $address = trim((string)($payload['address'] ?? ''));
        $payment = (string)($payload['payment'] ?? 'Cash on Delivery');
        $fulfillment = (string)($payload['fulfillment_type'] ?? 'Delivery');
        $voucherInput = $payload['voucher_code'] ?? '';
        if (!is_string($voucherInput)) {
            store_json(['message' => 'That voucher code is invalid.'], 422);
        }
        $voucherCode = strtoupper(trim($voucherInput));
        if ($name === '' || mb_strlen($name) > 120 || $phone === '' || mb_strlen($phone) > 30
            || ($fulfillment === 'Delivery' && ($address === '' || mb_strlen($address) > 255))
            || !in_array($fulfillment, ['Delivery', 'Pickup'], true)) {
            store_json(['message' => 'Enter valid customer details and choose delivery or pickup.'], 422);
        }
        if ($voucherCode !== '' && $voucherCode !== 'CALYXX10') {
            store_json(['message' => 'That voucher code is invalid.'], 422);
        }
        $customerLatitude = null;
        $customerLongitude = null;
        if ($fulfillment === 'Delivery') {
            $latitudeInput = $payload['customer_latitude'] ?? '';
            $longitudeInput = $payload['customer_longitude'] ?? '';
            $hasCustomerPin = ($latitudeInput !== '' && $latitudeInput !== null)
                || ($longitudeInput !== '' && $longitudeInput !== null);
            if ($hasCustomerPin) {
                if (!is_numeric($latitudeInput) || !is_numeric($longitudeInput)) {
                    store_json(['message' => 'The customer GPS pin must include valid latitude and longitude coordinates.'], 422);
                }
                $latitude = (float)$latitudeInput;
                $longitude = (float)$longitudeInput;
                if (!is_finite($latitude) || !is_finite($longitude)
                    || $latitude < -90 || $latitude > 90
                    || $longitude < -180 || $longitude > 180) {
                    store_json(['message' => 'The customer GPS pin is outside the valid coordinate range.'], 422);
                }
                if (!eat2go_point_in_lianga($latitude, $longitude)) {
                    store_json(['message' => 'The customer GPS pin must be inside Lianga, Surigao del Sur.'], 422);
                }
                $customerLatitude = number_format($latitude, 7, '.', '');
                $customerLongitude = number_format($longitude, 7, '.', '');
            }
        }
        $validPayments = $fulfillment === 'Pickup'
            ? ['Cash on Pickup', 'GCash']
            : ['Cash on Delivery', 'GCash'];
        if (!in_array($payment, $validPayments, true)) {
            store_json(['message' => 'Choose a supported payment method.'], 422);
        }
        $pdo = db();
        $pdo->beginTransaction();
        $customerId = store_customer_id($user);
        if (!$customerId) {
            $pdo->rollBack();
            store_json(['message' => 'Your customer profile could not be found. Sign out and sign in again.'], 409);
        }

        $cartId = store_cart_id($customerId);
        $cartLock = $pdo->prepare('SELECT cart_id FROM carts WHERE cart_id=:cart_id FOR UPDATE');
        $cartLock->execute(['cart_id' => $cartId]);
        $cartItemsQuery = $pdo->prepare('SELECT product_id,quantity FROM cart_items WHERE cart_id=:cart_id FOR UPDATE');
        $cartItemsQuery->execute(['cart_id' => $cartId]);
        $cartItems = $cartItemsQuery->fetchAll();
        if (!$cartItems) {
            $pdo->rollBack();
            store_json(['message' => 'Your cart is empty.'], 422);
        }

        $storeGroups = [];
        $subtotalCents = 0;
        $productQuery = $pdo->prepare(
            "SELECT p.product_id,p.restaurant_id,p.price,p.stock_quantity,p.status,r.status AS restaurant_status,r.address,r.restaurant_name
             FROM product p JOIN restaurant r ON r.restaurant_id=p.restaurant_id
             WHERE p.product_id=:id
             FOR UPDATE"
        );
        foreach ($cartItems as $cartItem) {
            $productId = (int)$cartItem['product_id'];
            $quantity = (int)$cartItem['quantity'];
            if ($productId < 1 || $quantity < 1 || $quantity > 99) {
                $pdo->rollBack();
                store_json(['message' => 'Your cart contains an invalid item. Please review it and try again.'], 422);
            }
            $productQuery->execute(['id' => $productId]);
            $product = $productQuery->fetch();
            if (!$product || $product['status'] !== 'Available' || $product['restaurant_status'] !== 'Open') {
                $pdo->rollBack();
                store_json(['message' => 'A product in your cart is no longer available. Please review your cart.'], 409);
            }
            if ($product['stock_quantity'] !== null && $quantity > (int)$product['stock_quantity']) {
                $pdo->rollBack();
                store_json(['message' => 'Only ' . (int)$product['stock_quantity'] . ' of this product remain in stock. Update your cart and try again.'], 409);
            }
            $productRestaurantId = (int)$product['restaurant_id'];
            if ($productRestaurantId < 1) {
                $pdo->rollBack();
                store_json(['message' => 'A product in your cart has an invalid store. Refresh the menu and try again.'], 409);
            }
            if (!isset($storeGroups[$productRestaurantId])) {
                $storeGroups[$productRestaurantId] = [
                    'restaurant_id' => $productRestaurantId,
                    'restaurant_name' => (string)$product['restaurant_name'],
                    'address' => (string)$product['address'],
                    'subtotal_cents' => 0,
                    'delivery_fee_cents' => 0,
                    'discount_cents' => 0,
                    'items' => [],
                ];
            }
            $priceCents = store_money_cents((string)$product['price']);
            $lineCents = $priceCents * $quantity;
            $subtotalCents += $lineCents;
            $storeGroups[$productRestaurantId]['subtotal_cents'] += $lineCents;
            $storeGroups[$productRestaurantId]['items'][] = [
                'product_id' => $productId,
                'quantity' => $quantity,
                'subtotal' => store_cents_decimal($lineCents),
                'stock_quantity' => $product['stock_quantity'],
            ];
        }

        $discountCents = $voucherCode === 'CALYXX10' ? intdiv($subtotalCents + 5, 10) : 0;
        $deliveryCents = 0;
        $allocatedDiscountCents = 0;
        $discountRemainders = [];
        foreach ($storeGroups as $restaurantId => &$group) {
            $group['delivery_fee_cents'] = $fulfillment === 'Delivery'
                && $group['subtotal_cents'] < 49900 ? 3500 : 0;
            $deliveryCents += $group['delivery_fee_cents'];
            if ($discountCents > 0) {
                $weightedDiscount = $discountCents * $group['subtotal_cents'];
                $group['discount_cents'] = intdiv($weightedDiscount, $subtotalCents);
                $allocatedDiscountCents += $group['discount_cents'];
                $discountRemainders[$restaurantId] = $weightedDiscount % $subtotalCents;
            }
        }
        unset($group);
        if ($allocatedDiscountCents < $discountCents) {
            arsort($discountRemainders, SORT_NUMERIC);
            foreach (array_keys($discountRemainders) as $restaurantId) {
                if ($allocatedDiscountCents >= $discountCents) break;
                $storeGroups[$restaurantId]['discount_cents']++;
                $allocatedDiscountCents++;
            }
        }
        $totalCents = $subtotalCents + $deliveryCents - $discountCents;
        $updateCustomer = $pdo->prepare('UPDATE customer SET name=:name,phone=:phone,address=CASE WHEN :fulfillment=\'Delivery\' THEN :address ELSE address END WHERE customer_id=:id');
        $updateCustomer->execute(['name' => $name, 'phone' => $phone, 'address' => $address, 'fulfillment' => $fulfillment, 'id' => (int)$customerId]);
        if (!$storeGroups) {
            $pdo->rollBack();
            store_json(['message' => 'The cart stores could not be verified. Refresh the menu and try again.'], 409);
        }
        $insertOrder = $pdo->prepare(
            "INSERT INTO orders (order_code,order_store_id,customer_id,total_amount,status,delivery_address,fulfillment_type)
             VALUES (:order_code,:order_store_id,:customer_id,:total,'Pending',:address,:fulfillment)"
        );
        $insertItem = $pdo->prepare('INSERT INTO order_item (order_id,quantity,subtotal,product_id) VALUES (:order_id,:quantity,:subtotal,:product_id)');
        $insertPayment = $pdo->prepare('INSERT INTO payment (order_id,payment_method,amount,payment_status) VALUES (:order_id,:method,:amount,\'Pending\')');
        $orders = [];
        foreach ($storeGroups as $group) {
            $restaurantId = $group['restaurant_id'];
            $orderCode = generate_store_order_code($pdo, $restaurantId);
            $groupTotalCents = $group['subtotal_cents'] + $group['delivery_fee_cents'] - $group['discount_cents'];
            $groupTotal = store_cents_decimal($groupTotalCents);
            $orderAddress = $fulfillment === 'Pickup' ? $group['address'] : $address;
            $insertOrder->execute([
                'order_code' => $orderCode,
                'order_store_id' => $restaurantId,
                'customer_id' => (int)$customerId,
                'total' => $groupTotal,
                'address' => $orderAddress,
                'fulfillment' => $fulfillment,
            ]);
            $orderId = (int)$pdo->lastInsertId();

            foreach ($group['items'] as $line) {
                $insertItem->execute([
                    'order_id' => $orderId,
                    'quantity' => $line['quantity'],
                    'subtotal' => $line['subtotal'],
                    'product_id' => $line['product_id'],
                ]);
                if ($line['stock_quantity'] !== null) {
                    $decrement = $pdo->prepare('UPDATE product SET stock_quantity=stock_quantity-:quantity WHERE product_id=:id AND stock_quantity>=:available_quantity');
                    $decrement->execute(['quantity' => $line['quantity'], 'available_quantity' => $line['quantity'], 'id' => $line['product_id']]);
                    if ($decrement->rowCount() !== 1) {
                        $pdo->rollBack();
                        store_json(['message' => 'Stock changed while placing your order. Please review your cart and try again.'], 409);
                    }
                }
            }
            $insertPayment->execute(['order_id' => $orderId, 'method' => $payment, 'amount' => $groupTotal]);
            if ($fulfillment === 'Delivery') {
                $insertDelivery = $pdo->prepare(
                    "INSERT INTO delivery (order_id,delivery_address,customer_latitude,customer_longitude,delivery_status)
                     VALUES (:order_id,:address,:latitude,:longitude,'Pending')"
                );
                $insertDelivery->execute([
                    'order_id' => $orderId,
                    'address' => $address,
                    'latitude' => $customerLatitude,
                    'longitude' => $customerLongitude,
                ]);
            }
            $orders[] = [
                'order_id' => $orderId,
                'order_code' => $orderCode,
                'restaurant_name' => $group['restaurant_name'],
                'item_count' => array_sum(array_column($group['items'], 'quantity')),
                'subtotal' => store_cents_decimal($group['subtotal_cents']),
                'discount' => store_cents_decimal($group['discount_cents']),
                'delivery_fee' => store_cents_decimal($group['delivery_fee_cents']),
                'total' => $groupTotal,
            ];
        }
        $clearCart = $pdo->prepare('DELETE FROM cart_items WHERE cart_id=:cart_id');
        $clearCart->execute(['cart_id' => $cartId]);
        $clearStore = $pdo->prepare('UPDATE carts SET restaurant_id=NULL WHERE cart_id=:cart_id');
        $clearStore->execute(['cart_id' => $cartId]);
        $pdo->commit();

        store_json([
            'orders' => $orders,
            'store_count' => count($orders),
            'item_count' => array_sum(array_column($orders, 'item_count')),
            'subtotal' => store_cents_decimal($subtotalCents),
            'discount' => store_cents_decimal($discountCents),
            'total' => store_cents_decimal($totalCents),
            'delivery_fee' => store_cents_decimal($deliveryCents),
            'voucher_code' => $voucherCode,
            'message' => count($orders) === 1
                ? 'Order placed with ' . $orders[0]['restaurant_name'] . '. Your order code is ' . $orders[0]['order_code'] . '.'
                : 'Your order was split into ' . count($orders) . ' store orders: '
                    . implode(', ', array_map(
                        static fn (array $order): string => $order['restaurant_name'] . ' (' . $order['order_code'] . ')',
                        $orders
                    )) . '. Each store has a separate order code.',
        ], 201);
    }

    store_json(['message' => 'Unknown store action.'], 400);
} catch (DomainException|InvalidArgumentException $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    store_json(['message' => $exception->getMessage()], 422);
} catch (OutOfBoundsException $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    store_json(['message' => $exception->getMessage()], 404);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('EAT2Go store API database error: ' . $exception->getMessage());
    store_json(['message' => 'The store could not complete your request. Check the database connection and try again.'], 500);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('EAT2Go store API error: ' . $exception->getMessage());
    store_json(['message' => 'The store could not complete your request. Please try again.'], 500);
}
