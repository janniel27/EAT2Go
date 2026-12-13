<?php
$csrf = e(csrf_token());
$allowedOrderActions = [
    'Pending' => ['Confirmed'],
    'Confirmed' => ['Preparing'],
    'Preparing' => ['Ready for Pickup'],
    'Ready for Pickup' => ['Picked Up'],
];
?>
<?php if ($flashMessage !== ''): ?>
<div class="alert <?= $flashError ? 'alert-danger' : 'alert-success' ?> mb-4" role="status"><?= e($flashMessage) ?></div>
<?php endif; ?>

<?php if (in_array($role, ['Store', 'Staff'], true)): ?>
    <?php if ($currentView === 'overview'): ?>
        <!-- PAGE 1: Store Overview & Metrics -->
        <?php if (!empty($myStore)): ?>
            <article class="border rounded-4 p-4 mb-4" style="background:#FFF9F2; border-color:#FFE4C7!important">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <span class="badge bg-warning text-dark mb-2 px-3 py-1 fw-bold">☕ COFFEE SHOP / FAST-FOOD STORE OPERATIONS</span>
                        <h2 class="h4 fw-bold mb-1">🏪 <?= e($myStore['restaurant_name']) ?></h2>
                        <p class="small-muted mb-0">Location: <?= e($myStore['address']) ?> · Synchronized with Customer Mobile & Web Applications</p>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="badge rounded-pill <?= $myStore['status'] === 'Open' ? 'text-bg-success' : ($myStore['status'] === 'Closed' ? 'text-bg-danger' : 'text-bg-secondary') ?> fs-6 px-3 py-2">
                            <?= e($myStore['status'] === 'Open' ? 'Store Status: Open' : ($myStore['status'] === 'Closed' ? 'Store Status: Closed' : 'Store Status: Inactive')) ?>
                        </span>
                        <?php if (in_array($myStore['status'], ['Open', 'Closed'], true)): ?>
                        <form method="post" class="d-inline-flex">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="restaurant-status">
                            <input type="hidden" name="view" value="overview">
                            <input type="hidden" name="restaurant_id" value="<?= (int)$myStore['restaurant_id'] ?>">
                            <input type="hidden" name="status" value="<?= $myStore['status'] === 'Open' ? 'Closed' : 'Open' ?>">
                            <button class="dash-action-outline btn-sm" type="submit" aria-label="<?= $myStore['status'] === 'Open' ? 'Close store for customers' : 'Open store for customers' ?>">
                                <?= $myStore['status'] === 'Open' ? 'Close store' : 'Open store' ?>
                            </button>
                        </form>
                        <?php else: ?>
                            <small class="small-muted">Only an administrator can reactivate an inactive store.</small>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endif; ?>

        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3">
                <a href="dashboard.php?view=orders" class="text-decoration-none">
                    <article class="dash-card border rounded-4 p-3 bg-white">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <p class="small-muted mb-1">Pending Orders</p>
                                <strong class="h3 fw-bold text-dark"><?= (int)($storeMetrics['pending_orders'] ?? 0) ?></strong>
                            </div>
                            <div class="p-3 rounded-circle" style="background:#FFF4E8; color:#FF8900"><i class="bi bi-bell fs-4"></i></div>
                        </div>
                    </article>
                </a>
            </div>
            <div class="col-6 col-xl-3">
                <a href="dashboard.php?view=orders" class="text-decoration-none">
                    <article class="dash-card border rounded-4 p-3 bg-white">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <p class="small-muted mb-1">In Preparation</p>
                                <strong class="h3 fw-bold text-dark"><?= (int)($storeMetrics['prep_orders'] ?? 0) ?></strong>
                            </div>
                            <div class="p-3 rounded-circle" style="background:#EBF7EE; color:#175B31"><i class="bi bi-fire fs-4"></i></div>
                        </div>
                    </article>
                </a>
            </div>
            <div class="col-6 col-xl-3">
                <a href="dashboard.php?view=cashier" class="text-decoration-none">
                    <article class="dash-card border rounded-4 p-3 bg-white">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <p class="small-muted mb-1">Unverified Payments</p>
                                <strong class="h3 fw-bold text-dark"><?= (int)($storeMetrics['pending_payments'] ?? 0) ?></strong>
                            </div>
                            <div class="p-3 rounded-circle" style="background:#F0F4FF; color:#2563EB"><i class="bi bi-cash-coin fs-4"></i></div>
                        </div>
                    </article>
                </a>
            </div>
            <div class="col-6 col-xl-3">
                <a href="dashboard.php?view=menu" class="text-decoration-none">
                    <article class="dash-card border rounded-4 p-3 bg-white">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <p class="small-muted mb-1">Active Menu Items</p>
                                <strong class="h3 fw-bold text-dark"><?= (int)($storeMetrics['total_menu_items'] ?? 0) ?></strong>
                            </div>
                            <div class="p-3 rounded-circle" style="background:#FFF3F3; color:#D97706"><i class="bi bi-cup-hot fs-4"></i></div>
                        </div>
                    </article>
                </a>
            </div>
        </div>

    <?php elseif ($currentView === 'income' && $role === 'Store'): ?>
        <div class="mb-4">
            <p class="text-uppercase fw-bold mb-1 dashboard-section-eyebrow" style="letter-spacing:1.5px;color:#ff7900">STORE FINANCIALS</p>
            <h2 class="h4 fw-bold mb-1">Sales income</h2>
            <p class="small-muted mb-0">Gross menu sales from paid orders that have been delivered or picked up. This is sales revenue, not net profit.</p>
        </div>
        <?php if (!$storeIncome): ?>
            <div class="alert alert-warning" role="status">Your store income is not available until a restaurant is linked to this account.</div>
        <?php else: ?>
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <article class="dash-card">
                        <p class="small-muted mb-1">Gross sales · <?= e(date('F Y')) ?></p>
                        <strong class="h3 fw-bold">₱<?= number_format((float)$storeIncome['month_sales'], 2) ?></strong>
                        <p class="small-muted mb-0"><?= (int)$storeIncome['month_order_count'] ?> paid, completed orders</p>
                    </article>
                </div>
                <div class="col-12 col-md-6">
                    <article class="dash-card">
                        <p class="small-muted mb-1">Lifetime gross sales</p>
                        <strong class="h3 fw-bold">₱<?= number_format((float)$storeIncome['lifetime_sales'], 2) ?></strong>
                        <p class="small-muted mb-0"><?= (int)$storeIncome['lifetime_order_count'] ?> paid, completed orders</p>
                    </article>
                </div>
            </div>
            <p class="small-muted mt-3 mb-0">Totals use this store's item subtotals only; unpaid, refunded, cancelled, and unfinished orders are excluded. Ingredient costs and other expenses are not deducted.</p>
        <?php endif; ?>

    <?php elseif ($currentView === 'profile' && $role === 'Store'): ?>
        <div class="store-profile-page">
            <header class="store-profile-heading">
                <span class="store-profile-heading-icon" aria-hidden="true"><i class="bi bi-shop-window"></i></span>
                <div class="store-profile-heading-copy">
                    <p class="store-profile-eyebrow">STORE SETTINGS</p>
                    <h2>Build your storefront</h2>
                    <p>Keep your details current so customers can recognize and reach your store.</p>
                </div>
                <?php if ($myStore): ?>
                    <div class="store-profile-status-actions">
                        <span class="store-profile-status <?= $myStore['status'] === 'Open' ? 'is-open' : ($myStore['status'] === 'Closed' ? 'is-closed' : 'is-inactive') ?>">
                            <i class="bi bi-circle-fill" aria-hidden="true"></i><?= e($myStore['status']) ?>
                        </span>
                        <?php if (in_array($myStore['status'], ['Open', 'Closed'], true)): ?>
                            <form method="post" action="dashboard.php" class="store-profile-status-form">
                                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                <input type="hidden" name="action" value="restaurant-status">
                                <input type="hidden" name="view" value="profile">
                                <input type="hidden" name="restaurant_id" value="<?= (int)$myStore['restaurant_id'] ?>">
                                <input type="hidden" name="status" value="<?= $myStore['status'] === 'Open' ? 'Closed' : 'Open' ?>">
                                <button class="store-profile-status-toggle <?= $myStore['status'] === 'Open' ? 'will-close' : 'will-open' ?>" type="submit">
                                    <i class="bi <?= $myStore['status'] === 'Open' ? 'bi-shop-window' : 'bi-check-circle-fill' ?>" aria-hidden="true"></i>
                                    <?= $myStore['status'] === 'Open' ? 'Close store' : 'Open store' ?>
                                </button>
                            </form>
                        <?php else: ?>
                            <span class="store-profile-status-note">Contact an administrator to reactivate this store.</span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </header>
        <?php if (!$ownedStoreId || !$myStore): ?>
            <div class="alert alert-warning" role="status">Your store profile is not linked to this account. Contact an administrator to connect it.</div>
        <?php else: ?>
            <section class="store-profile-preview" aria-label="Customer-facing store preview">
                <div class="store-profile-preview-cover">
                    <?php if (!empty($myStore['cover_image'])): ?>
                        <img id="store-preview-cover" src="<?= e($myStore['cover_image']) ?>" alt="" aria-hidden="true">
                    <?php else: ?>
                        <img id="store-preview-cover" src="" alt="" aria-hidden="true" hidden>
                    <?php endif; ?>
                    <span class="store-profile-preview-label"><i class="bi bi-eye" aria-hidden="true"></i> CUSTOMER PREVIEW</span>
                </div>
                <div class="store-profile-preview-identity">
                    <div class="store-profile-preview-logo">
                        <?php if (!empty($myStore['logo'])): ?>
                            <img id="store-preview-logo" src="<?= e($myStore['logo']) ?>" alt="" aria-hidden="true">
                            <i id="store-preview-logo-placeholder" class="bi bi-shop" aria-hidden="true" hidden></i>
                        <?php else: ?>
                            <img id="store-preview-logo" src="" alt="" aria-hidden="true" hidden>
                            <i id="store-preview-logo-placeholder" class="bi bi-shop" aria-hidden="true"></i>
                        <?php endif; ?>
                    </div>
                    <div class="store-profile-preview-copy">
                        <span class="store-profile-preview-kicker">LOCAL KITCHEN</span>
                        <strong id="store-preview-name"><?= e($myStore['restaurant_name']) ?></strong>
                        <span id="store-preview-address"><?= e($myStore['address'] ?: 'Your store address') ?></span>
                    </div>
                    <span class="store-profile-preview-caption"><i class="bi bi-stars" aria-hidden="true"></i> Your store at a glance</span>
                </div>
            </section>

            <form method="post" enctype="multipart/form-data" class="store-profile-form">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="action" value="save-role-profile">
                <input type="hidden" name="view" value="profile">
                <div class="store-profile-panels">
                    <section class="store-profile-panel">
                        <div class="store-profile-panel-heading">
                            <span class="store-profile-panel-icon" aria-hidden="true"><i class="bi bi-pencil-square"></i></span>
                            <div><h3>Store information</h3><p>Details shown to customers when they browse.</p></div>
                        </div>
                        <div class="store-profile-fields">
                            <div class="store-profile-field">
                                <label for="store-profile-name">Store name</label>
                                <input class="form-control store-profile-control" id="store-profile-name" name="restaurant_name" maxlength="150" value="<?= e($myStore['restaurant_name']) ?>" autocomplete="organization" required>
                            </div>
                            <div class="store-profile-field">
                                <label for="store-profile-contact">Contact number <span>Optional</span></label>
                                <input class="form-control store-profile-control" id="store-profile-contact" name="contact_number" type="tel" autocomplete="tel" maxlength="30" value="<?= e($myStore['contact_number']) ?>" placeholder="Add a customer contact number">
                            </div>
                            <div class="store-profile-field store-profile-field-wide">
                                <label for="store-profile-address">Store address</label>
                                <textarea class="form-control store-profile-control" id="store-profile-address" name="address" rows="3" maxlength="255" autocomplete="street-address" required><?= e($myStore['address']) ?></textarea>
                            </div>
                            <div class="store-profile-field store-profile-field-wide">
                                <label for="store-account-email">Account email <span>Sign-in account</span></label>
                                <div class="store-profile-email">
                                    <i class="bi bi-lock" aria-hidden="true"></i>
                                    <input class="form-control store-profile-control" id="store-account-email" value="<?= e((string)($user['email'] ?? '')) ?>" readonly>
                                </div>
                                <small>To change this email, contact an administrator.</small>
                            </div>
                        </div>
                    </section>

                    <section class="store-profile-panel store-profile-panel-wide">
                        <div class="store-profile-panel-heading">
                            <span class="store-profile-panel-icon" aria-hidden="true"><i class="bi bi-geo-alt"></i></span>
                            <div><h3>Store map pin</h3><p>Place the marker at your store entrance inside Lianga, Surigao del Sur, so customers can find the correct pickup location.</p></div>
                        </div>
                        <div class="store-map-pin-picker"
                             data-store-pin-picker
                             data-latitude="<?= e((string)($myStore['restaurant_latitude'] ?? '')) ?>"
                             data-longitude="<?= e((string)($myStore['restaurant_longitude'] ?? '')) ?>">
                            <div class="store-map-pin-canvas" data-store-pin-map role="region" aria-label="Map to place the store location pin" tabindex="0"></div>
                            <p class="store-map-pin-status" data-store-pin-status role="status" aria-live="polite">
                                <?= $myStore['restaurant_latitude'] !== null && $myStore['restaurant_longitude'] !== null ? 'Saved store pin. Click or drag the marker to adjust it.' : 'No store pin saved. Click the map at your store entrance to place one.' ?>
                            </p>
                            <div class="store-map-pin-actions">
                                <button class="dash-action-outline" type="button" data-store-pin-clear<?= $myStore['restaurant_latitude'] !== null && $myStore['restaurant_longitude'] !== null ? '' : ' hidden' ?>>Clear pin</button>
                                <small>The pin must be inside Lianga's municipal boundary. Map tiles may reveal the displayed area to OpenStreetMap; the written address is not geocoded.</small>
                            </div>
                            <input type="hidden" name="restaurant_latitude" data-store-pin-latitude value="<?= e((string)($myStore['restaurant_latitude'] ?? '')) ?>">
                            <input type="hidden" name="restaurant_longitude" data-store-pin-longitude value="<?= e((string)($myStore['restaurant_longitude'] ?? '')) ?>">
                        </div>
                    </section>

                    <section class="store-profile-panel store-profile-branding">
                        <div class="store-profile-panel-heading">
                            <span class="store-profile-panel-icon" aria-hidden="true"><i class="bi bi-image"></i></span>
                            <div><h3>Store branding</h3><p>Add images that make your listing recognizable.</p></div>
                        </div>
                        <div class="store-profile-media-list">
                            <div class="store-profile-media-item">
                                <input class="store-profile-file" id="store-profile-logo" name="store_logo" type="file" accept="image/jpeg,image/png,image/webp">
                                <label class="store-profile-dropzone" for="store-profile-logo">
                                    <span class="store-profile-media-preview is-logo">
                                        <?php if (!empty($myStore['logo'])): ?>
                                            <img id="store-profile-logo-preview" src="<?= e($myStore['logo']) ?>" alt="" aria-hidden="true">
                                            <i id="store-profile-logo-placeholder" class="bi bi-shop" aria-hidden="true" hidden></i>
                                        <?php else: ?>
                                            <img id="store-profile-logo-preview" src="" alt="" aria-hidden="true" hidden>
                                            <i id="store-profile-logo-placeholder" class="bi bi-shop" aria-hidden="true"></i>
                                        <?php endif; ?>
                                    </span>
                                    <span class="store-profile-media-copy">
                                        <strong>Store logo</strong>
                                        <span>Square image for your store identity</span>
                                        <span class="store-profile-choose"><i class="bi bi-upload" aria-hidden="true"></i> <span id="store-profile-logo-filename">Choose logo</span></span>
                                    </span>
                                    <i class="bi bi-chevron-right store-profile-media-arrow" aria-hidden="true"></i>
                                </label>
                            </div>
                            <div class="store-profile-media-item">
                                <input class="store-profile-file" id="store-profile-cover" name="store_cover" type="file" accept="image/jpeg,image/png,image/webp">
                                <label class="store-profile-dropzone" for="store-profile-cover">
                                    <span class="store-profile-media-preview is-cover">
                                        <?php if (!empty($myStore['cover_image'])): ?>
                                            <img id="store-profile-cover-preview" src="<?= e($myStore['cover_image']) ?>" alt="" aria-hidden="true">
                                            <i id="store-profile-cover-placeholder" class="bi bi-card-image" aria-hidden="true" hidden></i>
                                        <?php else: ?>
                                            <img id="store-profile-cover-preview" src="" alt="" aria-hidden="true" hidden>
                                            <i id="store-profile-cover-placeholder" class="bi bi-card-image" aria-hidden="true"></i>
                                        <?php endif; ?>
                                    </span>
                                    <span class="store-profile-media-copy">
                                        <strong>Store picture</strong>
                                        <span>Wide photo used on customer listings</span>
                                        <span class="store-profile-choose"><i class="bi bi-upload" aria-hidden="true"></i> <span id="store-profile-cover-filename">Choose picture</span></span>
                                    </span>
                                    <i class="bi bi-chevron-right store-profile-media-arrow" aria-hidden="true"></i>
                                </label>
                            </div>
                        </div>
                        <p class="store-profile-media-note"><i class="bi bi-info-circle" aria-hidden="true"></i> JPG, PNG, or WebP · up to 2 MB each. Uploading a new image replaces the current one.</p>
                    </section>
                </div>
                <div class="store-profile-actions">
                    <p><i class="bi bi-shield-check" aria-hidden="true"></i> Your contact details and branding are managed by your store account.</p>
                    <button class="dash-action" type="submit"><i class="bi bi-check2-circle" aria-hidden="true"></i> Save store profile</button>
                </div>
            </form>
        <?php endif; ?>
        </div>

    <?php elseif ($currentView === 'orders'): ?>
        <?php
        $terminalOrderStatuses = ['Delivered', 'Picked Up', 'Cancelled'];
        $visibleOrders = array_values(array_filter($orders, static fn($order) => (int)($order['history_hidden'] ?? 0) !== 1));
        $activeOrders = array_values(array_filter($visibleOrders, static fn($order) => !in_array($order['status'], $terminalOrderStatuses, true)));
        $historyOrders = array_values(array_filter($visibleOrders, static fn($order) => in_array($order['status'], $terminalOrderStatuses, true)));
        $ordersToRender = $ordersTab === 'history' ? $historyOrders : $activeOrders;
        ?>
        <section class="store-orders-panel">
            <header class="store-orders-heading">
                <div class="d-flex align-items-center gap-3">
                    <span class="store-orders-icon"><i class="bi bi-clipboard2-check" aria-hidden="true"></i></span>
                    <div>
                        <span class="store-orders-eyebrow">STORE OPERATIONS</span>
                        <h2 class="h4 fw-bold mb-1">Kitchen orders & history</h2>
                        <p class="small-muted mb-0">Review incoming requests and keep every order moving.</p>
                    </div>
                </div>
                <button type="button" class="dash-action-outline store-print-button" onclick="window.print()"><i class="bi bi-printer" aria-hidden="true"></i> Print</button>
            </header>

            <div class="store-orders-toolbar">
                <nav class="store-order-tabs" aria-label="Order lists">
                    <a class="store-order-tab <?= $ordersTab === 'active' ? 'active' : '' ?>" href="dashboard.php?view=orders&amp;orders_tab=active" <?= $ordersTab === 'active' ? 'aria-current="page"' : '' ?>>
                        <i class="bi bi-lightning-charge" aria-hidden="true"></i> Active orders <span class="store-order-count"><?= count($activeOrders) ?></span>
                    </a>
                    <a class="store-order-tab <?= $ordersTab === 'history' ? 'active' : '' ?>" href="dashboard.php?view=orders&amp;orders_tab=history" <?= $ordersTab === 'history' ? 'aria-current="page"' : '' ?>>
                        <i class="bi bi-clock-history" aria-hidden="true"></i> History <span class="store-order-count"><?= count($historyOrders) ?></span>
                    </a>
                </nav>
                <?php if ($ordersTab === 'history'): ?>
                    <form method="post" class="store-clear-history-form" onsubmit="return confirm('Clear all completed, picked-up, and cancelled orders from this store history? Order records are preserved, and active orders stay in the queue.');">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input type="hidden" name="action" value="clear-store-order-history">
                        <button class="store-clear-history" type="submit" <?= $historyOrders ? '' : 'disabled title="There is no order history to clear."' ?>><i class="bi bi-trash3" aria-hidden="true"></i> Clear all</button>
                    </form>
                <?php endif; ?>
            </div>

            <p class="store-orders-hint">
                <i class="bi bi-info-circle" aria-hidden="true"></i>
                <?= $ordersTab === 'history'
                    ? 'Completed, picked-up, and cancelled orders. Rider arrival photos appear inside delivered order cards. Clearing history hides these from this store view but never deletes order records.'
                    : 'New requests and orders still in progress. Update statuses here as preparation moves forward.' ?>
            </p>
            <?php include __DIR__ . '/dashboard_orders.php'; ?>
        </section>

    <?php elseif ($currentView === 'cashier'): ?>
        <!-- PAGE 3: Cashier & Payment Settlement & POS -->
        <div class="border rounded-4 p-4 bg-white mb-4">
            <div class="d-flex align-items-center gap-2 mb-2">
                <i class="bi bi-cash-stack fs-4 text-success"></i>
                <h3 class="h5 fw-bold mb-0">Cashier / Payment Verification & Settlement</h3>
            </div>
            <p class="small-muted mb-3">Processes cash on delivery/pickup, GCash, Maya, and card payments. Verifies order transaction details and updates payment statuses.</p>
            <?php $pendingPayments = array_filter($orders, fn($o) => !empty($o['payment_id']) && $o['payment_status'] === 'Pending'); ?>
            <?php if ($pendingPayments): ?>
                <div class="row g-3 mb-4">
                    <?php foreach ($pendingPayments as $po): ?>
                        <div class="col-md-5">
                            <article class="cashier-payment-card">
                                <header class="cashier-payment-card-header">
                                    <div class="cashier-payment-order">
                                        <span class="cashier-payment-eyebrow">ORDER <?= e($po['order_code']) ?></span>
                                        <strong class="cashier-payment-customer"><?= e($po['customer_name']) ?></strong>
                                    </div>
                                    <span class="cashier-payment-pending"><i class="bi bi-clock-history" aria-hidden="true"></i> Awaiting review</span>
                                </header>
                                <div class="cashier-payment-details">
                                    <div class="cashier-payment-detail">
                                        <span>Payment method</span>
                                        <strong><?= e($po['payment_method']) ?></strong>
                                    </div>
                                    <div class="cashier-payment-detail cashier-payment-detail-amount">
                                        <span>Order total</span>
                                        <strong>₱<?= number_format((float)$po['total_amount'], 2) ?></strong>
                                    </div>
                                </div>
                                <form method="post" class="cashier-payment-form">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                    <input type="hidden" name="action" value="update-payment">
                                    <input type="hidden" name="view" value="cashier">
                                    <input type="hidden" name="payment_id" value="<?= (int)$po['payment_id'] ?>">
                                    <fieldset class="cashier-payment-choice-fieldset">
                                        <legend class="cashier-payment-choice-legend">Choose payment outcome</legend>
                                        <div class="cashier-payment-options">
                                            <label class="cashier-payment-option cashier-payment-option-paid" for="payment-paid-<?= (int)$po['payment_id'] ?>">
                                                <input id="payment-paid-<?= (int)$po['payment_id'] ?>" type="radio" name="payment_status" value="Paid" required checked>
                                                <span class="cashier-payment-option-icon"><i class="bi bi-check-circle-fill" aria-hidden="true"></i></span>
                                                <span class="cashier-payment-option-copy"><strong>Paid</strong><small>Verify payment received</small></span>
                                            </label>
                                            <label class="cashier-payment-option cashier-payment-option-failed" for="payment-failed-<?= (int)$po['payment_id'] ?>">
                                                <input id="payment-failed-<?= (int)$po['payment_id'] ?>" type="radio" name="payment_status" value="Failed" required>
                                                <span class="cashier-payment-option-icon"><i class="bi bi-x-circle-fill" aria-hidden="true"></i></span>
                                                <span class="cashier-payment-option-copy"><strong>Failed</strong><small>Decline this payment</small></span>
                                            </label>
                                        </div>
                                    </fieldset>
                                    <button class="dash-action cashier-payment-submit" type="submit"><i class="bi bi-check2-circle" aria-hidden="true"></i> Confirm status</button>
                                </form>
                            </article>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="small-muted mb-4">All current payments are fully verified and up to date.</p>
            <?php endif; ?>

            <hr class="my-4">

            <!-- In-Store POS System -->
            <div class="p-3 border rounded-4 bg-light">
                <h4 class="h6 fw-bold mb-2">🛍️ In-Store POS (Point of Sale) Walk-in Ticket Creator</h4>
                <div class="row g-2">
                    <div class="col-md-5"><input class="form-control form-control-sm" placeholder="Walk-in Customer Name" id="pos-customer-name"></div>
                    <div class="col-md-4"><select class="form-select form-select-sm"><option>Cash Payment</option><option>GCash QR</option><option>Maya QR</option></select></div>
                    <div class="col-md-3"><button type="button" class="btn btn-warning btn-sm w-100 fw-bold text-dark" onclick="alert('In-Store POS Ticket Submitted Successfully!')">SUBMIT TICKET</button></div>
                </div>
            </div>
        </div>

    <?php elseif ($currentView === 'menu'): ?>
        <!-- PAGE 4: Manage Menu, Prices & Inventory -->
        <div class="border rounded-4 p-4 bg-white">
            <div class="d-flex align-items-center gap-2 mb-2">
                <i class="bi bi-card-list fs-4 text-primary"></i>
                <h3 class="h5 fw-bold mb-0">Stock Inventory & Menu Management</h3>
            </div>
            <p class="small-muted mb-3">Add new food/beverage items, update selling prices, adjust stock limits, and toggle product availability.</p>
            <form method="post" enctype="multipart/form-data" class="row g-2 align-items-end border rounded-4 p-3 mb-4 bg-light">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="action" value="save-product">
                <input type="hidden" name="view" value="menu">
                <div class="col-md-3"><label class="form-label fw-bold small" for="new-product-name">Item Name</label><input id="new-product-name" class="form-control form-control-sm" name="name" maxlength="150" required placeholder="e.g. Caramel Macchiato"></div>
                <div class="col-md-2"><label class="form-label fw-bold small" for="new-product-category">Category</label><select id="new-product-category" class="form-select form-select-sm" name="category_id" required><option value="">Choose category</option><?php foreach ($categories as $category): ?><option value="<?= (int)$category['category_id'] ?>"><?= e($category['category_name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-2"><label class="form-label fw-bold small" for="new-product-price">Price (₱)</label><input id="new-product-price" class="form-control form-control-sm" name="price" type="number" min="0" step="0.01" required placeholder="0.00"></div>
                <div class="col-md-2"><label class="form-label fw-bold small" for="new-product-stock">Stock Quantity</label><input id="new-product-stock" class="form-control form-control-sm" name="stock_quantity" type="number" min="0" step="1" placeholder="Unlimited"></div>
                <div class="col-md-2"><label class="form-label fw-bold small" for="new-product-status">Availability</label><select id="new-product-status" class="form-select form-select-sm" name="status"><option>Available</option><option>Unavailable</option></select></div>
                <div class="col-md-1"><button class="dash-action btn-sm w-100" type="submit">Add</button></div>
                <div class="col-12 col-md-8">
                    <label class="form-label fw-bold small" for="new-product-image">Product photo <span class="small-muted">(optional)</span></label>
                    <input id="new-product-image" class="form-control form-control-sm" type="file" name="product_image" accept="image/jpeg,image/png,image/webp">
                    <small class="small-muted">JPG, PNG, or WebP · up to 2 MB · up to 6000 × 6000 pixels</small>
                </div>
            </form>
            <?php if ($menuProducts): foreach ($menuProducts as $product): ?>
                <form method="post" enctype="multipart/form-data" class="row g-2 align-items-end border-bottom py-3">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="action" value="save-product">
                    <input type="hidden" name="view" value="menu">
                    <input type="hidden" name="product_id" value="<?= (int)$product['product_id'] ?>">
                    <div class="col-md-3"><label class="form-label small-muted">Item Name</label><input class="form-control form-control-sm" name="name" maxlength="150" required value="<?= e($product['name']) ?>"></div>
                    <div class="col-md-2"><label class="form-label small-muted">Category</label><select class="form-select form-select-sm" name="category_id" required><?php foreach ($categories as $category): ?><option value="<?= (int)$category['category_id'] ?>" <?= (int)$product['category_id'] === (int)$category['category_id'] ? 'selected' : '' ?>><?= e($category['category_name']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-2"><label class="form-label small-muted">Price (₱)</label><input class="form-control form-control-sm" name="price" type="number" min="0" step="0.01" required value="<?= e((string)$product['price']) ?>"></div>
                    <div class="col-md-2">
                        <label class="form-label small-muted">Stock Qty</label>
                        <input class="form-control form-control-sm <?= ($product['stock_quantity'] !== null && $product['stock_quantity'] < 10) ? 'border-danger text-danger fw-bold' : '' ?>" name="stock_quantity" type="number" min="0" step="1" placeholder="Unlimited" value="<?= $product['stock_quantity'] === null ? '' : (int)$product['stock_quantity'] ?>">
                        <?php if ($product['stock_quantity'] !== null && $product['stock_quantity'] < 10): ?><small class="text-danger fw-bold dashboard-low-stock-note">⚠️ Low Stock Alert</small><?php endif; ?>
                    </div>
                    <div class="col-md-2"><label class="form-label small-muted">Status</label><select class="form-select form-select-sm" name="status"><option <?= $product['status'] === 'Available' ? 'selected' : '' ?>>Available</option><option <?= $product['status'] === 'Unavailable' ? 'selected' : '' ?>>Unavailable</option></select></div>
                    <div class="col-md-1"><button class="dash-action btn-sm w-100" type="submit">Save</button></div>
                    <div class="col-12 d-flex flex-wrap align-items-center gap-3 mt-2">
                        <?php if (!empty($product['image'])): ?>
                            <img src="<?= e((string)$product['image']) ?>" alt="<?= e($product['name']) ?> current product photo" class="border rounded-3 object-fit-cover" style="width:72px;height:72px">
                        <?php else: ?>
                            <div class="border rounded-3 bg-light d-flex align-items-center justify-content-center text-secondary small" role="img" aria-label="No product photo uploaded" style="width:72px;height:72px">No photo</div>
                        <?php endif; ?>
                        <div class="flex-grow-1" style="min-width:min(100%,280px)">
                            <label class="form-label small-muted mb-1" for="product-image-<?= (int)$product['product_id'] ?>">Replace product photo</label>
                            <input id="product-image-<?= (int)$product['product_id'] ?>" class="form-control form-control-sm" type="file" name="product_image" accept="image/jpeg,image/png,image/webp">
                            <small class="small-muted">Optional · JPG, PNG, or WebP up to 2 MB. Leave empty to keep the current photo.</small>
                        </div>
                    </div>
                </form>
            <?php endforeach; else: ?><p class="small-muted">No menu items added yet.</p><?php endif; ?>

            <?php if ($role === 'Store'): ?>
                <hr class="my-4">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <h4 class="h6 fw-bold mb-1">Ingredient inventory</h4>
                        <p class="small-muted mb-0">Manually track supplies such as coffee, milk, and packaging. Orders do not automatically deduct ingredients.</p>
                    </div>
                    <span class="dash-pill"><?= count($ingredients) ?> ingredients</span>
                </div>
                <form method="post" class="row g-2 align-items-end border rounded-4 p-3 mb-4 bg-light">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="action" value="create-ingredient">
                    <input type="hidden" name="view" value="menu">
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-bold small" for="ingredient-name">Ingredient</label>
                        <input class="form-control form-control-sm" id="ingredient-name" name="ingredient_name" maxlength="120" required placeholder="e.g. Whole milk">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label fw-bold small" for="ingredient-unit">Unit</label>
                        <input class="form-control form-control-sm" id="ingredient-unit" name="unit" maxlength="20" required placeholder="kg, L, pcs">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label fw-bold small" for="ingredient-opening">Opening stock</label>
                        <input class="form-control form-control-sm" id="ingredient-opening" name="opening_quantity" type="number" min="0" max="999999999.999" step="0.001" value="0" required>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label fw-bold small" for="ingredient-reorder">Low-stock alert at</label>
                        <input class="form-control form-control-sm" id="ingredient-reorder" name="reorder_level" type="number" min="0" max="999999999.999" step="0.001" value="0" required>
                    </div>
                    <div class="col-6 col-md-2"><button class="dash-action btn-sm w-100" type="submit">Add ingredient</button></div>
                </form>

                <?php if ($ingredients): ?>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Ingredient</th><th>In stock</th><th>Low-stock alert</th><th>Adjust stock</th></tr></thead>
                            <tbody>
                                <?php foreach ($ingredients as $ingredient): ?>
                                    <?php $isLowStock = (float)$ingredient['stock_quantity'] <= (float)$ingredient['reorder_level']; ?>
                                    <tr>
                                        <td><strong><?= e($ingredient['ingredient_name']) ?></strong><br><span class="small-muted">Unit: <?= e($ingredient['unit']) ?></span></td>
                                        <td><span class="<?= $isLowStock ? 'text-danger fw-bold' : 'fw-bold' ?>"><?= number_format((float)$ingredient['stock_quantity'], 3) ?> <?= e($ingredient['unit']) ?></span><?php if ($isLowStock): ?><br><span class="small-muted text-danger">Low stock</span><?php endif; ?></td>
                                        <td><?= number_format((float)$ingredient['reorder_level'], 3) ?> <?= e($ingredient['unit']) ?></td>
                                        <td>
                                            <form method="post" class="d-flex flex-wrap gap-2 align-items-end">
                                                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                                <input type="hidden" name="action" value="adjust-ingredient">
                                                <input type="hidden" name="view" value="menu">
                                                <input type="hidden" name="ingredient_id" value="<?= (int)$ingredient['ingredient_id'] ?>">
                                                <label class="visually-hidden" for="ingredient-change-<?= (int)$ingredient['ingredient_id'] ?>">Stock change in <?= e($ingredient['unit']) ?> (use negative to remove)</label>
                                                <input class="form-control form-control-sm" id="ingredient-change-<?= (int)$ingredient['ingredient_id'] ?>" name="quantity_change" type="number" step="0.001" min="-999999999.999" max="999999999.999" placeholder="+/- <?= e($ingredient['unit']) ?>" required style="width:145px">
                                                <label class="visually-hidden" for="ingredient-reason-<?= (int)$ingredient['ingredient_id'] ?>">Reason for stock adjustment</label>
                                                <input class="form-control form-control-sm" id="ingredient-reason-<?= (int)$ingredient['ingredient_id'] ?>" name="reason" maxlength="160" placeholder="Reason (optional)" style="width:160px">
                                                <button class="dash-action-outline btn-sm" type="submit">Adjust</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="small-muted">No ingredients yet. Add your first ingredient above.</p>
                <?php endif; ?>

                <?php if ($ingredientMovements): ?>
                    <h5 class="h6 fw-bold mt-4">Recent stock changes</h5>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead><tr><th>Ingredient</th><th>Change</th><th>Reason</th><th>Date</th></tr></thead>
                            <tbody><?php foreach ($ingredientMovements as $movement): ?>
                                <tr>
                                    <td><?= e($movement['ingredient_name']) ?></td>
                                    <td class="<?= (float)$movement['quantity_change'] < 0 ? 'text-danger' : 'text-success' ?> fw-bold"><?= (float)$movement['quantity_change'] > 0 ? '+' : '' ?><?= number_format((float)$movement['quantity_change'], 3) ?> <?= e($movement['unit']) ?></td>
                                    <td><?= e($movement['reason'] ?: 'Manual adjustment') ?></td>
                                    <td><?= e($movement['created_at']) ?></td>
                                </tr>
                            <?php endforeach; ?></tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

    <?php elseif ($currentView === 'complaints'): ?>
        <!-- PAGE 5: Customer Complaints & Support Resolutions -->
        <div class="border rounded-4 p-4 bg-white">
            <div class="d-flex align-items-center gap-2 mb-2">
                <i class="bi bi-chat-left-text fs-4 text-danger"></i>
                <h3 class="h5 fw-bold mb-0">Customer Complaints & Support Resolutions</h3>
            </div>
            <p class="small-muted">Review customer support tickets, answer order inquiries, and mark complaints as resolved or in review.</p>
            <?php include __DIR__ . '/dashboard_complaints.php'; ?>
        </div>
    <?php endif; ?>

<?php elseif ($role === 'Delivery Rider'): ?>
    <?php if ($currentView === 'deliveries'): ?>
        <?php if (!$riderProfile): ?><div class="alert alert-warning">Your rider profile is not set up yet. Ask an administrator to link it to your account.</div><?php else: ?>
            <?php if ($riderActiveOrder): ?>
                <article class="rider-current-delivery mb-4" id="current-delivery" aria-labelledby="rider-current-delivery-title">
                    <div class="rider-current-delivery-header">
                        <div>
                            <span class="rider-current-eyebrow"><i aria-hidden="true"></i> CURRENT DELIVERY</span>
                            <h3 id="rider-current-delivery-title">Order code <?= e($riderActiveOrder['order_code']) ?></h3>
                            <p class="small-muted mb-0">For <?= e($riderActiveOrder['customer_name']) ?> · <?= e($riderActiveOrder['order_date']) ?></p>
                        </div>
                        <a class="rider-current-action" href="dashboard.php?view=history"><i class="bi bi-clock-history" aria-hidden="true"></i> Delivery history</a>
                    </div>

                    <div class="rider-current-statuses" aria-label="Current order and rider statuses">
                        <div><span>ORDER</span><strong><?= e($riderActiveOrder['order_status']) ?></strong></div>
                        <div><span>RIDER</span><strong><?= e($riderActiveOrder['delivery_status'] ?: 'Assigned') ?></strong></div>
                    </div>

                    <?php dashboard_render_rider_customer_contact($riderActiveOrder['customer_phone'] ?? null); ?>
                    <section class="delivery-chat mt-3" data-delivery-chat data-order-id="<?= (int)$riderActiveOrder['order_id'] ?>">
                        <div class="delivery-chat-header">
                            <strong>Browser chat with customer</strong>
                            <span>Private to you and the customer · active delivery only.</span>
                        </div>
                        <ol class="delivery-chat-messages" data-chat-messages role="log" aria-live="polite"></ol>
                        <p class="delivery-chat-status" data-chat-status role="status" aria-live="polite">Connecting to delivery chat…</p>
                        <form class="delivery-chat-form" data-delivery-chat-form>
                            <label class="delivery-chat-label" for="rider-delivery-chat-message">Message customer</label>
                            <textarea id="rider-delivery-chat-message" data-chat-input maxlength="1000" rows="2" placeholder="Write a message..." required></textarea>
                            <button type="submit" disabled>Send</button>
                        </form>
                    </section>

                    <div class="rider-current-details">
                        <div class="rider-current-route">
                            <div class="rider-current-stop">
                                <span class="rider-current-stop-icon rider-current-stop-icon--pickup"><i class="bi bi-shop" aria-hidden="true"></i></span>
                                <div><span>PICKUP</span><strong><?= e($riderActiveOrder['restaurant_name'] ?: 'Store details unavailable') ?></strong><small><?= $riderActiveOrder['order_status'] === 'Ready for Pickup' ? 'Ready for rider pickup' : 'Pickup completed' ?></small></div>
                            </div>
                            <div class="rider-current-route-line" aria-hidden="true"></div>
                            <div class="rider-current-stop">
                                <span class="rider-current-stop-icon rider-current-stop-icon--dropoff"><i class="bi bi-geo-alt-fill" aria-hidden="true"></i></span>
                                <div><span>DELIVER TO</span><strong><?= e($riderActiveOrder['delivery_address']) ?></strong><small><?= e($riderActiveOrder['customer_name']) ?></small></div>
                            </div>
                        </div>

                        <div class="rider-current-price">
                            <span class="rider-current-price-label">ORDER TOTAL</span>
                            <strong class="rider-current-total">₱<?= number_format((float)$riderActiveOrder['total_amount'], 2) ?></strong>
                            <span class="rider-current-price-label mt-3">RIDER PAYOUT</span>
                            <strong>₱<?= number_format(RIDER_DELIVERY_BASE_FEE, 2) ?> base + ₱<?= number_format(RIDER_DELIVERY_RATE_PER_KM, 2) ?>/km</strong>
                            <small>Final payout is calculated after delivery.</small>
                            <?php if ($riderActiveOrder['estimated_time']): ?>
                                <span class="rider-current-eta"><i class="bi bi-clock" aria-hidden="true"></i> ETA <?= e($riderActiveOrder['estimated_time']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (!empty($riderActiveOrder['delivery_id'])): ?>
                        <?php
                        $riderMapDeliveryId = (int)$riderActiveOrder['delivery_id'];
                        $riderMapCustomerLatitude = $riderActiveOrder['customer_latitude'] ?? null;
                        $riderMapCustomerLongitude = $riderActiveOrder['customer_longitude'] ?? null;
                        $riderMapStoreLatitude = $riderActiveOrder['restaurant_latitude'] ?? null;
                        $riderMapStoreLongitude = $riderActiveOrder['restaurant_longitude'] ?? null;
                        $riderMapLiveLatitude = $riderActiveOrder['rider_latitude'] ?? null;
                        $riderMapLiveLongitude = $riderActiveOrder['rider_longitude'] ?? null;
                        $riderMapLiveAccuracy = $riderActiveOrder['rider_location_accuracy'] ?? null;
                        $riderMapLiveUpdatedAt = $riderActiveOrder['rider_location_updated_at'] ?? null;
                        include __DIR__ . '/rider_local_map.php';
                        unset(
                            $riderMapDeliveryId,
                            $riderMapCustomerLatitude,
                            $riderMapCustomerLongitude,
                            $riderMapStoreLatitude,
                            $riderMapStoreLongitude,
                            $riderMapLiveLatitude,
                            $riderMapLiveLongitude,
                            $riderMapLiveAccuracy,
                            $riderMapLiveUpdatedAt
                        );
                        ?>
                        <section class="rider-live-location mt-3"
                                 data-rider-live-location
                                 data-delivery-id="<?= (int)$riderActiveOrder['delivery_id'] ?>"
                                 data-csrf-token="<?= e($csrf) ?>">
                            <strong>Share live location with this customer</strong>
                            <p class="mb-2">Your location is visible only to this order's customer while this delivery is active. GPS sharing works only inside Lianga, Surigao del Sur, requires your permission, and stops when the delivery is completed. You can stop it any time.</p>
                            <div class="rider-live-location-actions">
                                <button class="dash-action" type="button" data-rider-location-start>Start sharing location</button>
                                <button class="dash-action-outline" type="button" data-rider-location-stop hidden>Stop sharing</button>
                            </div>
                            <p class="rider-live-location-status mb-0" data-rider-location-status role="status" aria-live="polite">Live location is off. Start sharing only when you are ready.</p>
                        </section>
                        <div class="rider-current-controls mt-3">
                            <h4 class="h6 fw-bold mb-2">Delivery controls</h4>
                            <form method="post" enctype="multipart/form-data" data-delivery-location data-delivery-id="<?= (int)$riderActiveOrder['delivery_id'] ?>">
                                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                <input type="hidden" name="action" value="delivery-status">
                                <input type="hidden" name="view" value="deliveries">
                                <input type="hidden" name="delivery_id" value="<?= (int)$riderActiveOrder['delivery_id'] ?>">
                                <input type="hidden" name="distance_method" value="">
                                <input type="hidden" name="pickup_latitude" value="">
                                <input type="hidden" name="pickup_longitude" value="">
                                <input type="hidden" name="dropoff_latitude" value="">
                                <input type="hidden" name="dropoff_longitude" value="">
                                <p class="small-muted mb-2" data-location-status role="status" aria-live="polite">Road route uses the public OSRM demo and sends precise pins to that service; it has no live traffic or production guarantee. OpenStreetMap tiles reveal the displayed map area.</p>
                                <?php if ($riderActiveOrder['delivery_status'] === 'In Transit'): ?>
                                    <div class="delivery-camera mb-2" data-delivery-camera>
                                        <div class="delivery-camera-actions">
                                            <button class="dash-action" type="button" data-camera-open aria-controls="delivery-camera-video-<?= (int)$riderActiveOrder['delivery_id'] ?>">
                                                <i class="bi bi-camera-fill" aria-hidden="true"></i> Open camera
                                            </button>
                                            <button class="dash-action" type="button" data-camera-capture hidden disabled>Take photo</button>
                                            <button class="dash-action-outline" type="button" data-camera-retake hidden>Retake photo</button>
                                        </div>
                                        <video class="delivery-camera-preview" id="delivery-camera-video-<?= (int)$riderActiveOrder['delivery_id'] ?>" data-camera-video autoplay muted playsinline hidden></video>
                                        <img class="delivery-camera-preview" data-camera-photo alt="Delivery proof photo preview" hidden>
                                        <p class="delivery-camera-message small-muted" data-camera-status role="status" aria-live="polite">Open the camera and allow access when your browser asks.</p>
                                        <div>
                                            <label class="form-label fw-bold mb-1" for="delivery-proof-<?= (int)$riderActiveOrder['delivery_id'] ?>">Or choose a photo (max 5 MB)</label>
                                            <input class="form-control" id="delivery-proof-<?= (int)$riderActiveOrder['delivery_id'] ?>" type="file" name="proof_image" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                                        </div>
                                        <div>
                                            <label class="form-label fw-bold mb-1" for="delivery-distance-<?= (int)$riderActiveOrder['delivery_id'] ?>">Manual distance fallback (km)</label>
                                            <input class="form-control" id="delivery-distance-<?= (int)$riderActiveOrder['delivery_id'] ?>" type="number" name="manual_distance_km" min="0" max="1000" step="0.01" placeholder="Use only if GPS is unavailable">
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <button class="dash-action fw-bold text-dark bg-warning" name="status" value="<?= $riderActiveOrder['delivery_status'] === 'Assigned' ? 'In Transit' : 'Delivered' ?>" type="submit">
                                    <?= $riderActiveOrder['delivery_status'] === 'Assigned' ? 'Confirm pickup & start delivery' : 'Mark delivered' ?>
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>
                    <p class="rider-current-note mb-0">Route distance and time follow mapped roads; actual travel time may vary. Use the navigation link for turn-by-turn directions.</p>
                </article>
            <?php elseif (!$riderCanAccept): ?>
                <div class="alert alert-warning" role="status">Your rider status is <strong><?= e($riderProfile['status']) ?></strong>; new requests are paused.</div>
            <?php else: ?>
                <div class="alert alert-light border" role="status">You do not have a current delivery. Browse Available Requests to accept one.</div>
            <?php endif; ?>
        <?php endif; ?>
    <?php elseif ($currentView === 'requests'): ?>
        <div class="rider-requests-heading">
            <div><span>RIDER TASKS</span><h3 class="h5 fw-bold mb-0">Available Delivery Requests</h3></div>
            <span class="rider-requests-count"><?= count($availableDeliveries) ?> available</span>
        </div>
        <?php if (!$riderProfile): ?>
            <div class="alert alert-warning" role="status">Your rider profile is not set up yet. Ask an administrator to link it to your account.</div>
        <?php elseif ($availableDeliveries && !$riderCanAccept): ?>
            <div class="alert alert-info" role="status">You can review open requests while delivering. Finish your current delivery before accepting another.</div>
        <?php elseif (!$availableDeliveries): ?>
            <div class="alert alert-light border" role="status">There are no unassigned delivery requests ready for pickup right now.</div>
        <?php endif; ?>
        <?php foreach ($availableDeliveries as $delivery): ?>
            <article class="border rounded-4 p-3 mb-3 bg-white">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h4 class="h6 fw-bold mb-1">Order code <?= e($delivery['order_code']) ?> · <?= e($delivery['customer_name']) ?></h4>
                        <p class="small-muted mb-1">📅 Requested: <strong><?= e($delivery['order_date']) ?></strong></p>
                        <span class="rider-order-status">READY FOR PICKUP</span>
                        <p class="small-muted mb-1">Pickup at <strong><?= e($delivery['restaurant_name']) ?></strong></p>
                        <p class="small-muted mb-0">Deliver to <strong><?= e($delivery['delivery_address']) ?></strong></p>
                        <div class="rider-order-pricing mt-3">
                            <p><span>Order total</span><strong>₱<?= number_format((float)$delivery['total_amount'], 2) ?></strong></p>
                            <p><span>Rider payout</span><strong>₱<?= number_format(RIDER_DELIVERY_BASE_FEE, 2) ?> base + ₱<?= number_format(RIDER_DELIVERY_RATE_PER_KM, 2) ?>/km</strong></p>
                            <small>Final rider payout is calculated after delivery from GPS straight-line or manually entered distance.</small>
                        </div>
                    </div>
                    <form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="accept-delivery"><input type="hidden" name="view" value="deliveries"><input type="hidden" name="delivery_id" value="<?= (int)$delivery['delivery_id'] ?>"><button class="dash-action fw-bold" type="submit"<?= $riderCanAccept ? '' : ' disabled title="Finish your current delivery before accepting another request."' ?>>ACCEPT DELIVERY</button></form>
                </div>
            </article>
        <?php endforeach; ?>
    <?php elseif ($currentView === 'history'): ?>
        <h3 class="h5 fw-bold mb-1">Delivery History</h3>
        <p class="small-muted mb-3">Completed deliveries only. Your current delivery and its controls are under Deliveries.</p>
        <?php if (!$riderDeliveries): ?><p class="small-muted">No completed deliveries yet.</p><?php endif; ?>
        <?php foreach ($riderDeliveries as $delivery): ?>
            <article class="border rounded-4 p-3 mb-3 bg-white" data-delivery-id="<?= (int)$delivery['delivery_id'] ?>" data-delivery-status="<?= e($delivery['delivery_status']) ?>">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h4 class="h6 fw-bold mb-1">Order code <?= e($delivery['order_code']) ?> · <?= e($delivery['customer_name']) ?></h4>
                        <p class="small-muted mb-1">📅 Requested: <strong><?= e($delivery['order_date']) ?></strong></p>
                        <p class="small-muted mb-1"><?= e($delivery['restaurant_name']) ?> to <?= e($delivery['delivery_address']) ?></p>
                        <span class="dash-pill">Order: <?= e($delivery['order_status']) ?></span>
                        <span class="dash-pill">Rider: <?= e($delivery['delivery_status']) ?></span>
                        <p class="small-muted mt-2 mb-0">Order total: <strong>₱<?= number_format((float)$delivery['total_amount'], 2) ?></strong></p>
                        <?php if ($delivery['estimated_time'] && $delivery['delivery_status'] !== 'Delivered'): ?><p class="small-muted mt-2 mb-0">⏱️ Estimated arrival: <?= e($delivery['estimated_time']) ?></p><?php endif; ?>
                        <?php if ($delivery['actual_time']): ?><p class="small-muted mt-2 mb-0 text-success fw-bold">✓ Delivered & Completed on: <?= e($delivery['actual_time']) ?></p><?php endif; ?>
                        <?php if ($delivery['rider_earning'] !== null): ?>
                            <p class="small-muted mt-2 mb-0">Final rider payout: <strong>₱<?= number_format((float)$delivery['rider_earning'], 2) ?></strong> · <?= number_format((float)$delivery['distance_km'], 2) ?> km (<?= $delivery['distance_method'] === 'gps' ? 'GPS straight-line estimate' : 'manual' ?>)</p>
                        <?php elseif ($delivery['delivery_status'] !== 'Delivered'): ?>
                            <p class="small-muted mt-2 mb-0">Rider payout: <strong>₱<?= number_format(RIDER_DELIVERY_BASE_FEE, 2) ?> base + ₱<?= number_format(RIDER_DELIVERY_RATE_PER_KM, 2) ?>/km</strong> · finalized after delivery.</p>
                        <?php endif; ?>
                        <?php if (!empty($delivery['proof_image']) && $delivery['delivery_status'] === 'Delivered'): ?>
                            <div class="rider-proof-card">
                                <div class="rider-proof-heading">
                                    <span class="rider-proof-icon"><i class="bi bi-camera-fill" aria-hidden="true"></i></span>
                                    <div><strong>Delivery photo proof</strong><small>Order code <?= e($delivery['order_code']) ?> · <?= e($delivery['actual_time'] ?: 'Completed') ?></small></div>
                                </div>
                                <a class="rider-proof-image-link" href="delivery_proof.php?order_id=<?= (int)$delivery['order_id'] ?>" target="_blank" rel="noopener" aria-label="Open full delivery photo proof for order code <?= e($delivery['order_code']) ?>">
                                    <img class="rider-proof-image" src="delivery_proof.php?order_id=<?= (int)$delivery['order_id'] ?>" alt="Delivery photo proof for order code <?= e($delivery['order_code']) ?>" loading="lazy">
                                    <span class="rider-proof-open"><i class="bi bi-arrows-fullscreen" aria-hidden="true"></i> View full photo</span>
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    <?php elseif ($currentView === 'income'): ?>
        <div class="mb-4">
            <p class="text-uppercase fw-bold mb-1 dashboard-section-eyebrow" style="letter-spacing:1.5px;color:#ff7900">RIDER FINANCIALS</p>
            <h2 class="h4 fw-bold mb-1">Delivery income</h2>
            <p class="small-muted mb-0">Payout formula: ₱5 base + ₱5 per kilometer. GPS distances are straight-line estimates, not road distances.</p>
        </div>
        <?php if (!$riderIncome): ?>
            <div class="alert alert-warning" role="status">Your rider profile is not linked to this account.</div>
        <?php else: ?>
            <div class="row g-3 mb-4">
                <div class="col-12 col-md-6">
                    <article class="dash-card">
                        <p class="small-muted mb-1">Recorded income · <?= e(date('F Y')) ?></p>
                        <strong class="h3 fw-bold">₱<?= number_format((float)$riderIncome['month_income'], 2) ?></strong>
                    </article>
                </div>
                <div class="col-12 col-md-6">
                    <article class="dash-card">
                        <p class="small-muted mb-1">Lifetime recorded income</p>
                        <strong class="h3 fw-bold">₱<?= number_format((float)$riderIncome['lifetime_income'], 2) ?></strong>
                        <p class="small-muted mb-0"><?= (int)$riderIncome['recorded_deliveries'] ?> deliveries · <?= number_format((float)$riderIncome['recorded_distance'], 2) ?> km recorded</p>
                    </article>
                </div>
            </div>
            <p class="small-muted">Pickup coordinates are held in this browser session. At completion, both GPS points are sent to EAT2Go for calculation, then discarded; no external map service is contacted. Older deliveries without recorded distances are excluded from totals.</p>
            <h3 class="h6 fw-bold mt-4">Recent completed deliveries</h3>
            <?php $recordedIncomeHistory = array_values(array_filter($riderIncomeHistory, static fn($delivery) => $delivery['rider_earning'] !== null)); ?>
            <?php if (!$recordedIncomeHistory): ?>
                <p class="small-muted">No delivery income has been recorded yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead><tr><th>Order</th><th>Completed</th><th>Distance</th><th>Method</th><th>Income</th></tr></thead>
                        <tbody><?php foreach ($recordedIncomeHistory as $delivery): ?>
                            <tr>
                                <td><?= e($delivery['order_code']) ?></td>
                                <td><?= e($delivery['actual_time']) ?></td>
                                <td><?= number_format((float)$delivery['distance_km'], 2) ?> km</td>
                                <td><?= $delivery['distance_method'] === 'gps' ? 'GPS estimate' : 'Manual' ?></td>
                                <td class="fw-bold">₱<?= number_format((float)$delivery['rider_earning'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?></tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    <?php elseif ($currentView === 'profile'): ?>
        <div class="mb-4">
            <p class="text-uppercase fw-bold mb-1 dashboard-section-eyebrow" style="letter-spacing:1.5px;color:#ff7900">RIDER ACCOUNT</p>
            <h2 class="h4 fw-bold mb-1">Rider profile</h2>
            <p class="small-muted mb-0">Keep your contact and vehicle details current for delivery coordination.</p>
        </div>
        <?php if (!$riderProfile): ?>
            <div class="alert alert-warning" role="status">Your rider profile is not linked to this account. Contact an administrator.</div>
        <?php else: ?>
            <form method="post" class="row g-3">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="action" value="save-role-profile">
                <input type="hidden" name="view" value="profile">
                <div class="col-12 col-md-6">
                    <label class="form-label fw-bold" for="rider-profile-name">Full name</label>
                    <input class="form-control" id="rider-profile-name" name="profile_name" autocomplete="name" maxlength="120" value="<?= e($riderProfile['name']) ?>" required>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label fw-bold" for="rider-profile-phone">Phone number</label>
                    <input class="form-control" id="rider-profile-phone" name="phone" type="tel" autocomplete="tel" maxlength="30" value="<?= e($riderProfile['phone']) ?>">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label fw-bold" for="rider-profile-vehicle">Vehicle number</label>
                    <input class="form-control" id="rider-profile-vehicle" name="vehicle_number" maxlength="50" value="<?= e($riderProfile['vehicle_number']) ?>">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label fw-bold" for="rider-account-email">Account email</label>
                    <input class="form-control" id="rider-account-email" value="<?= e((string)($user['email'] ?? '')) ?>" readonly>
                    <small class="small-muted">Used for sign-in; contact an administrator to change it.</small>
                </div>
                <div class="col-12">
                    <button class="dash-action" type="submit"><i class="bi bi-check2-circle" aria-hidden="true"></i> Save rider profile</button>
                </div>
            </form>
        <?php endif; ?>
    <?php endif; ?>

<?php elseif ($role === 'Admin'): ?>
    <?php if ($currentView === 'overview'): ?>
        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3"><article class="dash-card"><p class="small-muted mb-1">System Revenue</p><strong class="h3 text-success">₱<?= number_format(array_sum(array_column($orders, 'total_amount')), 2) ?></strong></article></div>
            <div class="col-6 col-xl-3"><article class="dash-card"><p class="small-muted mb-1">Total Registered Users</p><strong class="h3"><?= (int)($dashboardCounts['users'] ?? 0) ?></strong></article></div>
            <div class="col-6 col-xl-3"><article class="dash-card"><p class="small-muted mb-1">Active Partner Stores</p><strong class="h3"><?= (int)($dashboardCounts['stores'] ?? 0) ?></strong></article></div>
            <div class="col-6 col-xl-3"><article class="dash-card"><p class="small-muted mb-1">Unverified Payments</p><strong class="h3"><?= (int)($dashboardCounts['pending_payments'] ?? 0) ?></strong></article></div>
        </div>
        <h3 class="h5 fw-bold mb-3">System Activity & User Accounts</h3>
        <div class="table-responsive bg-white border rounded-4 p-3"><table class="table align-middle"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Joined</th></tr></thead><tbody><?php foreach ($accounts as $account): ?><tr><td><?php if ($account['role'] === 'Customer' && !empty($account['customer_id'])): ?><a class="fw-bold" href="dashboard.php?view=customers&amp;customer_id=<?= (int)$account['customer_id'] ?>"><?= e($account['full_name']) ?></a><?php else: ?><?= e($account['full_name']) ?><?php endif; ?></td><td><?= e($account['email']) ?></td><td><span class="badge bg-light text-dark fw-bold"><?= e($account['role']) ?></span></td><td><?= e($account['created_at']) ?></td></tr><?php endforeach; ?></tbody></table></div>

    <?php elseif ($currentView === 'restaurants'): ?>
        <h3 class="h5 fw-bold mb-3">Partner Stores & Approvals</h3>
        <?php foreach ($restaurants as $restaurant): ?>
            <article class="admin-restaurant-card border rounded-4 p-3 mb-3 bg-white">
                <div class="row g-3 align-items-start">
                    <div class="col-md-7">
                        <strong>🏪 <?= e($restaurant['restaurant_name']) ?></strong>
                        <p class="small-muted mb-1">Owner: <?= e($restaurant['owner_name'] ?: 'Unassigned') ?></p>
                        <?php if ((int)$restaurant['admin_approved'] === 1): ?>
                            <span class="badge text-bg-success">Approved</span>
                        <?php else: ?>
                            <span class="badge text-bg-warning">Waiting for admin approval</span>
                            <?php if ($restaurant['owner_user_id']): ?>
                                <form method="post" class="mt-2">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                    <input type="hidden" name="action" value="approve-store">
                                    <input type="hidden" name="view" value="restaurants">
                                    <input type="hidden" name="restaurant_id" value="<?= (int)$restaurant['restaurant_id'] ?>">
                                    <button class="dash-action btn-sm" type="submit">Approve store</button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-5">
                        <form method="post" class="admin-restaurant-control-form">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="restaurant-status">
                            <input type="hidden" name="view" value="restaurants">
                            <input type="hidden" name="restaurant_id" value="<?= (int)$restaurant['restaurant_id'] ?>">
                            <label class="admin-restaurant-field-label" for="restaurant-status-<?= (int)$restaurant['restaurant_id'] ?>">Availability</label>
                            <div class="admin-restaurant-control-group">
                                <select class="form-select admin-restaurant-select" id="restaurant-status-<?= (int)$restaurant['restaurant_id'] ?>" name="status">
                                    <?php foreach (['Open', 'Closed', 'Inactive'] as $status): ?>
                                        <option <?= $restaurant['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="dash-action btn-sm admin-restaurant-action" type="submit">Save</button>
                            </div>
                        </form>
                    </div>
                    <div class="col-12">
                        <form method="post" class="admin-restaurant-control-form">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="assign-store">
                            <input type="hidden" name="view" value="restaurants">
                            <input type="hidden" name="restaurant_id" value="<?= (int)$restaurant['restaurant_id'] ?>">
                            <label class="admin-restaurant-field-label" for="restaurant-owner-<?= (int)$restaurant['restaurant_id'] ?>">Store account</label>
                            <div class="admin-restaurant-control-group">
                                <select class="form-select admin-restaurant-select" id="restaurant-owner-<?= (int)$restaurant['restaurant_id'] ?>" name="owner_user_id">
                                    <option value="">Unassigned</option>
                                    <?php foreach ($storeAccounts as $account): ?>
                                        <option value="<?= (int)$account['id'] ?>" <?= (int)$restaurant['owner_user_id'] === (int)$account['id'] ? 'selected' : '' ?>>
                                            <?= e($account['full_name'] . ' (' . $account['email'] . ')') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="dash-action btn-sm admin-restaurant-action" type="submit">Assign</button>
                            </div>
                        </form>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>

    <?php elseif ($currentView === 'store-requests'): ?>
        <h3 class="h5 fw-bold mb-2">Pending Store Requests</h3>
        <p class="small-muted mb-3">Review the submitted store details. Approved owners can then sign in and manage their store.</p>
        <?php if (!$storeRequests): ?>
            <p class="small-muted">There are no pending store requests.</p>
        <?php endif; ?>
        <?php foreach ($storeRequests as $request): ?>
            <article class="border rounded-4 p-3 mb-3 bg-white">
                <div class="row g-3 align-items-center">
                    <div class="col-md-8">
                        <h4 class="h6 fw-bold mb-2"><?= e($request['restaurant_name']) ?></h4>
                        <p class="small-muted mb-1">Owner account: <?= e($request['owner_name']) ?> · <?= e($request['owner_email']) ?></p>
                        <p class="small-muted mb-1">Contact: <?= e($request['contact_number'] ?: 'Not provided') ?></p>
                        <p class="small-muted mb-1">Address: <?= e($request['address']) ?></p>
                        <p class="small-muted mb-0">Requested: <?= e($request['created_at']) ?></p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="approve-store">
                            <input type="hidden" name="view" value="store-requests">
                            <input type="hidden" name="restaurant_id" value="<?= (int)$request['restaurant_id'] ?>">
                            <button class="dash-action" type="submit">Approve store</button>
                        </form>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>

    <?php elseif ($currentView === 'customers'): ?>
        <?php include __DIR__ . '/dashboard_customers.php'; ?>

    <?php elseif ($currentView === 'orders'): ?>
        <h3 class="h5 fw-bold mb-3">System Orders & Audits</h3>
        <?php include __DIR__ . '/dashboard_orders.php'; ?>

    <?php elseif ($currentView === 'complaints'): ?>
        <h3 class="h5 fw-bold mb-3">System Customer Complaints</h3>
        <?php include __DIR__ . '/dashboard_complaints.php'; ?>
    <?php endif; ?>
<?php endif; ?>

<?php if (!($role === 'Store' && $currentView === 'profile')): ?>
    <hr class="my-4"><div class="row g-2 small-muted"><div class="col-12 col-md-4"><strong class="text-dark">Account name:</strong> <?= e($user['full_name']) ?></div><div class="col-12 col-md-4"><strong class="text-dark">Email:</strong> <?= e($user['email']) ?></div><div class="col-12 col-md-4"><strong class="text-dark">Role:</strong> <?= e($role) ?></div></div>
<?php endif; ?>
