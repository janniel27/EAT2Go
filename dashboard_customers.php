<?php if ($selectedCustomer): ?>
    <?php
    $customerOnline = (bool)$selectedCustomer['is_online'];
    $customerLastSeen = $selectedCustomer['last_seen_at'] !== null
        ? date('M j, Y g:i A', strtotime((string)$selectedCustomer['last_seen_at']))
        : 'No online activity recorded';
    ?>
    <a class="btn btn-outline-secondary btn-sm mb-3" href="dashboard.php?view=customers"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>All customers</a>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <p class="small-muted mb-1">CUSTOMER PROFILE</p>
            <h2 class="h4 fw-bold mb-1"><?= e($selectedCustomer['name']) ?></h2>
            <p class="small-muted mb-0"><?= e($selectedCustomer['email']) ?></p>
        </div>
        <span class="badge rounded-pill <?= $customerOnline ? 'text-bg-success' : 'text-bg-secondary' ?>"
              data-customer-presence="<?= (int)$selectedCustomer['customer_id'] ?>">
            <?= $customerOnline ? 'Online' : 'Offline' ?>
        </span>
    </div>
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6">
            <article class="dash-card">
                <p class="small-muted mb-1">ONLINE STATUS</p>
                <strong class="h5 mb-1" data-customer-presence-label="<?= (int)$selectedCustomer['customer_id'] ?>"><?= $customerOnline ? 'Online now' : 'Offline' ?></strong>
                <p class="small-muted mb-0">Last seen: <time data-customer-last-seen="<?= (int)$selectedCustomer['customer_id'] ?>"><?= e($customerLastSeen) ?></time></p>
            </article>
        </div>
        <div class="col-12 col-md-6">
            <article class="dash-card">
                <p class="small-muted mb-1">CONTACT</p>
                <p class="mb-1"><?= e($selectedCustomer['phone'] ?: 'Phone not provided') ?></p>
                <p class="small-muted mb-0"><?= e($selectedCustomer['address'] ?: 'Address not provided') ?></p>
            </article>
        </div>
    </div>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h3 class="h5 fw-bold mb-0">Customer complaints</h3>
        <span class="badge rounded-pill text-bg-light text-dark"><?= count($selectedCustomerComplaints) ?> total</span>
    </div>
    <?php if (!$selectedCustomerComplaints): ?>
        <div class="border rounded-4 p-4 text-center">
            <i class="bi bi-chat-left-text fs-2 text-secondary" aria-hidden="true"></i>
            <p class="small-muted mt-2 mb-0">This customer has not submitted any complaints.</p>
        </div>
    <?php endif; ?>
    <?php foreach ($selectedCustomerComplaints as $complaint): ?>
        <article class="border rounded-4 p-3 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div>
                    <h4 class="h6 fw-bold mb-1"><?= e($complaint['subject']) ?></h4>
                    <p class="small-muted mb-2">
                        <?= $complaint['order_id'] ? 'Order code ' . e($complaint['order_code']) . ' · ' : '' ?>
                        <?= e($complaint['created_at']) ?>
                    </p>
                </div>
                <span class="dash-pill"><?= e($complaint['status']) ?></span>
            </div>
            <p class="mb-2"><?= nl2br(e($complaint['message'])) ?></p>
            <?php if ($complaint['admin_response']): ?>
                <p class="small-muted mb-0"><strong>Admin response:</strong> <?= nl2br(e($complaint['admin_response'])) ?></p>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
<?php else: ?>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h2 class="h4 fw-bold mb-1">Customers</h2>
            <p class="small-muted mb-0">Online means the customer’s app has checked in within the last <?= CUSTOMER_ONLINE_WINDOW_SECONDS ?> seconds.</p>
        </div>
        <span class="badge rounded-pill text-bg-success">
            <span data-online-customer-count><?= (int)($dashboardCounts['online_customers'] ?? 0) ?></span> online now
        </span>
    </div>
    <p class="small-muted" id="customer-presence-refresh-status" role="status" aria-live="polite">Online status refreshes automatically.</p>
    <?php if (!$customers): ?>
        <p class="small-muted">No customer accounts have registered yet.</p>
    <?php else: ?>
        <div class="table-responsive bg-white border rounded-4 p-3">
            <table class="table align-middle mb-0">
                <thead>
                    <tr><th scope="col">Customer</th><th scope="col">Email</th><th scope="col">Phone</th><th scope="col">Complaints</th><th scope="col">Status</th><th scope="col">Last seen</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($customers as $customer): ?>
                        <?php
                        $isOnline = (bool)$customer['is_online'];
                        $lastSeen = $customer['last_seen_at'] !== null
                            ? date('M j, Y g:i A', strtotime((string)$customer['last_seen_at']))
                            : 'No online activity recorded';
                        ?>
                        <tr>
                            <td><a class="fw-bold" href="dashboard.php?view=customers&amp;customer_id=<?= (int)$customer['customer_id'] ?>"><?= e($customer['name']) ?></a></td>
                            <td><?= e($customer['email']) ?></td>
                            <td><?= e($customer['phone'] ?: 'Not provided') ?></td>
                            <td><?= (int)$customer['complaint_count'] ?></td>
                            <td><span class="badge rounded-pill <?= $isOnline ? 'text-bg-success' : 'text-bg-secondary' ?>" data-customer-presence="<?= (int)$customer['customer_id'] ?>"><?= $isOnline ? 'Online' : 'Offline' ?></span></td>
                            <td><time data-customer-last-seen="<?= (int)$customer['customer_id'] ?>"><?= e($lastSeen) ?></time></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>

<script>
(() => {
  const statusMessage = document.getElementById("customer-presence-refresh-status");
  let refreshPending = false;
  const refreshCustomerPresence = async () => {
    if (refreshPending || document.visibilityState !== "visible") return;
    refreshPending = true;
    try {
      const response = await fetch("customer_presence_api.php", {
        credentials: "same-origin",
        headers: { Accept: "application/json" },
        cache: "no-store"
      });
      const data = await response.json();
      if (!response.ok) throw new Error(data.message || "Could not refresh customer online status.");
      const customersById = new Map(data.customers.map(customer => [String(customer.customer_id), customer]));
      let onlineCount = 0;
      customersById.forEach(customer => {
        if (customer.online) onlineCount += 1;
      });
      document.querySelectorAll("[data-online-customer-count]").forEach(element => {
        element.textContent = String(onlineCount);
      });
      document.querySelector("[data-online-customer-nav]")?.setAttribute("aria-label", `Customers, ${onlineCount} online now`);
      document.querySelectorAll("[data-customer-presence]").forEach(element => {
        const customer = customersById.get(element.dataset.customerPresence);
        if (!customer) return;
        element.classList.remove("text-bg-success", "text-bg-secondary");
        element.classList.add(customer.online ? "text-bg-success" : "text-bg-secondary");
        element.textContent = customer.online ? "Online" : "Offline";
      });
      document.querySelectorAll("[data-customer-presence-label]").forEach(element => {
        const customer = customersById.get(element.dataset.customerPresenceLabel);
        if (customer) element.textContent = customer.online ? "Online now" : "Offline";
      });
      document.querySelectorAll("[data-customer-last-seen]").forEach(element => {
        const customer = customersById.get(element.dataset.customerLastSeen);
        if (customer) element.textContent = customer.last_seen_label;
      });
      if (statusMessage) statusMessage.textContent = "Online status is up to date.";
    } catch (error) {
      if (statusMessage) statusMessage.textContent = "Could not refresh online status. Reload the page to retry.";
      console.error("Customer online status refresh failed:", error);
    } finally {
      refreshPending = false;
    }
  };
  refreshCustomerPresence();
  window.setInterval(refreshCustomerPresence, 30000);
  document.addEventListener("visibilitychange", () => {
    if (document.visibilityState === "visible") refreshCustomerPresence();
  });
})();
</script>
