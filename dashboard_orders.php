<?php $ordersToRender = $ordersToRender ?? $orders; ?>
<?php if (!$ordersToRender): ?>
    <?php if (in_array($role, ['Store', 'Staff'], true)): ?>
        <div class="store-orders-empty">
            <span><i class="bi bi-receipt" aria-hidden="true"></i></span>
            <strong><?= $ordersTab === 'history' ? 'No order history yet' : 'No active orders right now' ?></strong>
            <p><?= $ordersTab === 'history' ? 'Completed orders will appear here.' : 'New customer requests will show up here when they arrive.' ?></p>
        </div>
    <?php else: ?>
        <p class="small-muted">No orders to show yet.</p>
    <?php endif; ?>
<?php endif; ?>
<?php foreach ($ordersToRender as $order): ?>
    <?php
    $nextStatuses = $allowedOrderActions[$order['status']] ?? [];
    if ($order['fulfillment_type'] === 'Delivery' && $order['status'] === 'Ready for Pickup') $nextStatuses = [];
    if ($role === 'Admin' && in_array($order['status'], ['Pending', 'Confirmed'], true)) $nextStatuses[] = 'Cancelled';
    $statusClass = strtolower(str_replace(' ', '-', $order['status']));
    ?>
    <article class="store-order-card border rounded-4 p-3 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div><h4 class="h6 fw-bold">Order code <?= e($order['order_code']) ?> · <?= e($order['customer_name']) ?></h4>
                <p class="small-muted mb-1"><?= e($order['items'] ?? '') ?></p>
                <p class="small-muted mb-1"><?= e($order['fulfillment_type']) ?> · <?= e($order['delivery_address']) ?></p>
                <p class="small-muted mb-1"><?= e($order['order_date']) ?> · <?= e($order['payment_method'] ?? 'No payment yet') ?> · <?= e($order['payment_status'] ?? 'Unpaid') ?></p>
                <?php if ($order['estimated_ready_at']): ?><p class="small-muted mb-0">Estimated ready: <?= e($order['estimated_ready_at']) ?></p><?php endif; ?>
                <?php if ($role === 'Store' && $order['fulfillment_type'] === 'Delivery'): ?>
                    <?php if ($order['status'] === 'Delivered'): ?>
                        <?php if (!empty($order['has_delivery_proof'])): ?>
                            <section class="store-delivery-proof" aria-label="Delivery arrival proof for order code <?= e($order['order_code']) ?>">
                                <strong class="store-delivery-proof-heading"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> Rider confirmed delivery</strong>
                                <?php if ($order['delivery_actual_time']): ?><p class="store-delivery-proof-time">Completed at <?= e($order['delivery_actual_time']) ?></p><?php endif; ?>
                                <a href="delivery_proof.php?order_id=<?= (int)$order['order_id'] ?>" target="_blank" rel="noopener">
                                    <img class="store-delivery-proof-image" src="delivery_proof.php?order_id=<?= (int)$order['order_id'] ?>" alt="Rider's delivery arrival photo for order code <?= e($order['order_code']) ?>" loading="lazy">
                                </a>
                                <a class="store-delivery-proof-link" href="delivery_proof.php?order_id=<?= (int)$order['order_id'] ?>" target="_blank" rel="noopener">View arrival photo</a>
                            </section>
                        <?php else: ?>
                            <p class="store-delivery-proof-missing" role="status">Marked delivered, but no rider arrival photo is available for this order.</p>
                        <?php endif; ?>
                    <?php elseif ($order['status'] === 'Out for Delivery'): ?>
                        <div class="store-delivery-proof-pending" role="status">
                            <strong><i class="bi bi-camera" aria-hidden="true"></i> Rider is on the way</strong>
                            <span>The arrival photo will appear on this order after the rider marks it delivered.</span>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <div class="text-end"><span class="dash-pill store-order-status store-order-status--<?= e($statusClass) ?>"><?= e($order['status']) ?></span><p class="fw-bold mt-2 mb-0">₱<?= number_format((float)$order['total_amount'], 2) ?></p></div>
        </div>
        <?php if ($nextStatuses): ?><form method="post" class="d-flex flex-wrap gap-2 mt-3"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="update-order"><input type="hidden" name="view" value="orders"><input type="hidden" name="order_id" value="<?= (int)$order['order_id'] ?>"><select class="form-select w-auto" name="status"><?php foreach ($nextStatuses as $status): ?><option value="<?= e($status) ?>"><?= e($status) ?></option><?php endforeach; ?></select><button class="dash-action" type="submit">Update order</button></form><?php endif; ?>
        <?php if (in_array($role, ['Admin', 'Store', 'Staff'], true) && $order['payment_id'] && $order['payment_status'] === 'Pending'): ?><form method="post" class="d-flex flex-wrap gap-2 mt-2"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="update-payment"><input type="hidden" name="payment_id" value="<?= (int)$order['payment_id'] ?>"><select class="form-select w-auto" name="payment_status"><option>Paid</option><option>Failed</option></select><button class="dash-action-outline" type="submit">Verify payment</button></form><?php endif; ?>
    </article>
<?php endforeach; ?>
