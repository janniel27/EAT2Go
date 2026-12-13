<?php if (!$complaints): ?><p class="small-muted">No customer complaints have been submitted.</p><?php endif; ?>
<?php foreach ($complaints as $complaint): ?>
    <article class="border rounded-4 p-3 mb-3">
        <div class="d-flex flex-wrap justify-content-between gap-2"><div><h4 class="h6 fw-bold"><?= e($complaint['subject']) ?></h4><p class="small-muted mb-1">From <?php if (($role ?? '') === 'Admin'): ?><a href="dashboard.php?view=customers&amp;customer_id=<?= (int)$complaint['customer_id'] ?>"><?= e($complaint['customer_name']) ?></a><?php else: ?><?= e($complaint['customer_name']) ?><?php endif; ?><?= $complaint['order_id'] ? ' · Order code ' . e($complaint['order_code']) : '' ?> · <?= e($complaint['created_at']) ?></p><p class="mb-1"><?= nl2br(e($complaint['message'])) ?></p><?php if ($complaint['admin_response']): ?><p class="small-muted mb-0">Response: <?= nl2br(e($complaint['admin_response'])) ?></p><?php endif; ?></div><span class="dash-pill"><?= e($complaint['status']) ?></span></div>
        <form method="post" class="row g-2 mt-2">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="manage-complaint">
            <input type="hidden" name="view" value="complaints">
            <input type="hidden" name="complaint_id" value="<?= (int)$complaint['complaint_id'] ?>">
            <div class="col-md-3">
                <select class="form-select" name="status" aria-label="Complaint status">
                    <?php foreach (['Open', 'In Review', 'Resolved', 'Rejected'] as $status): ?>
                        <option value="<?= e($status) ?>" <?= $complaint['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-7"><textarea class="form-control" name="admin_response" maxlength="5000" rows="2" placeholder="Response to customer"><?= e($complaint['admin_response']) ?></textarea></div>
            <div class="col-md-2"><button class="dash-action" type="submit">Update</button></div>
        </form>
    </article>
<?php endforeach; ?>
