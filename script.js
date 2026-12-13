document.body.classList.add("is-loading");

const PREPARATION_ESTIMATE_MINUTES_MIN = 10;
const PREPARATION_ESTIMATE_MINUTES_MAX = 20;
const products = [];
let stores = [];
let cart = {};
let favorites = new Set();
try {
  const savedFavorites = JSON.parse(localStorage.getItem("eat2go-favorites") || "[]");
  if (Array.isArray(savedFavorites)) favorites = new Set(savedFavorites.map(Number).filter(Number.isInteger));
} catch {
  localStorage.removeItem("eat2go-favorites");
}
let favoriteStores = new Set();
try {
  const savedFavoriteStores = JSON.parse(localStorage.getItem("eat2go-favorite-stores") || "[]");
  if (Array.isArray(savedFavoriteStores)) favoriteStores = new Set(savedFavoriteStores.map(String));
} catch {
  localStorage.removeItem("eat2go-favorite-stores");
}
let currentCategory = "All";
let currentProductSearch = "";
let currentPage = "home";
let ordersView = "active";
let currentProduct = null;
let toastTimer;
let notificationRefreshTimer = null;
let notificationRefreshInFlight = false;
let notificationResponseVersion = 0;
let notificationInboxInitialized = false;
let latestNotificationId = 0;
let csrfToken = "";
let customer = null;
let customerPresenceTimer = null;
let customerPresenceRequestPending = false;
let cartMutationQueue = Promise.resolve();
let drawerReturnFocus = null;
let serverCartSummary = null;
let customerProfileCsrf = "";
let selectedStoreName = "";
let selectedStoreFilter = "all";
let appliedVoucherCode = "";
let currentStoreMap = null;
let activeStoreDetail = null;
let activeReviewStore = null;
let activeReviewRating = 0;
let currentTrackingOrderId = null;
let trackingRefreshTimer = null;
let trackingRequestVersion = 0;
let customerPinSharePendingOrder = null;

let displaySettings = { theme: "light", reducedMotion: false, compactMenu: false };
try {
  const savedSettings = JSON.parse(localStorage.getItem("eat2go-settings") || "{}");
  displaySettings = {
    theme: savedSettings.theme === "dark" ? "dark" : "light",
    reducedMotion: savedSettings.reducedMotion === true,
    compactMenu: savedSettings.compactMenu === true
  };
} catch {
  localStorage.removeItem("eat2go-settings");
}
if (displaySettings.theme === "dark") document.body.classList.add("eat2go-dark-mode");
if (displaySettings.reducedMotion) document.body.classList.add("eat2go-reduced-motion");
if (displaySettings.compactMenu) document.body.classList.add("eat2go-compact-menu");

const categoryEmojis = {
  "Milk Tea": "🧋", Pizza: "🍕", Shawarma: "🌯", Fries: "🍟",
  Burgers: "🍔", "Rice Meals": "🍛", Desserts: "🍰", Beverages: "🥤",
  Meals: "🍛", Pasta: "🍝", Drinks: "🥤", Snacks: "🍟"
};
const homeCategories = ["Milk Tea", "Pizza", "Shawarma", "Fries", "Burgers", "Rice Meals", "Desserts", "Beverages"];
const categoryPhotos = {
  Meals: "https://images.unsplash.com/photo-1512621776951-a57141f2eefd?auto=format&fit=crop&w=900&q=85",
  Burgers: "https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=900&q=85",
  Pizza: "https://images.unsplash.com/photo-1513104890138-7c749659a591?auto=format&fit=crop&w=900&q=85",
  "Rice Meals": "https://images.unsplash.com/photo-1512621776951-a57141f2eefd?auto=format&fit=crop&w=900&q=85",
  Pasta: "https://images.unsplash.com/photo-1473093295043-cdd812d0e601?auto=format&fit=crop&w=900&q=85",
  Beverages: "https://images.unsplash.com/photo-1511920170033-f8396924c348?auto=format&fit=crop&w=900&q=85",
  Drinks: "https://images.unsplash.com/photo-1511920170033-f8396924c348?auto=format&fit=crop&w=900&q=85",
  Desserts: "https://images.unsplash.com/photo-1578985545062-69928b1d9587?auto=format&fit=crop&w=900&q=85",
  Snacks: "https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=900&q=85"
};
const peso = value => "₱" + Number(value).toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const deliveryFeeCents = 3500;
const freeDeliveryThresholdCents = 49900;
const checkoutVoucherCode = "CALYXX10";
const getProduct = id => products.find(product => product.id === Number(id));
const cartCount = () => Object.values(cart).reduce((sum, item) => sum + item.quantity, 0);
const moneyCents = amount => {
  const [whole, fraction = ""] = String(amount ?? "0").split(".");
  return (Number(whole) || 0) * 100 + Number(fraction.padEnd(2, "0").slice(0, 2));
};
const subtotalCents = () => Object.values(cart).reduce((sum, item) => sum + moneyCents(item.price) * item.quantity, 0);
const cartStoreGroups = () => {
  const groups = new Map();
  Object.values(cart).forEach(item => {
    const restaurantId = Number(item.restaurantId);
    if (!Number.isInteger(restaurantId) || restaurantId < 1) return;
    if (!groups.has(restaurantId)) {
      groups.set(restaurantId, {
        restaurantId,
        restaurant: item.restaurant,
        itemCount: 0,
        productCount: 0,
        subtotalCents: 0
      });
    }
    const group = groups.get(restaurantId);
    group.itemCount += item.quantity;
    group.productCount += 1;
    group.subtotalCents += moneyCents(item.price) * item.quantity;
  });
  return [...groups.values()];
};
const cartSummary = fulfillment => {
  const quantity = cartCount();
  const subtotal = subtotalCents();
  const stores = cartStoreGroups().map(store => ({
    ...store,
    deliveryFeeCents: fulfillment !== "Pickup" && store.subtotalCents < freeDeliveryThresholdCents ? deliveryFeeCents : 0
  }));
  const delivery = stores.reduce((sum, store) => sum + store.deliveryFeeCents, 0);
  const discount = appliedVoucherCode === checkoutVoucherCode ? Math.round(subtotal * 0.10) : 0;
  return {
    item_count: quantity,
    product_count: Object.keys(cart).length,
    store_count: stores.length,
    stores,
    subtotal_cents: subtotal,
    delivery_fee_cents: delivery,
    service_fee_cents: 0,
    discount_cents: discount,
    total_cents: Math.max(0, subtotal + delivery - discount)
  };
};
const centsToPeso = cents => peso(Number(cents || 0) / 100);
const itemAvailable = item => item.available !== false && item.status !== "Unavailable"
  && (item.stockQuantity === null || item.stockQuantity === undefined || item.stockQuantity > 0);
const cartItemAvailable = item => itemAvailable(item)
  && (item.stockQuantity === null || item.quantity <= item.stockQuantity);
const cartStoreIds = () => new Set(Object.values(cart)
  .map(item => Number(item.restaurantId))
  .filter(id => Number.isInteger(id) && id > 0));
const cartStoreName = () => {
  const stores = cartStoreGroups();
  return stores.length === 1 ? stores[0].restaurant : stores.length > 1 ? `${stores.length} stores` : "";
};
const cartCheckoutWarning = () => {
  const entries = Object.values(cart);
  if (cartStoreIds().size === 0
    || entries.some(item => !Number.isInteger(Number(item.restaurantId)) || Number(item.restaurantId) < 1)) {
    return "We could not confirm the store for every item. Refresh the menu before placing your order.";
  }
  return "Review unavailable or out-of-stock items before placing your order.";
};
const cartCanCheckout = () => Object.values(cart).length > 0
  && cartStoreIds().size > 0
  && Object.values(cart).every(item => Number.isInteger(Number(item.restaurantId)) && Number(item.restaurantId) > 0)
  && Object.values(cart).every(cartItemAvailable);
const escapeHtml = value => String(value ?? "").replace(/[&<>"']/g, character => ({
  "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
})[character]);
const imageFor = product => product.image || categoryPhotos[product.category] || categoryPhotos.Meals;
const storePhotos = [
  "https://images.unsplash.com/photo-1555396273-367ea4eb4db5?auto=format&fit=crop&w=1000&q=85",
  "https://images.unsplash.com/photo-1559339352-11d035aa65de?auto=format&fit=crop&w=1000&q=85",
  "https://images.unsplash.com/photo-1517248135467-4c7edcad34c4?auto=format&fit=crop&w=1000&q=85"
];

function notify(message) {
  const element = document.getElementById("toast");
  if (!element) return;
  element.textContent = message;
  element.classList.add("show");
  window.clearTimeout(toastTimer);
  toastTimer = window.setTimeout(() => element.classList.remove("show"), 3200);
}

function setNotificationPanelOpen(open, restoreFocus = false) {
  const button = document.getElementById("notification-button");
  const panel = document.getElementById("notification-panel");
  if (!button || !panel) return;
  panel.hidden = !open;
  button.setAttribute("aria-expanded", String(open));
  if (!open && restoreFocus) button.focus();
}

function formatNotificationTime(value) {
  const date = new Date(String(value || "").replace(" ", "T"));
  if (Number.isNaN(date.getTime())) return "";
  return date.toLocaleString("en-PH", {
    month: "short",
    day: "numeric",
    hour: "numeric",
    minute: "2-digit"
  });
}

function renderNotifications(data) {
  const notifications = Array.isArray(data.notifications) ? data.notifications : [];
  const unreadCount = Math.max(0, Number(data.unread_count) || 0);
  const badge = document.getElementById("notification-badge");
  const button = document.getElementById("notification-button");
  const status = document.getElementById("notification-status");
  const items = document.getElementById("notification-items");
  const clearAllButton = document.getElementById("notification-clear-all");
  const markReadButton = document.getElementById("notification-mark-read");
  if (badge) {
    badge.textContent = unreadCount > 99 ? "99+" : String(unreadCount);
    badge.hidden = unreadCount === 0;
  }
  if (button) {
    button.setAttribute("aria-label", unreadCount
      ? `Notifications, ${unreadCount} unread`
      : "Notifications, all caught up");
  }
  if (status) status.textContent = unreadCount
    ? `${unreadCount} unread ${unreadCount === 1 ? "update" : "updates"}`
    : "You're all caught up";
  if (clearAllButton) clearAllButton.hidden = notifications.length === 0;
  if (markReadButton) markReadButton.hidden = unreadCount === 0;
  if (!items) return;
  items.innerHTML = notifications.length
    ? notifications.map(notification => {
      const isWelcome = notification.notification_type === "welcome";
      const presentation = {
        welcome: { icon: "🍊", label: "Welcome message" },
        order_preparing: { icon: "🍳", label: "Preparing" },
        order_ready: { icon: "✅", label: "Ready" },
        order_on_the_way: { icon: "🛵", label: "On the way" },
        order_delivered: { icon: "🎉", label: "Delivered" },
        order_picked_up: { icon: "🛍️", label: "Picked up" }
      }[notification.notification_type] || { icon: "📦", label: "Order update" };
      const isUnread = !notification.read_at;
      const id = Number(notification.notification_id);
      const date = formatNotificationTime(notification.created_at);
      const action = isWelcome
        ? `<button type="button" class="notification-action" data-notification-menu="${id}">Browse food <span aria-hidden="true">→</span></button>`
        : `<button type="button" class="notification-action" data-notification-order="${id}">View orders <span aria-hidden="true">→</span></button>`;
      return `<article class="notification-item${isUnread ? " is-unread" : ""}">
        <span class="notification-icon" aria-hidden="true">${presentation.icon}</span>
        <div class="notification-copy">
          <div class="notification-item-heading"><strong>${escapeHtml(notification.title)}</strong><span>${presentation.label}</span></div>
          <p>${escapeHtml(notification.message)}</p>
          ${date ? `<time class="notification-time" datetime="${escapeHtml(notification.created_at)}">${escapeHtml(date)}</time>` : ""}
          ${action}
        </div>
      </article>`;
    }).join("")
    : `<p class="notification-empty-state">No notifications yet. Order updates will appear here.</p>`;
}

async function refreshNotifications(showError = false) {
  if (!customer || notificationRefreshInFlight || document.visibilityState === "hidden") return;
  notificationRefreshInFlight = true;
  const requestVersion = notificationResponseVersion;
  try {
    const data = await requestJson("store_api.php?action=notifications");
    if (!Array.isArray(data.notifications) || !Number.isInteger(Number(data.unread_count))) {
      throw new Error("The server returned incomplete notification data.");
    }
    if (requestVersion === notificationResponseVersion) {
      const notifications = data.notifications;
      const newestId = notifications.reduce(
        (latest, notification) => Math.max(latest, Number(notification.notification_id) || 0),
        latestNotificationId
      );
      if (notificationInboxInitialized && newestId > latestNotificationId) {
        const newOrderNotifications = notifications
          .filter(notification => Number(notification.notification_id) > latestNotificationId
            && notification.notification_type !== "welcome")
          .sort((left, right) => Number(left.notification_id) - Number(right.notification_id));
        if (newOrderNotifications.length === 1) {
          notify(newOrderNotifications[0].message);
        } else if (newOrderNotifications.length > 1) {
          notify(`${newOrderNotifications.length} new order updates. Open Notifications to view them.`);
        }
      }
      latestNotificationId = newestId;
      notificationInboxInitialized = true;
      renderNotifications(data);
    }
  } catch (error) {
    if (showError) notify(`Could not load notifications: ${error.message}`);
    else console.error("Could not refresh customer notifications.", error);
  } finally {
    notificationRefreshInFlight = false;
  }
}

async function markNotificationsRead(notificationId = null) {
  const payload = { action: "mark_notifications_read" };
  if (Number.isInteger(notificationId) && notificationId > 0) {
    payload.notification_id = notificationId;
  }
  const data = await apiPost(payload);
  notificationResponseVersion += 1;
  renderNotifications(data);
}

async function clearAllNotifications() {
  if (!window.confirm("Clear all notifications from your inbox?")) return;
  const data = await apiPost({ action: "clear_all_notifications" });
  notificationResponseVersion += 1;
  latestNotificationId = 0;
  renderNotifications(data);
}

async function requestJson(url, options = {}) {
  let response;
  try {
    response = await fetch(url, { credentials: "same-origin", ...options });
  } catch {
    throw new Error("Could not reach the EAT2Go server. Check that Apache and MySQL are running.");
  }
  let data;
  try {
    data = await response.json();
  } catch {
    throw new Error("The server returned an invalid response. Please refresh and try again.");
  }
  if (!response.ok) {
    const error = new Error(data.message || "The request could not be completed.");
    error.status = response.status;
    error.loginUrl = data.login_url || "";
    throw error;
  }
  if (data.csrf_token) csrfToken = data.csrf_token;
  return data;
}

function apiPost(payload) {
  return requestJson("store_api.php", {
    method: "POST",
    headers: { "Content-Type": "application/json", "Accept": "application/json" },
    body: JSON.stringify({ ...payload, csrf_token: csrfToken })
  });
}

function setPage(page) {
  closeCartDrawer();
  if (page !== "tracking") {
    stopOrderTrackingRefresh();
    window.destroyCustomerDeliveryMap?.();
  }
  currentPage = page;
  const mainArea = document.querySelector(".main-area");
  mainArea?.classList.toggle("search-page-active", ["home", "menu", "stores"].includes(page));
  mainArea?.classList.toggle("cart-page-active", page === "cart");
  mainArea?.classList.toggle("orders-page-active", page === "orders");
  mainArea?.classList.toggle("tracking-page-active", page === "tracking");
  const activeNavPage = page === "settings" ? "profile" : page === "store-detail" ? "stores" : page;
  document.querySelectorAll(".page").forEach(element => element.classList.toggle("active", element.id === `page-${page}`));
  document.querySelectorAll("[data-page]").forEach(element => {
    const active = element.dataset.page === activeNavPage
      && (element.classList.contains("nav-item") || Boolean(element.closest(".mobile-nav")));
    element.classList.toggle("active", active);
  });
  document.querySelector(".sidebar")?.classList.remove("open");
  if (page === "cart") renderCart();
  if (page === "checkout") loadCheckout();
  if (page === "orders") renderOrders();
  if (page === "favorites") renderFavorites();
  if (page === "stores") renderStores();
  if (page === "profile") loadCustomerInfo();
  if (page === "settings") syncSettingsControls();
  updateCartCount();
}

function syncSettingsControls() {
  const theme = document.getElementById("setting-theme");
  const reducedMotion = document.getElementById("setting-reduced-motion");
  const compactMenu = document.getElementById("setting-compact-menu");
  if (theme) theme.value = displaySettings.theme;
  if (reducedMotion) reducedMotion.checked = displaySettings.reducedMotion;
  if (compactMenu) compactMenu.checked = displaySettings.compactMenu;
}

function syncThemeToggle() {
  const toggle = document.getElementById("theme-toggle");
  if (!toggle) return;
  const darkMode = displaySettings.theme === "dark";
  const label = darkMode ? "Switch to light mode" : "Switch to dark mode";
  toggle.setAttribute("aria-label", label);
  toggle.setAttribute("title", label);
  toggle.setAttribute("aria-pressed", String(darkMode));
}

function saveDisplaySettings() {
  displaySettings = {
    theme: document.getElementById("setting-theme").value === "dark" ? "dark" : "light",
    reducedMotion: document.getElementById("setting-reduced-motion").checked,
    compactMenu: document.getElementById("setting-compact-menu").checked
  };
  document.body.classList.toggle("eat2go-dark-mode", displaySettings.theme === "dark");
  syncThemeToggle();
  document.body.classList.toggle("eat2go-reduced-motion", displaySettings.reducedMotion);
  document.body.classList.toggle("eat2go-compact-menu", displaySettings.compactMenu);
  localStorage.setItem("eat2go-settings", JSON.stringify(displaySettings));
  const message = document.getElementById("settings-saved");
  if (message) message.textContent = `Settings saved on this device. ${displaySettings.theme === "dark" ? "Dark" : "Light"} mode is active.`;
}

function productCard(product) {
  const id = Number(product.id);
  const name = escapeHtml(product.name);
  const category = escapeHtml(product.category);
  const description = escapeHtml(product.description);
  const image = escapeHtml(imageFor(product));
  const isFavorite = favorites.has(id);
  const item = cart[id];
  const available = itemAvailable(product);
  const stock = product.stockQuantity;
  const quantityControl = available
    ? (item
        ? `<div class="quantity product-quantity" aria-label="${name} quantity">
            <button type="button" data-cart-change="${id}" data-change="-1" aria-label="Decrease ${name} quantity">−</button>
            <strong aria-live="polite">${item.quantity}</strong>
            <button type="button" data-cart-change="${id}" data-change="1" aria-label="Increase ${name} quantity" ${stock !== null && stock !== undefined && item.quantity >= stock ? "disabled" : ""}>+</button>
          </div>`
        : `<button type="button" class="add-button" data-add="${id}" aria-label="Add ${name} to cart"><span aria-hidden="true">+</span><span class="add-label">Add</span></button>`
      )
    : `<button type="button" class="add-button unavailable-btn" disabled aria-disabled="true"><span class="add-label">Sold Out</span></button>`;
  return `<article class="product-card product-row" data-product="${id}">
    <div class="food-art ${escapeHtml(product.tone)}" data-detail="${id}" style="cursor:pointer">
      <img class="food-photo" src="${image}" alt="${name}" loading="lazy" onerror="this.hidden=true;this.nextElementSibling.hidden=false">
      <span class="food-emoji" aria-hidden="true" hidden>${escapeHtml(categoryEmojis[product.category] || "🍽️")}</span>
      <span class="availability ${available ? "" : "unavailable"}">${available ? (stock === null || stock === undefined ? "Available" : `${stock} left`) : "Sold out"}</span>
      <button type="button" class="heart ${isFavorite ? "saved" : ""}" data-favorite="${id}" aria-label="${isFavorite ? "Remove" : "Add"} ${name} ${isFavorite ? "from" : "to"} favorites">${isFavorite ? "♥" : "♡"}</button>
    </div>
    <div class="product-info">
      <div class="product-meta"><span>${category}</span></div>
      <h3><button type="button" class="product-title" data-detail="${id}">${name}</button></h3>
      <p class="product-shop-subtitle mb-1 mt-1"><button type="button" class="border-0 bg-transparent p-0 fw-bold product-shop-link text-start" data-open-store-detail="${escapeHtml(product.restaurant || "EAT2Go Kitchen")}">🏪 ${escapeHtml(product.restaurant || "EAT2Go Kitchen")} ›</button></p>
      <p>${description || "Freshly prepared and ready to enjoy."}</p>
    </div>
    <div class="product-row-actions">
      <span class="price">${peso(product.price)}</span>
      ${quantityControl}
    </div>
  </article>`;
}

function renderCategories() {
  const markup = homeCategories.map(category => {
    const selected = category === currentCategory;
    return `<button type="button" class="category-card ${selected ? "selected" : ""}" data-category="${escapeHtml(category)}" aria-pressed="${selected}">
      <span class="category-visual" aria-hidden="true">${categoryEmojis[category] || "🍽️"}</span><strong>${escapeHtml(category)}</strong>
    </button>`;
  }).join("");
  document.getElementById("category-grid").innerHTML = markup;
  const menuCategories = [...new Set(products.map(product => product.category))].sort();
  const menuFilterCategories = [...new Set([...menuCategories, ...homeCategories])];
  const buttons = [["All", "All products"], ...menuFilterCategories.map(category => [category, category])];
  document.getElementById("menu-filters").innerHTML = buttons.map(([category, label]) => {
    const selected = category === currentCategory;
    return `<button type="button" class="filter-chip ${selected ? "active" : ""}" data-category="${escapeHtml(category)}" aria-pressed="${selected}">${escapeHtml(label)}</button>`;
  }).join("");
}

function productMatchesCategory(product, category) {
  if (category === "All") return true;
  const name = product.name.toLowerCase();
  const productCategory = product.category.toLowerCase();
  const contains = value => name.includes(value) || productCategory.includes(value);
  if (category === "Milk Tea") return contains("milk tea") || contains("tea");
  if (category === "Beverages") return productCategory === "drinks" || productCategory === "beverages" || contains("drink");
  if (category === "Pizza") return contains("pizza");
  if (category === "Shawarma") return contains("shawarma");
  if (category === "Fries") return contains("fries");
  if (category === "Burgers") return contains("burger");
  if (category === "Rice Meals") return contains("rice");
  if (category === "Desserts") return contains("dessert") || contains("cake") || contains("ice cream");
  return product.category === category;
}

function renderProducts(target, category = "All", search = "") {
  const host = document.getElementById(target);
  if (!host) return;
  const query = search.trim().toLowerCase();
  const filtered = products.filter(product =>
    productMatchesCategory(product, category)
    && (target !== "menu-products" || !selectedStoreName || product.restaurant === selectedStoreName)
    && `${product.name} ${product.category} ${product.description} ${product.restaurant}`.toLowerCase().includes(query)
  );
  const sort = document.getElementById("product-sort")?.value;
  if (target === "menu-products" && sort === "price-asc") filtered.sort((a, b) => a.price - b.price);
  if (target === "menu-products" && sort === "price-desc") filtered.sort((a, b) => b.price - a.price);
  const resultCount = document.getElementById("catalog-result-count");
  if (target === "menu-products" && resultCount) resultCount.textContent = `${filtered.length} ${filtered.length === 1 ? "item" : "items"}${selectedStoreName ? ` from ${selectedStoreName}` : ""}`;
  if (target === "menu-products") {
    const storeNotice = document.getElementById("store-filter-notice");
    const storeName = document.getElementById("selected-store-name");
    if (storeNotice) storeNotice.hidden = !selectedStoreName;
    if (storeName) storeName.textContent = selectedStoreName;
  }
  host.innerHTML = filtered.length
    ? filtered.map(productCard).join("")
    : `<div class="empty-state"><span aria-hidden="true">🔎</span><h2>No food found</h2><p>Try another search or category.</p></div>`;
}

function renderAll() {
  renderCategories();
  renderProducts("home-products", currentCategory, currentProductSearch);
  renderProducts("menu-products", currentCategory, currentProductSearch);
  renderStores();
  updateCartCount();
}

function storeCard(store, index) {
  const name = escapeHtml(store.restaurant_name);
  const address = escapeHtml(store.address || "Address not provided");
  const storeDescription = String(store.description || "");
  const description = escapeHtml(/sample restaurant|local development/i.test(storeDescription)
    ? "Browse fresh favorites from this local kitchen."
    : storeDescription || "Browse fresh favorites from this local kitchen.");
  const coverImage = escapeHtml(store.cover_image || storePhotos[index % storePhotos.length]);
  const logo = escapeHtml(store.logo || store.cover_image || storePhotos[index % storePhotos.length]);
  const isOpen = store.status === "Open";
  const count = Number(store.available_products) || 0;
  const canView = isOpen && count > 0;
  const reviewCount = Number(store.review_count) || 0;
  const ratingLabel = reviewCount
    ? `★ ${Number(store.average_rating).toFixed(1)} (${reviewCount})`
    : "Not yet rated";
  return `<article class="store-card">
    <div class="store-cover"><img class="store-cover-image" src="${coverImage}" alt="" loading="lazy"><img class="store-card-logo" src="${logo}" alt="${name} logo" loading="lazy"><span class="store-status ${isOpen ? "is-open" : "is-closed"}">${isOpen ? "Open now" : "Closed"}</span></div>
    <div class="store-card-content"><p class="store-kicker">LOCAL KITCHEN</p><h3>${name}</h3><p class="store-description">${description}</p>
      <div class="store-meta"><span>${count} ${count === 1 ? "menu item" : "menu items"}</span><span>${address}</span><span class="store-rating">${ratingLabel}</span></div>
      <button type="button" class="store-view-button" data-open-store-detail="${name}" ${canView ? "" : "disabled"}>${!isOpen ? "Currently closed" : count ? "Display Menu & Details" : "Menu coming soon"} ${canView ? '<span aria-hidden="true">→</span>' : ""}</button>
    </div>
  </article>`;
}

function renderStores() {
  const query = currentProductSearch.trim().toLowerCase();
  const filtered = stores.filter(store =>
    (selectedStoreFilter !== "open" || store.status === "Open")
    && `${store.restaurant_name || ""} ${store.address || ""} ${store.description || ""}`.toLowerCase().includes(query)
  );
  const markup = filtered.length
    ? filtered.map(storeCard).join("")
    : query
      ? `<div class="empty-state"><span aria-hidden="true">🔎</span><h2>No stores found</h2><p>Try another store name or location.</p></div>`
      : `<div class="empty-state"><span aria-hidden="true">⌂</span><h2>No stores available</h2><p>Please check back later.</p></div>`;
  const home = document.getElementById("home-stores");
  const list = document.getElementById("store-list");
  const openStores = stores.filter(store => store.status === "Open");
  const popularStores = [...(openStores.length ? openStores : stores)].sort((a, b) => {
    const orderDifference = Number(b.completed_orders_30d) - Number(a.completed_orders_30d);
    if (orderDifference) return orderDifference;
    const productDifference = Number(b.available_products) - Number(a.available_products);
    return productDifference || a.restaurant_name.localeCompare(b.restaurant_name);
  });
  if (home) home.innerHTML = popularStores.length ? popularStores.slice(0, 3).map(storeCard).join("") : markup;
  if (list) list.innerHTML = markup;
}

function openStoreDetail(storeName) {
  const store = stores.find(s => s.restaurant_name === storeName) || {
    restaurant_id: 0,
    restaurant_name: storeName,
    address: "",
    description: "",
    logo: "",
    cover_image: "",
    status: "Open",
    contact_number: ""
  };

  activeStoreDetail = store;
  setPage("store-detail");
  const headerHost = document.getElementById("store-detail-header");
  const reviewCount = Number(store.review_count) || 0;
  const averageRating = reviewCount ? Number(store.average_rating).toFixed(1) : "Not yet rated";
  const ratingSummary = reviewCount
    ? `★ ${averageRating} · ${reviewCount} ${reviewCount === 1 ? "review" : "reviews"}`
    : "No customer reviews yet";
  const storeIsOpen = store.status === "Open";

  headerHost.innerHTML = `
    <div class="figma-store-cover">
      <img src="${escapeHtml(store.cover_image || storePhotos[0])}" alt="${escapeHtml(store.restaurant_name)} store picture">
      <div class="figma-store-topbar">
        <button type="button" class="figma-fav-btn ${favoriteStores.has(store.restaurant_name) ? "saved" : ""}" data-favorite-store="${escapeHtml(store.restaurant_name)}" aria-label="${favoriteStores.has(store.restaurant_name) ? "Remove" : "Add"} ${escapeHtml(store.restaurant_name)} ${favoriteStores.has(store.restaurant_name) ? "from" : "to"} favorites">${favoriteStores.has(store.restaurant_name) ? "♥" : "♡"}</button>
      </div>
    </div>
    <div class="figma-store-profile">
      <img class="figma-store-avatar" src="${escapeHtml(store.logo || store.cover_image || storePhotos[0])}" alt="${escapeHtml(store.restaurant_name)} logo">
      <div class="figma-store-meta">
        <h2>${escapeHtml(store.restaurant_name)}</h2>
        <span class="figma-store-tag">Restaurant</span>
        <p class="figma-store-address">${store.address ? `📍 ${escapeHtml(store.address)} · ` : ""}<span class="store-rating-summary" id="store-rating-summary">${ratingSummary}</span></p>
      </div>
      <span class="figma-store-status ${storeIsOpen ? "is-open" : "is-closed"}">${storeIsOpen ? "Open" : "Closed"}</span>
    </div>
    <div class="figma-store-tabs" role="tablist" aria-label="Store details">
      <button type="button" class="figma-tab active" role="tab" id="store-menu-tab" aria-selected="true" aria-controls="store-detail-menu-panel" data-store-tab="menu">Menu</button>
      <button type="button" class="figma-tab" role="tab" id="store-about-tab" aria-selected="false" aria-controls="store-detail-about-panel" data-store-tab="about">About</button>
      <button type="button" class="figma-tab" role="tab" id="store-reviews-tab" aria-selected="false" aria-controls="store-detail-reviews-panel" data-store-tab="reviews">Reviews</button>
    </div>
    <div class="filter-row mb-3" role="group" aria-label="Filter store menu">
      <button type="button" class="filter-chip active" data-store-menu-filter="best-seller" aria-pressed="true">Best Seller</button>
      <button type="button" class="filter-chip" data-store-menu-filter="Meals" aria-pressed="false">Rice Meals</button>
      <button type="button" class="filter-chip" data-store-menu-filter="Snacks" aria-pressed="false">Snacks</button>
      <button type="button" class="filter-chip" data-store-menu-filter="Drinks" aria-pressed="false">Drinks</button>
    </div>
  `;

  setStoreMenuFilter("best-seller");
  renderStoreAbout(store);
  document.getElementById("store-detail-reviews-panel").innerHTML =
    `<p class="store-review-loading" role="status">Select Reviews to load customer ratings.</p>`;
  showStoreDetailTab("menu");

  setTimeout(async () => {
    const mapHost = document.getElementById("store-map-container");
    if (!mapHost) return;
    if (currentStoreMap) { currentStoreMap.remove(); currentStoreMap = null; }
    if (typeof L !== "undefined") {
      if (!window.Eat2GoLiangaArea) {
        mapHost.setAttribute("aria-label", "Lianga boundary validation is unavailable.");
        return;
      }
      let boundary;
      try {
        boundary = await window.Eat2GoLiangaArea.ready;
      } catch (error) {
        mapHost.setAttribute("aria-label", "Lianga municipal boundary could not load.");
        return;
      }
      if (!mapHost.isConnected || activeStoreDetail !== store) return;
      currentStoreMap = L.map(mapHost, { scrollWheelZoom: false, maxBoundsViscosity: 1 });
      const boundaryLayer = L.geoJSON(boundary.feature, {
        interactive: false,
        style: { color: "#e68119", weight: 2, opacity: 0.9, fillOpacity: 0.02 }
      }).addTo(currentStoreMap);
      const liangaBounds = boundaryLayer.getBounds();
      currentStoreMap.setMaxBounds(liangaBounds.pad(0.03));
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '© OpenStreetMap'
      }).addTo(currentStoreMap);
      const latitude = Number(store.restaurant_latitude);
      const longitude = Number(store.restaurant_longitude);
      const hasCoordinates = store.restaurant_latitude !== null && store.restaurant_latitude !== ""
        && store.restaurant_longitude !== null && store.restaurant_longitude !== ""
        && Number.isFinite(latitude) && Number.isFinite(longitude);
      const hasPin = hasCoordinates && await window.Eat2GoLiangaArea.containsPoint(latitude, longitude);
      if (hasPin) {
        currentStoreMap.setView([latitude, longitude], 16);
        L.marker([latitude, longitude]).addTo(currentStoreMap)
          .bindPopup(`<b>${escapeHtml(store.restaurant_name)}</b><br>${escapeHtml(store.address || "Lianga, Surigao del Sur")}`)
          .openPopup();
        mapHost.setAttribute("aria-label", `${store.restaurant_name} store pin in Lianga, Surigao del Sur.`);
      } else {
        currentStoreMap.fitBounds(liangaBounds, { padding: [12, 12], maxZoom: 12, animate: false });
        mapHost.setAttribute("aria-label", hasCoordinates
          ? "Lianga, Surigao del Sur municipal boundary. The saved store pin is outside Lianga and is hidden."
          : "Lianga, Surigao del Sur municipal boundary. Exact store GPS pin has not been saved.");
      }
    }
  }, 200);
}

function setStoreMenuFilter(filter) {
  const buttons = [...document.querySelectorAll("#store-detail-header [data-store-menu-filter]")];
  const selectedButton = buttons.find(button => button.dataset.storeMenuFilter === filter);
  if (!selectedButton) return;

  buttons.forEach(button => {
    const selected = button === selectedButton;
    button.classList.toggle("active", selected);
    button.setAttribute("aria-pressed", String(selected));
  });

  const storeProducts = products.filter(product => product.restaurant === activeStoreDetail?.restaurant_name);
  let visibleProducts = storeProducts;
  if (filter === "best-seller") {
    visibleProducts = [...storeProducts].sort((a, b) =>
      Number(b.quantitySold || 0) - Number(a.quantitySold || 0) || a.name.localeCompare(b.name)
    );
  } else {
    const category = filter.toLowerCase();
    visibleProducts = storeProducts.filter(product => {
      const productCategory = String(product.category || "").toLowerCase();
      return filter === "Meals"
        ? productCategory === "meals" || productCategory === "rice meals"
        : productCategory === category;
    });
  }

  const menuHost = document.getElementById("store-menu-products");
  if (!menuHost) return;
  const filterLabel = selectedButton.textContent.trim();
  menuHost.innerHTML = visibleProducts.length
    ? visibleProducts.map(productCard).join("")
    : `<div class="empty-state"><h2>No ${escapeHtml(filterLabel)} items available</h2><p>Try another menu filter.</p></div>`;
}

function renderStoreAbout(store) {
  const host = document.getElementById("store-detail-about-panel");
  if (!host) return;
  const rawDescription = String(store.description || "").trim();
  const description = /sample restaurant|local development/i.test(rawDescription) ? "" : rawDescription;
  const address = String(store.address || "").trim();
  const contact = String(store.contact_number || "").trim();
  const status = store.status === "Open" ? "Open" : store.status === "Closed" ? "Closed" : "Status unavailable";
  host.innerHTML = `
    <div class="store-about-heading">
      <p class="eyebrow">ABOUT THIS STORE</p>
      <h2>${escapeHtml(store.restaurant_name)}</h2>
      <p>${description ? escapeHtml(description) : "This store hasn't added an about description yet."}</p>
    </div>
    <div class="store-about-facts">
      <article class="store-about-fact"><span aria-hidden="true">⌖</span><div><h3>Address</h3><p>${address ? escapeHtml(address) : "Not provided by this store."}</p></div></article>
      <article class="store-about-fact"><span aria-hidden="true">☎</span><div><h3>Contact</h3><p>${contact ? escapeHtml(contact) : "Not provided by this store."}</p></div></article>
      <article class="store-about-fact"><span aria-hidden="true">●</span><div><h3>Store status</h3><p>${status}</p></div></article>
      <article class="store-about-fact"><span aria-hidden="true">◷</span><div><h3>Operating hours</h3><p>Not listed by this store.</p></div></article>
    </div>`;
}

function showStoreDetailTab(tabName) {
  const panels = {
    menu: document.getElementById("store-detail-menu-panel"),
    about: document.getElementById("store-detail-about-panel"),
    reviews: document.getElementById("store-detail-reviews-panel")
  };
  if (!panels[tabName]) return;
  document.querySelectorAll(".figma-tab[data-store-tab]").forEach(tab => {
    const active = tab.dataset.storeTab === tabName;
    tab.classList.toggle("active", active);
    tab.setAttribute("aria-selected", String(active));
    tab.tabIndex = active ? 0 : -1;
  });
  Object.entries(panels).forEach(([name, panel]) => {
    if (panel) panel.hidden = name !== tabName;
  });
  if (tabName === "reviews" && activeStoreDetail) {
    loadStoreReviews(activeStoreDetail).catch(error => notify(error.message || "Could not load customer reviews."));
  }
  if (tabName === "menu" && currentStoreMap) {
    window.setTimeout(() => currentStoreMap?.invalidateSize(), 0);
  }
}

async function loadStoreReviews(store) {
  const host = document.getElementById("store-detail-reviews-panel");
  if (!host) return;
  host.innerHTML = `<p class="store-review-loading" role="status">Loading customer reviews…</p>`;
  try {
    if (!Number(store.restaurant_id)) throw new Error("Reviews are unavailable for this store.");
    const data = await requestJson(`store_api.php?action=reviews&restaurant_id=${encodeURIComponent(store.restaurant_id)}`);
    store.average_rating = data.average_rating;
    store.review_count = data.review_count;
    const summary = document.getElementById("store-rating-summary");
    if (summary && activeStoreDetail?.restaurant_id === store.restaurant_id) {
      summary.textContent = data.review_count
        ? `★ ${Number(data.average_rating).toFixed(1)} · ${data.review_count} ${Number(data.review_count) === 1 ? "review" : "reviews"}`
        : "No customer reviews yet";
    }
    if (activeStoreDetail?.restaurant_id === store.restaurant_id && currentPage === "store-detail") {
      renderStoreReviews(store, data, host);
    }
    return data;
  } catch (error) {
    if (activeStoreDetail?.restaurant_id === store.restaurant_id && currentPage === "store-detail") {
      host.innerHTML = `<div class="store-review-error" role="alert"><p>${escapeHtml(error.message || "Could not load reviews.")}</p><button type="button" class="store-review-button" data-review-refresh>Try again</button></div>`;
    }
    throw error;
  }
}

function renderStoreReviews(store, data, host) {
  const reviewCount = Number(data.review_count) || 0;
  const canReview = data.can_review === true;
  const reviewAction = customer
    ? canReview
      ? `<button type="button" class="store-review-button" data-rate-store-id="${Number(store.restaurant_id)}">${data.my_review ? "Update your review" : "Write a review"}</button>`
      : `<p class="store-review-eligibility">You can review this store after an order is marked Delivered or Picked Up.</p>`
    : `<p class="store-review-eligibility"><a href="login.php?role=Customer">Sign in as a customer</a> to review this store after a completed order.</p>`;
  const reviewsMarkup = data.reviews.length
    ? data.reviews.map(review => {
      const rating = Math.max(1, Math.min(5, Number(review.rating) || 0));
      const comment = String(review.review_text || "").trim();
      const date = formatOrderTimestamp(review.created_at);
      return `<article class="store-review-card">
        <div class="store-review-card-top"><div><h3>${escapeHtml(review.reviewer_name || "Customer")}</h3><time datetime="${escapeHtml(review.created_at || "")}">${escapeHtml(date)}</time></div><span class="store-review-stars" aria-label="${rating} out of 5 stars">${"★".repeat(rating)}${"☆".repeat(5 - rating)}</span></div>
        <span class="store-review-verified">Verified completed order</span>
        <p>${comment ? escapeHtml(comment) : "This customer left a rating without a written comment."}</p>
      </article>`;
    }).join("")
    : `<div class="store-review-empty"><span aria-hidden="true">★</span><h3>No reviews yet</h3><p>Be the first customer to share an honest rating after a completed order.</p></div>`;
  host.innerHTML = `
    <div class="store-review-overview">
      <div><p class="eyebrow">CUSTOMER FEEDBACK</p><h2>Reviews for ${escapeHtml(store.restaurant_name)}</h2><p>${reviewCount ? "Ratings from customers with a completed order at this store." : "No customer ratings have been submitted yet."}</p></div>
      <div class="store-review-score"><strong>${reviewCount ? Number(data.average_rating).toFixed(1) : "—"}</strong><span>${reviewCount ? `${"★".repeat(Math.round(Number(data.average_rating)))}${"☆".repeat(5 - Math.round(Number(data.average_rating)))}` : "No rating"}</span><small>${reviewCount} ${reviewCount === 1 ? "review" : "reviews"}</small></div>
    </div>
    <div class="store-review-actions">${reviewAction}</div>
    <div class="store-review-list">${reviewsMarkup}</div>`;
}

function openOrderTracking(orderId) {
  const id = Number(orderId);
  if (!Number.isSafeInteger(id) || id < 1) {
    notify("Choose a valid order to track.");
    return;
  }
  stopOrderTrackingRefresh();
  currentTrackingOrderId = id;
  setPage("tracking");
  const host = document.getElementById("tracking-content");
  if (!host) return;
  window.destroyCustomerDeliveryMap?.();
  host.innerHTML = `<p class="muted" role="status">Loading the latest order status…</p>`;
  trackingRefreshTimer = window.setInterval(() => refreshOrderTracking(), 15000);
  refreshOrderTracking(true);
}

function stopOrderTrackingRefresh() {
  if (trackingRefreshTimer !== null) {
    window.clearInterval(trackingRefreshTimer);
    trackingRefreshTimer = null;
  }
  currentTrackingOrderId = null;
  trackingRequestVersion++;
}

function formatOrderTimestamp(value) {
  if (!value) return "";
  const timestamp = String(value);
  const date = parseOrderTimestamp(timestamp);
  if (!date) return timestamp;
  return date.toLocaleString("en-PH", {
    month: "short", day: "numeric", year: "numeric",
    hour: "numeric", minute: "2-digit"
  });
}

function parseOrderTimestamp(value) {
  if (!value) return null;
  const timestamp = String(value);
  const date = new Date(timestamp.includes("T") ? timestamp : timestamp.replace(" ", "T"));
  return Number.isNaN(date.getTime()) ? null : date;
}

function formatPreparationEstimate() {
  return `${PREPARATION_ESTIMATE_MINUTES_MIN}-${PREPARATION_ESTIMATE_MINUTES_MAX} min`;
}

function formatEstimateDuration(value, referenceValue = null) {
  const estimateDate = parseOrderTimestamp(value);
  if (!estimateDate) return "Time unavailable";
  const placedDate = parseOrderTimestamp(referenceValue);
  const referenceDate = placedDate || new Date();
  const difference = estimateDate.getTime() - referenceDate.getTime();
  const totalMinutes = Math.max(1, Math.ceil(Math.abs(difference) / 60000));
  const hours = Math.floor(totalMinutes / 60);
  const minutes = totalMinutes % 60;
  const duration = [
    ...(hours ? [`${hours} hr`] : []),
    ...(minutes || !hours ? [`${minutes} min`] : []),
  ].join(" ");

  if (placedDate) return duration;
  return difference < 0 ? `${duration} ago` : `in ${duration}`;
}

function orderTimestampIsPast(value) {
  const date = parseOrderTimestamp(value);
  return date !== null && date.getTime() < Date.now();
}

function orderTrackingSteps(order) {
  const isPickup = order.fulfillment_type === "Pickup";
  const steps = isPickup
    ? ["Order received", "Confirmed by restaurant", "Preparing", "Ready for pickup", "Picked up"]
    : ["Order received", "Confirmed by restaurant", "Preparing", "Ready for pickup", "Waiting for rider", "Rider assigned", "Picked up", "Out for delivery", "Delivered"];
  const status = String(order.status || "");
  const deliveryStatus = String(order.delivery_status || "");
  const hasAssignedRider = Number(order.assigned_rider_id) > 0;
  let currentIndex = 0;

  if (status === "Confirmed") currentIndex = 1;
  if (status === "Preparing") currentIndex = 2;
  if (status === "Ready for Pickup") {
    currentIndex = isPickup ? 3 : deliveryStatus === "Assigned" || hasAssignedRider ? 5 : 4;
  }
  if (status === "Out for Delivery") currentIndex = isPickup ? 3 : 7;
  if (status === "Delivered") currentIndex = isPickup ? 4 : 8;
  if (status === "Picked Up") currentIndex = isPickup ? 4 : 6;
  if (!isPickup && deliveryStatus === "Assigned" && currentIndex < 5) currentIndex = 5;
  if (!isPickup && deliveryStatus === "Picked Up" && currentIndex < 6) currentIndex = 6;
  if (!isPickup && deliveryStatus === "In Transit" && currentIndex < 7) currentIndex = 7;
  if (!isPickup && deliveryStatus === "Delivered") currentIndex = 8;

  return {
    steps,
    currentIndex: Math.min(currentIndex, steps.length - 1),
    cancelled: status === "Cancelled",
    complete: status === "Delivered" || (isPickup && status === "Picked Up") || (!isPickup && deliveryStatus === "Delivered")
  };
}

function orderStatusLabel(order) {
  if (order.status === "Delivered" || order.delivery_status === "Delivered") return "Delivered";
  if (order.status === "Picked Up") return "Picked up";
  if (order.status === "Cancelled") return "Cancelled";
  if (order.delivery_status === "Failed") return "Delivery failed";
  if (order.status === "Ready for Pickup" && order.fulfillment_type === "Delivery") {
    return order.delivery_status === "Assigned" || Number(order.assigned_rider_id) > 0
      ? "Rider assigned"
      : "Waiting for rider assignment";
  }
  if (order.status === "Out for Delivery") return "Out for delivery";
  return String(order.status || "Status unavailable");
}

function orderRouteStatusLabel(order) {
  if (order.status === "Cancelled" || order.delivery_status === "Failed") return orderStatusLabel(order);
  if (order.status === "Delivered" || order.delivery_status === "Delivered") return "Delivered";
  if (order.fulfillment_type === "Pickup") return orderStatusLabel(order);
  if (order.status === "Out for Delivery" || ["Picked Up", "In Transit"].includes(order.delivery_status)) return "On the way";
  if (order.delivery_status === "Assigned") return "Rider assigned";
  if (order.status === "Ready for Pickup") {
    return order.delivery_status === "Assigned" || Number(order.assigned_rider_id) > 0
      ? "Rider assigned"
      : "Waiting for rider";
  }
  return orderStatusLabel(order);
}

function orderEstimateDetails(order, complete, cancelled) {
  if (cancelled) return [];

  const status = String(order.status || "");
  const deliveryStatus = String(order.delivery_status || "");
  const riderAssigned = Number(order.assigned_rider_id) > 0
    || ["Assigned", "Picked Up", "In Transit", "Delivered"].includes(deliveryStatus);
  const preparationComplete = complete
    || ["Ready for Pickup", "Out for Delivery", "Delivered", "Picked Up"].includes(status)
    || riderAssigned;
  const estimates = [];

  if (order.estimated_ready_at) {
    estimates.push({
      label: "Ready",
      value: order.estimated_ready_at,
      historical: preparationComplete,
      kind: "preparation",
    });
  } else if (!complete) {
    estimates.push({
      label: "Ready",
      message: status === "Preparing"
        ? formatPreparationEstimate()
        : preparationComplete
          ? "Estimate unavailable"
          : `${formatPreparationEstimate()} after prep starts`,
      kind: "preparation",
    });
  }
  if (order.fulfillment_type !== "Pickup" && deliveryStatus !== "Failed") {
    if (order.estimated_time) {
      estimates.push({
        label: "Arrival",
        value: order.estimated_time,
        historical: complete,
        kind: "arrival",
      });
    } else if (!complete) {
      estimates.push({
        label: "Arrival",
        message: riderAssigned
          ? "GPS pins needed"
          : "After rider accepts",
        kind: "arrival",
      });
    }
  }
  return estimates;
}

function orderStatusTracker(order) {
  const isPickup = order.fulfillment_type === "Pickup";
  if (order.status === "Cancelled") {
    return `<div class="order-tracker-box order-tracker-cancelled" role="status">Order cancelled</div>`;
  }
  const status = String(order.status || "");
  const deliveryStatus = String(order.delivery_status || "");
  const complete = status === "Delivered" || (isPickup && status === "Picked Up") || (!isPickup && deliveryStatus === "Delivered");
  const hasAssignedRider = Number(order.assigned_rider_id) > 0;
  let currentIndex = 0;
  if (status === "Confirmed" || status === "Preparing") currentIndex = 1;
  if (status === "Ready for Pickup") currentIndex = 2;
  if (!isPickup && (status === "Out for Delivery" || ["Assigned", "Picked Up", "In Transit"].includes(deliveryStatus))) currentIndex = 2;
  if (complete) currentIndex = 3;
  const steps = ["Confirm", "Preparing", isPickup ? "Ready for pickup" : "On the way", isPickup ? "Picked up" : "Delivered"];
  const riderIsOnTheWay = status === "Out for Delivery" || ["Picked Up", "In Transit"].includes(deliveryStatus);
  if (!isPickup && status === "Ready for Pickup" && !riderIsOnTheWay && deliveryStatus !== "Assigned" && !hasAssignedRider) {
    steps[2] = "Waiting for rider";
  } else if (!isPickup && deliveryStatus === "Assigned" && status !== "Out for Delivery") {
    steps[2] = "Rider assigned";
  }
  const progress = complete ? 100 : Math.round((currentIndex / (steps.length - 1)) * 100);
  const icons = ["✓", "▤", "🛵", "●"];
  const estimates = orderEstimateDetails(order, complete, false).map(estimate => {
    if (!estimate.value) {
      return `<p class="order-tracker-estimate">${escapeHtml(estimate.label)}: ${escapeHtml(estimate.message)}</p>`;
    }
    const isPreparation = estimate.kind === "preparation";
    const passed = !isPreparation && orderTimestampIsPast(estimate.value);
    const showPassed = passed && !estimate.historical;
    const duration = isPreparation
      ? formatPreparationEstimate()
      : formatEstimateDuration(estimate.value, estimate.historical ? order.order_date : null);
    return `<p class="order-tracker-estimate${showPassed ? " is-overdue" : ""}">${escapeHtml(estimate.label)}${showPassed ? " (late)" : ""}: ${escapeHtml(duration)}</p>`;
  }).join("");

  return `<div class="customer-order-progress" role="group" aria-label="Order progress">
    <div class="customer-order-progress-track" aria-hidden="true"><span style="width:${progress}%"></span></div>
    <ol class="customer-order-stepper" aria-label="Order stages">
      ${steps.map((step, index) => {
        const done = complete || index < currentIndex;
        const current = !complete && index === currentIndex;
        return `<li class="customer-order-step${done ? " is-complete" : ""}${current ? " is-current" : ""}"${current ? ' aria-current="step"' : ""}>
          <span class="customer-order-step-marker" aria-hidden="true">${done ? "✓" : icons[index]}</span>
          <span class="customer-order-step-label">${escapeHtml(step)}</span>
        </li>`;
      }).join("")}
    </ol>
    ${estimates}
  </div>`;
}

function renderOrderTracking(order) {
  const tracking = orderTrackingSteps(order);
  const isPickup = order.fulfillment_type === "Pickup";
  const isComplete = tracking.complete;
  const estimates = orderEstimateDetails(order, tracking.complete, tracking.cancelled);
  const completedAt = order.actual_time
    ? `<div class="tracking-detail"><span>Completed at</span><strong>${escapeHtml(formatOrderTimestamp(order.actual_time))}</strong></div>`
    : "";
  const riderPhone = String(order.rider_phone || "").replace(/[^\d+]/g, "");
  const riderPhoneIsValid = /^\+?\d{7,15}$/.test(riderPhone);
  const riderAssigned = Number(order.assigned_rider_id) > 0;
  const chatIsActive = !isPickup && !isComplete && !tracking.cancelled
    && ["Ready for Pickup", "Out for Delivery"].includes(String(order.status || ""))
    && riderAssigned
    && ["Assigned", "Picked Up", "In Transit"].includes(String(order.delivery_status || ""));
  const deliveryChat = chatIsActive
    ? `<section class="delivery-chat mt-3" data-delivery-chat data-order-id="${Number(order.order_id)}">
        <div class="delivery-chat-header">
          <strong>Browser chat with rider</strong>
          <span>Private to you and the assigned rider · active delivery only.</span>
        </div>
        <ol class="delivery-chat-messages" data-chat-messages role="log" aria-live="polite"></ol>
        <p class="delivery-chat-status" data-chat-status role="status" aria-live="polite">Connecting to delivery chat…</p>
        <form class="delivery-chat-form" data-delivery-chat-form>
          <label class="delivery-chat-label" for="customer-delivery-chat-message-${Number(order.order_id)}">Message rider</label>
          <textarea id="customer-delivery-chat-message-${Number(order.order_id)}" data-chat-input maxlength="1000" rows="2" placeholder="Write a message..." required></textarea>
          <button type="submit" disabled>Send</button>
        </form>
      </section>`
    : "";
  const deliveryChatNotice = !isPickup && !tracking.cancelled && !chatIsActive
    ? `<p class="delivery-chat-hint mt-3 mb-0" role="status">${isComplete
      ? "Chat closed after delivery."
      : riderAssigned
        ? "Chat unavailable for this delivery."
        : "Chat opens after a rider accepts."}</p>`
    : "";
  const riderInfo = order.rider_name || order.rider_phone || order.rider_vehicle
    ? `<section class="tracking-info-card"><h3>Assigned rider</h3>
        ${order.rider_name ? `<p class="tracking-rider-name">${escapeHtml(order.rider_name)}</p>` : ""}
        ${order.rider_vehicle ? `<p class="tracking-detail"><span>Vehicle</span><strong>${escapeHtml(order.rider_vehicle)}</strong></p>` : ""}
        ${order.rider_phone ? `<p class="tracking-detail"><span>Phone</span>${riderPhoneIsValid ? `<a href="tel:${escapeHtml(riderPhone)}" title="Open the device calling app">${escapeHtml(order.rider_phone)}</a>` : `<strong>${escapeHtml(order.rider_phone)}</strong>`}</p>` : ""}
        ${riderPhoneIsValid ? `<div class="delivery-contact-actions">
          <a href="tel:${escapeHtml(riderPhone)}" title="Open the device calling app"><span aria-hidden="true">☎</span> Call</a>
          <a href="sms:${escapeHtml(riderPhone)}" title="Open the device SMS app"><span aria-hidden="true">✉</span> SMS</a>
        </div>` : ""}
      </section>`
    : `<section class="tracking-info-card"><h3>Assigned rider</h3><p class="muted mb-0">${isPickup ? "This order is for pickup." : isComplete ? "No rider is recorded for this completed order." : riderAssigned ? "Rider details are unavailable." : "Rider details will appear after a rider accepts."}</p></section>`;
  const deliveryProof = !isPickup && isComplete
    ? `<section class="tracking-info-card"><h3>Delivery photo proof</h3>
        ${order.proof_url
          ? `<a class="delivery-proof-preview" href="${escapeHtml(order.proof_url)}" target="_blank" rel="noopener">
              <img class="delivery-proof-image" src="${escapeHtml(order.proof_url)}" alt="Photo proof for order code ${escapeHtml(order.order_code)}" loading="lazy">
            </a>
            <p class="muted mb-0">Photo provided by your delivery rider.</p>`
          : `<p class="muted mb-0">No photo proof was recorded for this completed delivery.</p>`}
      </section>`
    : "";
  const destination = isPickup ? order.restaurant_address : order.delivery_address;
  const destinationLabel = isPickup ? "Pickup location" : "Delivery address";
  const statusMessage = order.delivery_status === "Failed"
    ? `<p class="tracking-warning" role="alert">The latest delivery record is marked failed. Contact support for help with this order.</p>`
    : "";
  const savedLatitude = order.customer_latitude;
  const savedLongitude = order.customer_longitude;
  const hasCustomerPin = savedLatitude !== null && savedLatitude !== undefined && savedLatitude !== ""
    && savedLongitude !== null && savedLongitude !== undefined && savedLongitude !== ""
    && Number.isFinite(Number(savedLatitude)) && Number.isFinite(Number(savedLongitude))
    && Number(savedLatitude) >= -90 && Number(savedLatitude) <= 90
    && Number(savedLongitude) >= -180 && Number(savedLongitude) <= 180;
  const customerPinShare = !isPickup && !isComplete && !tracking.cancelled
    ? `<section class="tracking-gps-notice">
        <strong>Share delivery pin</strong>
        <p>Share only at the delivery address. Your assigned rider can view the pin.</p>
        <button type="button" class="tracking-refresh-button" data-share-customer-pin="${Number(order.order_id)}"${customerPinSharePendingOrder !== null ? " disabled" : ""}>${hasCustomerPin ? "Update pin" : "Share pin"}</button>
        <p id="customer-pin-share-status" class="tracking-pin-status" role="status" aria-live="polite">${hasCustomerPin ? "Pin saved. Update only at the delivery address." : "No pin shared; your written address will still be used."}</p>
      </section>`
    : "";
  const customerDeliveryMap = !isPickup && !tracking.cancelled
    ? `<section class="tracking-info-card customer-delivery-map-panel">
        <div>
          <h3>Delivery map</h3>
          <p class="muted mb-0">Rider location shows only while sharing is on.</p>
        </div>
        <div class="customer-delivery-map"
             data-customer-delivery-map
             data-order-id="${Number(order.order_id)}"
             data-order-status="${escapeHtml(String(order.status || ""))}"
             data-delivery-status="${escapeHtml(String(order.delivery_status || ""))}"
             data-rider-assigned="${Number(order.assigned_rider_id) > 0 ? "true" : "false"}"
             data-store-latitude="${escapeHtml(String(order.restaurant_latitude ?? ""))}"
             data-store-longitude="${escapeHtml(String(order.restaurant_longitude ?? ""))}"
             data-rider-latitude="${escapeHtml(String(order.rider_latitude ?? ""))}"
             data-rider-longitude="${escapeHtml(String(order.rider_longitude ?? ""))}"
             data-rider-accuracy="${escapeHtml(String(order.rider_location_accuracy ?? ""))}"
             data-rider-updated-at="${escapeHtml(String(order.rider_location_updated_at ?? ""))}"
             data-customer-latitude="${escapeHtml(String(order.customer_latitude ?? ""))}"
             data-customer-longitude="${escapeHtml(String(order.customer_longitude ?? ""))}"
             role="region" aria-label="Map showing the store, rider, and your delivery pin" tabindex="0"></div>
        <div class="customer-delivery-map-legend" aria-label="Map markers">
          <span><i class="customer-map-dot customer-map-dot--store" aria-hidden="true"></i>Store</span>
          <span><i class="customer-map-dot customer-map-dot--rider" aria-hidden="true"></i>Rider</span>
          <span><i class="customer-map-dot customer-map-dot--customer" aria-hidden="true"></i>You</span>
        </div>
        <p class="customer-delivery-map-status" data-customer-map-status role="status" aria-live="polite">Loading map locations…</p>
        <a class="customer-directions-link" data-customer-directions href="#" target="_blank" rel="noopener noreferrer" hidden>Open directions</a>
        <small class="customer-delivery-map-note">Road routes use the public OSRM demo and send precise pins to that service; it has no live traffic or production guarantee. Map tiles reveal the displayed area. Google Maps receives coordinates only if you open directions. Addresses are not geocoded.</small>
      </section>`
    : "";
  const riderGpsText = Number(order.assigned_rider_id) > 0
    ? "Live only while rider sharing is on."
    : "Waiting for rider assignment.";
  const timeline = tracking.cancelled
    ? `<div class="tracking-cancelled" role="status"><strong>Order cancelled</strong><p class="mb-0">This order will not continue through the fulfillment steps.</p></div>`
    : `<ol class="tracking-timeline">${tracking.steps.map((step, index) => {
      const done = index < tracking.currentIndex || (index === tracking.currentIndex && tracking.complete);
      const current = index === tracking.currentIndex && !tracking.complete;
      return `<li class="${done ? "is-complete" : ""}${current ? " is-current" : ""}"${current ? ' aria-current="step"' : ""}>
        <span class="tracking-timeline-marker">${done ? "✓" : index + 1}</span><span>${escapeHtml(step)}</span>
      </li>`;
    }).join("")}</ol>`;

  return `<article class="tracking-order-card">
    <header class="tracking-order-header">
      <div>
        <p class="eyebrow">ORDER CODE ${escapeHtml(order.order_code)}</p>
        <h2>${escapeHtml(orderStatusLabel(order))}</h2>
        <p class="muted mb-0">Placed ${escapeHtml(formatOrderTimestamp(order.order_date))}</p>
      </div>
      <button type="button" class="tracking-refresh-button" data-refresh-tracking>↻ Refresh</button>
    </header>
    <p class="tracking-sync-status" id="tracking-sync-status" role="status">Checking the latest order record…</p>
    ${statusMessage}
    <div class="tracking-content-grid">
      <section class="tracking-info-card tracking-progress-card">
        <h3>Order progress</h3>
        ${timeline}
        ${deliveryChat || deliveryChatNotice}
      </section>
      <div class="tracking-side-details">
        <section class="tracking-info-card">
          <h3>${isPickup ? "Pickup details" : "Delivery details"}</h3>
          ${order.restaurant_name ? `<div class="tracking-detail"><span>Restaurant(s)</span><strong>${escapeHtml(order.restaurant_name)}</strong></div>` : ""}
          ${order.restaurant_address ? `<div class="tracking-detail"><span>Restaurant location(s)</span><strong>${escapeHtml(order.restaurant_address)}</strong></div>` : ""}
          <div class="tracking-detail"><span>${destinationLabel}</span><strong>${escapeHtml(destination || "No address is recorded for this order.")}</strong></div>
          ${estimates.map(estimate => {
            if (!estimate.value) {
              return `<div class="tracking-detail tracking-estimate"><span>${escapeHtml(estimate.label)}</span><small>${escapeHtml(estimate.message)}</small></div>`;
            }
            const isPreparation = estimate.kind === "preparation";
            const passed = !isPreparation && orderTimestampIsPast(estimate.value);
            const showPassed = passed && !estimate.historical;
            const note = estimate.historical
              ? "Original estimate."
              : showPassed
                ? "Past estimate."
                : estimate.kind === "arrival"
                  ? "Approx.; traffic varies."
                : "Estimate.";
            const duration = isPreparation
              ? formatPreparationEstimate()
              : formatEstimateDuration(estimate.value, estimate.historical ? order.order_date : null);
            return `<div class="tracking-detail tracking-estimate${showPassed ? " is-overdue" : ""}"><span>${escapeHtml(estimate.label)}</span><strong>${escapeHtml(duration)}</strong><small>${note}</small></div>`;
          }).join("")}
          ${completedAt}
        </section>
        ${riderInfo}
        ${customerDeliveryMap}
        ${customerPinShare}
        ${deliveryProof}
        <section class="tracking-gps-notice"><strong>Rider location</strong><p class="mb-0">${riderGpsText}</p></section>
      </div>
    </div>
  </article>`;
}

async function shareCustomerDeliveryPin(button) {
  const orderId = Number(button.dataset.shareCustomerPin);
  if (!Number.isSafeInteger(orderId) || orderId < 1) {
    notify("Choose a valid delivery order.");
    return;
  }
  if (!window.isSecureContext || !navigator.geolocation) {
    const status = document.getElementById("customer-pin-share-status");
    if (status) status.textContent = "Location needs HTTPS and browser permission. Your address will still be used.";
    return;
  }
  if (customerPinSharePendingOrder !== null) return;

  customerPinSharePendingOrder = orderId;
  const setStatus = message => {
    if (currentPage !== "tracking" || currentTrackingOrderId !== orderId) return;
    const status = document.getElementById("customer-pin-share-status");
    if (status) status.textContent = message;
  };
  const setButtonDisabled = disabled => {
    const currentButton = document.querySelector(`[data-share-customer-pin="${orderId}"]`);
    if (currentButton) currentButton.disabled = disabled;
  };
  const finish = () => {
    if (customerPinSharePendingOrder !== orderId) return;
    customerPinSharePendingOrder = null;
    document.querySelectorAll("[data-share-customer-pin]").forEach(currentButton => {
      currentButton.disabled = false;
    });
  };

  setButtonDisabled(true);
  setStatus("Allow location access. Set this pin only at the delivery address.");
  navigator.geolocation.getCurrentPosition(async position => {
    if (currentPage !== "tracking" || currentTrackingOrderId !== orderId) {
      finish();
      return;
    }
    const { latitude, longitude } = position.coords;
    if (!Number.isFinite(latitude) || !Number.isFinite(longitude)
      || latitude < -90 || latitude > 90 || longitude < -180 || longitude > 180) {
      setStatus("Invalid location. Try again or use your written address.");
      finish();
      return;
    }
    try {
      if (!window.Eat2GoLiangaArea
        || !await window.Eat2GoLiangaArea.containsPoint(latitude, longitude)) {
        throw new Error("The delivery GPS pin must be inside Lianga, Surigao del Sur.");
      }
      setStatus("Saving your pin…");
      await apiPost({
        action: "share_delivery_pin",
        order_id: orderId,
        customer_latitude: latitude.toFixed(7),
        customer_longitude: longitude.toFixed(7)
      });
      if (currentPage === "tracking" && currentTrackingOrderId === orderId) {
        await refreshOrderTracking();
      }
    } catch (error) {
      setStatus(error.message || "Could not save your pin. Try again.");
    } finally {
      finish();
    }
  }, error => {
    if (error && error.code === 1) {
      setStatus("Location permission was denied. Allow access in browser settings or continue with your written address.");
    } else if (error && error.code === 3) {
      setStatus("The location request timed out. Check device location services and try again.");
    } else {
      setStatus("Could not read your location. Check device location services and try again.");
    }
    finish();
  }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
}

async function refreshOrderTracking(showLoading = false) {
  const orderId = currentTrackingOrderId;
  const host = document.getElementById("tracking-content");
  if (!orderId || currentPage !== "tracking" || !host) return;

  const requestVersion = ++trackingRequestVersion;
  if (showLoading) {
    window.destroyCustomerDeliveryMap?.();
    host.innerHTML = `<p class="muted" role="status">Loading the latest order status…</p>`;
  } else {
    const syncStatus = document.getElementById("tracking-sync-status");
    if (syncStatus) syncStatus.textContent = "Checking the latest order record…";
  }

  try {
    const data = await requestJson(`store_api.php?action=order_tracking&order_id=${encodeURIComponent(orderId)}&t=${Date.now()}`);
    if (requestVersion !== trackingRequestVersion || currentPage !== "tracking" || currentTrackingOrderId !== orderId) return;
    if (!data.order || Number(data.order.order_id) !== orderId) throw new Error("The order tracking response was incomplete.");
    window.destroyCustomerDeliveryMap?.();
    host.innerHTML = renderOrderTracking(data.order);
    window.initializeDeliveryChats?.(host);
    window.initializeCustomerDeliveryMap?.(host);
    const syncStatus = document.getElementById("tracking-sync-status");
    if (syncStatus) syncStatus.textContent = `Last checked ${formatOrderTimestamp(new Date().toISOString())}. Status refreshes every 15 seconds.`;
  } catch (error) {
    if (requestVersion !== trackingRequestVersion || currentPage !== "tracking" || currentTrackingOrderId !== orderId) return;
    const message = escapeHtml(error.message || "Could not load the latest order status.");
    if (showLoading) {
      host.innerHTML = `<div class="tracking-load-error" role="alert"><p>${message}</p><button type="button" class="tracking-refresh-button" data-refresh-tracking>Try again</button></div>`;
    } else {
      const syncStatus = document.getElementById("tracking-sync-status");
      if (syncStatus) syncStatus.textContent = `Could not refresh order status: ${error.message || "Please try again."}`;
    }
  }
}

async function openReviewModal(storeRef = "Store") {
  const store = stores.find(item => Number(item.restaurant_id) === Number(storeRef))
    || stores.find(item => item.restaurant_name === storeRef);
  if (!store || !Number(store.restaurant_id)) {
    notify("This store is no longer available in the customer catalog.");
    return;
  }
  if (!customer) {
    notify("Sign in as a customer to review a store after a completed order.");
    return;
  }
  try {
    const data = await requestJson(`store_api.php?action=reviews&restaurant_id=${encodeURIComponent(store.restaurant_id)}`);
    if (!data.can_review) {
      notify("You can review this store after an order is marked Delivered or Picked Up.");
      return;
    }
    activeReviewStore = store;
    activeReviewRating = Number(data.my_review?.rating) || 0;
    const previousText = String(data.my_review?.review_text || "");
    const modalContainer = document.createElement("div");
    modalContainer.id = "review-modal-wrap";
    modalContainer.innerHTML = `
      <div class="review-modal-backdrop" id="review-modal-backdrop">
        <section class="review-modal" role="dialog" aria-modal="true" aria-labelledby="review-modal-title">
          <div class="review-modal-heading">
            <div><p class="eyebrow">YOUR EXPERIENCE</p><h2 id="review-modal-title">${data.my_review ? "Update your review" : "Rate"} ${escapeHtml(store.restaurant_name)}</h2></div>
            <button type="button" class="review-modal-close" data-review-close aria-label="Close review form">×</button>
          </div>
          <p class="review-modal-help">Your rating is based on a completed order from this store.</p>
          <div class="review-rating-control">
            <div class="review-rating-stars" role="radiogroup" aria-label="Choose a rating from 1 to 5 stars">
              ${[1, 2, 3, 4, 5].map(rating => `<button type="button" class="review-star-button${rating <= activeReviewRating ? " is-selected" : ""}" role="radio" aria-checked="${rating === activeReviewRating}" aria-label="${rating} ${rating === 1 ? "star" : "stars"}" data-review-rating="${rating}">★</button>`).join("")}
            </div>
            <p id="review-rating-label" aria-live="polite">${activeReviewRating ? `${activeReviewRating} out of 5 stars selected` : "Select a star rating"}</p>
          </div>
          <label class="review-comment-label" for="review-comment">Written review <span>(optional)</span></label>
          <textarea id="review-comment" class="review-comment" rows="4" maxlength="1000" placeholder="Share what went well or what could be better…">${escapeHtml(previousText)}</textarea>
          <p class="review-character-count"><span id="review-character-count">${previousText.length}</span>/1000 characters</p>
          <p class="review-form-message" id="review-form-message" role="alert" hidden></p>
          <div class="review-modal-actions">
            <button type="button" class="review-cancel-button" data-review-close>Cancel</button>
            <button type="button" class="store-review-button" data-submit-review>${data.my_review ? "Save changes" : "Post review"}</button>
          </div>
        </section>
      </div>`;
    document.body.appendChild(modalContainer);
    modalContainer.querySelector("[data-review-rating]")?.focus();
    document.getElementById("review-comment").addEventListener("input", event => {
      document.getElementById("review-character-count").textContent = String(event.target.value.length);
    });
  } catch (error) {
    notify(error.message || "Could not open the review form.");
  }
}

function closeReviewModal() {
  document.getElementById("review-modal-wrap")?.remove();
  activeReviewStore = null;
  activeReviewRating = 0;
}

function setReviewRating(rating) {
  const nextRating = Number(rating);
  const ratingIncreased = nextRating > activeReviewRating;
  activeReviewRating = nextRating;
  document.querySelectorAll("[data-review-rating]").forEach(button => {
    const selected = Number(button.dataset.reviewRating) <= activeReviewRating;
    button.classList.toggle("is-selected", selected);
    button.setAttribute("aria-checked", String(Number(button.dataset.reviewRating) === activeReviewRating));
    button.classList.remove("is-rising");
    if (ratingIncreased && selected) button.classList.add("is-rising");
  });
  const label = document.getElementById("review-rating-label");
  if (label) label.textContent = `${activeReviewRating} out of 5 stars selected`;
}

async function submitReview() {
  const message = document.getElementById("review-form-message");
  const submitButton = document.querySelector("[data-submit-review]");
  const reviewText = document.getElementById("review-comment")?.value || "";
  if (!activeReviewStore || !activeReviewRating) {
    if (message) {
      message.textContent = "Choose a star rating before posting your review.";
      message.hidden = false;
    }
    return;
  }
  if (submitButton) {
    submitButton.disabled = true;
    submitButton.textContent = "Saving…";
  }
  if (message) message.hidden = true;
  try {
    const result = await apiPost({
      action: "submit_review",
      restaurant_id: Number(activeReviewStore.restaurant_id),
      rating: activeReviewRating,
      review_text: reviewText
    });
    const reviewedStore = activeReviewStore;
    reviewedStore.average_rating = result.average_rating;
    reviewedStore.review_count = result.review_count;
    closeReviewModal();
    notify(result.message || "Your review has been saved.");
    if (activeStoreDetail?.restaurant_id === reviewedStore.restaurant_id && currentPage === "store-detail") {
      try {
        await loadStoreReviews(reviewedStore);
      } catch {
        // The saved review remains successful; the Reviews tab shows its own retry state.
      }
    }
    renderStores();
  } catch (error) {
    if (message) {
      message.textContent = error.message || "Your review could not be saved. Please try again.";
      message.hidden = false;
    }
    if (submitButton) {
      submitButton.disabled = false;
      submitButton.textContent = "Try again";
    }
  }
}

async function cancelCustomerOrder(orderId, orderCode) {
  if (!confirm("Are you sure you want to cancel order code " + orderCode + "?")) return;
  try {
    const result = await apiPost({ action: "cancel_order", order_id: Number(orderId) });
    notify(result.message || "Order cancelled successfully.");
    ordersView = "history";
    await renderOrders();
  } catch (error) {
    notify(error.message || "Orders in preparation or beyond cannot be cancelled.");
  }
}

async function clearOrderHistory() {
  if (!confirm("Clear completed and cancelled orders from your history? Active orders will stay visible, and the order records will be preserved.")) return;
  const button = document.querySelector("[data-clear-order-history]");
  if (button) {
    button.disabled = true;
    button.textContent = "Clearing…";
  }
  try {
    const result = await apiPost({ action: "clear_order_history" });
    ordersView = "history";
    await renderOrders();
    notify(result.message || "Order history cleared.");
  } catch (error) {
    const currentButton = document.querySelector("[data-clear-order-history]");
    if (currentButton) {
      currentButton.disabled = false;
      currentButton.textContent = "Clear all";
    }
    notify(error.message || "Could not clear your order history.");
  }
}

function updateCartCount() {
  const count = cartCount();
  const sideEl = document.getElementById("side-cart-count");
  if (sideEl) sideEl.textContent = count;

  const mobileEl = document.getElementById("mobile-cart-count");
  if (mobileEl) {
    mobileEl.textContent = count;
    mobileEl.hidden = count === 0;
  }
  document.querySelector(".cart-top")?.setAttribute("aria-label", `Shopping cart, ${count} ${count === 1 ? "item" : "items"}`);
  const bar = document.getElementById("menu-cart-bar");
  if (bar) {
    bar.hidden = count === 0 || currentPage !== "menu";
    const summary = cartSummary();
    document.getElementById("menu-cart-summary").textContent =
      `${summary.item_count} ${summary.item_count === 1 ? "item" : "items"} · ${summary.product_count} ${summary.product_count === 1 ? "product" : "products"} · ${cartStoreName()} · ${centsToPeso(summary.subtotal_cents)}`;
  }
  if (document.getElementById("cart-drawer")?.classList.contains("open")) renderCartDrawer();
}

function animateCartItem(source) {
  if (document.body.classList.contains("eat2go-reduced-motion") || !source) return;

  const sourceRect = source.getBoundingClientRect();
  const targets = [
    document.querySelector(".mobile-cart-button"),
    document.getElementById("side-cart-count")?.closest(".nav-item"),
    document.getElementById("menu-cart-bar")
  ].filter(Boolean);
  const target = targets.find(element => {
    const rect = element.getBoundingClientRect();
    return rect.width > 0 && rect.height > 0;
  });
  if (!target) return;

  const targetRect = target.getBoundingClientRect();
  const card = source.closest("[data-product]");
  const image = card?.querySelector(".food-photo");
  const clone = document.createElement("div");
  clone.className = "cart-flying-item";
  if (image && image.currentSrc) {
    clone.style.backgroundImage = `url("${image.currentSrc.replace(/"/g, '\\"')}")`;
  } else {
    clone.textContent = "+";
  }
  clone.style.left = `${sourceRect.left + sourceRect.width / 2 - 22}px`;
  clone.style.top = `${sourceRect.top + sourceRect.height / 2 - 22}px`;
  document.body.appendChild(clone);

  const deltaX = targetRect.left + targetRect.width / 2 - (sourceRect.left + sourceRect.width / 2);
  const deltaY = targetRect.top + targetRect.height / 2 - (sourceRect.top + sourceRect.height / 2);
  const animation = clone.animate([
    { transform: "translate(0, 0) scale(1)", opacity: 1, offset: 0 },
    { transform: `translate(${deltaX * 0.55}px, ${deltaY * 0.35 - 55}px) scale(.82) rotate(8deg)`, opacity: 1, offset: 0.55 },
    { transform: `translate(${deltaX}px, ${deltaY}px) scale(.18) rotate(-12deg)`, opacity: .25, offset: 1 }
  ], {
    duration: 650,
    easing: "cubic-bezier(.18,.72,.22,1)",
    fill: "forwards"
  });

  animation.finished.finally(() => {
    clone.remove();
    target.classList.remove("cart-target-bump");
    void target.offsetWidth;
    target.classList.add("cart-target-bump");
    window.setTimeout(() => target.classList.remove("cart-target-bump"), 500);
  }).catch(() => clone.remove());
}

function setCustomer(user) {
  const nextCustomer = user || null;
  const customerChanged = Number(customer?.id || 0) !== Number(nextCustomer?.id || 0);
  customer = nextCustomer;
  if (customerChanged) {
    if (customerPresenceTimer) window.clearInterval(customerPresenceTimer);
    customerPresenceTimer = null;
    if (customer && Number(customer.id) > 0) {
      sendCustomerPresence();
      customerPresenceTimer = window.setInterval(sendCustomerPresence, 30000);
    }
    notificationInboxInitialized = false;
    latestNotificationId = 0;
    notificationResponseVersion += 1;
  }
  const login = document.getElementById("store-account-link");
  if (login) login.hidden = Boolean(customer);
  document.querySelectorAll(".authenticated-only").forEach(control => {
    control.hidden = !customer;
  });
  if (!customer) {
    notificationResponseVersion += 1;
    if (notificationRefreshTimer) window.clearInterval(notificationRefreshTimer);
    notificationRefreshTimer = null;
    notificationRefreshInFlight = false;
    renderNotifications({ notifications: [], unread_count: 0 });
  } else {
    if (customerChanged) refreshNotifications(true);
    if (!notificationRefreshTimer) {
      notificationRefreshTimer = window.setInterval(() => refreshNotifications(), 15000);
    }
  }
}

async function sendCustomerPresence() {
  const customerApp = document.getElementById("customer-app");
  if (!customer || customerApp?.hidden || document.visibilityState !== "visible" || customerPresenceRequestPending) return;
  customerPresenceRequestPending = true;
  try {
    const response = await fetch("customer_presence_api.php", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json", "Accept": "application/json" },
      body: JSON.stringify({ csrf_token: csrfToken })
    });
    const data = await response.json();
    if (!response.ok) {
      if (response.status === 401 || response.status === 403) {
        if (customerPresenceTimer) window.clearInterval(customerPresenceTimer);
        customerPresenceTimer = null;
      }
      throw new Error(data.message || "Customer online status could not be updated.");
    }
  } catch (error) {
    console.warn("Customer presence update failed:", error);
  } finally {
    customerPresenceRequestPending = false;
  }
}

function refreshCartUI() {
  updateCartCount();
  renderProducts("home-products", currentCategory, currentProductSearch);
  renderProducts("menu-products", currentCategory, currentProductSearch);
  if (currentPage === "favorites") renderFavorites();
  if (currentPage === "cart") renderCart();
  if (currentPage === "checkout") renderCheckoutSummary();
}

function updateCart(items, summary = null) {
  cart = {};
  items.forEach(item => {
    const id = Number(item.product_id);
    const price = Number(item.price);
    const quantity = Number(item.quantity);
    cart[id] = {
      id,
      name: item.name,
      description: item.description || "",
      category: item.category,
      restaurant: item.restaurant,
      restaurantId: Number(item.restaurant_id),
      price,
      image: item.image || "",
      quantity,
      available: item.available !== false,
      stockQuantity: item.stock_quantity === null || item.stock_quantity === undefined ? null : Number(item.stock_quantity)
    };
  });
  serverCartSummary = summary;
  refreshCartUI();
}

function setDeliveryAddress(address) {
  const cleanAddress = String(address || "").trim();
  const addressText = document.getElementById("current-delivery-address");
  if (!cleanAddress || !addressText) return;
  addressText.innerHTML = `${escapeHtml(cleanAddress)} <span aria-hidden="true">▾</span>`;
}

let storeCatalogReady = false;
let storeStatusRefreshInFlight = false;

async function loadStore() {
  const home = document.getElementById("home-products");
  if (home) home.setAttribute("aria-busy", "true");
  try {
    const [catalog, state] = await Promise.all([
      requestJson("store_api.php?action=catalog"),
      requestJson("store_api.php?action=state")
    ]);
    products.splice(0, products.length, ...catalog.products.map(item => ({
      id: Number(item.product_id),
      name: item.name,
      description: item.description || "",
      category: item.category_name,
      price: Number(item.price),
      image: item.image || "",
      restaurant: item.restaurant_name,
      restaurantId: Number(item.restaurant_id),
      quantitySold: Number(item.quantity_sold) || 0,
      tone: "cream",
      status: item.status,
      stockQuantity: item.stock_quantity === null ? null : Number(item.stock_quantity)
    })));
    stores = Array.isArray(catalog.stores) ? catalog.stores : [];
    storeCatalogReady = true;
    setCustomer(state.authenticated ? state.user : null);
    if (state.authenticated && state.user) setDeliveryAddress(state.user.address);
    updateCart(state.items || [], state.summary || null);
    renderAll();
    if (state.message) notify(state.message);
  } catch (error) {
    const message = `<div class="empty-state" role="alert"><h2>Menu unavailable</h2><p>${escapeHtml(error.message)}</p><button class="orange-button" type="button" id="retry-store">Try again</button></div>`;
    document.getElementById("home-products").innerHTML = message;
    document.getElementById("menu-products").innerHTML = message;
    document.getElementById("home-stores").innerHTML = message;
    document.getElementById("store-list").innerHTML = message;
  } finally {
    if (home) home.removeAttribute("aria-busy");
  }
}

async function refreshStoreStatuses() {
  if (!storeCatalogReady || storeStatusRefreshInFlight || document.visibilityState !== "visible") return;
  storeStatusRefreshInFlight = true;
  try {
    const data = await requestJson("store_api.php?action=store_statuses");
    if (!Array.isArray(data.stores)) throw new Error("Store availability data is incomplete.");

    const currentStatuses = new Map(stores.map(store => [Number(store.restaurant_id), store.status]));
    const latestStatuses = new Map(data.stores.map(store => [Number(store.restaurant_id), store.status]));
    const statusChanged = currentStatuses.size !== latestStatuses.size
      || [...latestStatuses].some(([restaurantId, status]) => currentStatuses.get(restaurantId) !== status);

    if (statusChanged) await loadStore();
  } catch (error) {
    console.error("Could not refresh store availability.", error);
  } finally {
    storeStatusRefreshInFlight = false;
  }
}

function addToCart(id, quantity = 1, returnToMenu = false, source = null) {
  const product = getProduct(id);
  if (!product || !itemAvailable(product)) {
    notify("This product is no longer available.");
    return;
  }
  if (!customer) {
    apiPost({ action: "add", product_id: Number(id), quantity }).then(() => {
      notify("Sign in to add this product to your cart.");
    }).catch(error => {
      if (error.status === 401 && error.loginUrl) {
        window.location.assign(error.loginUrl);
        return;
      }
      notify(error.message);
    });
    return;
  }
  animateCartItem(source);
  changeCartQuantity(
    Number(id),
    (cart[Number(id)]?.quantity || 0) + quantity,
    true,
    returnToMenu ? () => setPage("menu") : null
  );
}

function animateFavorite(source, isFavorite) {
  if (!source) return;
  source.classList.remove("favorite-pop");
  void source.offsetWidth;
  source.classList.add("favorite-pop");
  window.setTimeout(() => source.classList.remove("favorite-pop"), 450);
  if (isFavorite) {
    for (let index = 0; index < 6; index += 1) {
      const particle = document.createElement("span");
      particle.className = "favorite-particle";
      particle.style.setProperty("--spark-angle", `${index * 60}deg`);
      source.appendChild(particle);
      window.setTimeout(() => particle.remove(), 550);
    }
  }
}

function toggleFavorite(id, source = null) {
  id = Number(id);
  favorites.has(id) ? favorites.delete(id) : favorites.add(id);
  const isFavorite = favorites.has(id);
  localStorage.setItem("eat2go-favorites", JSON.stringify([...favorites]));
  renderAll();
  if (currentPage === "favorites") renderFavorites();
  const refreshedSource = source
    ? Array.from(document.querySelectorAll("[data-favorite]")).find(button => button.dataset.favorite === String(id))
    : null;
  animateFavorite(refreshedSource || source, isFavorite);
  notify(isFavorite ? "Added to favorites" : "Removed from favorites");
}

function toggleStoreFavorite(storeName, source = null) {
  const name = String(storeName);
  favoriteStores.has(name) ? favoriteStores.delete(name) : favoriteStores.add(name);
  const isFavorite = favoriteStores.has(name);
  localStorage.setItem("eat2go-favorite-stores", JSON.stringify([...favoriteStores]));
  renderAll();
  const refreshedSource = source
    ? Array.from(document.querySelectorAll("[data-favorite-store]")).find(button => button.dataset.favoriteStore === name)
    : null;
  animateFavorite(refreshedSource || source, isFavorite);
  notify(isFavorite ? "Store added to favorites" : "Store removed from favorites");
}

function cartStoreBreakdownMarkup(fulfillment = "Delivery") {
  const stores = cartStoreGroups();
  if (!stores.length) return "";
  const feeLabel = fulfillment === "Pickup" ? "Pickup fee" : "Delivery fee";
  return `<div class="cart-store-breakdown"><strong>By store</strong>${stores.map(store => {
    const fee = fulfillment !== "Pickup" && store.subtotalCents < freeDeliveryThresholdCents ? deliveryFeeCents : 0;
    return `<div class="summary-line"><span>${escapeHtml(store.restaurant)} · ${store.itemCount} ${store.itemCount === 1 ? "item" : "items"}</span><strong>${centsToPeso(store.subtotalCents)}</strong></div>
      <div class="summary-line"><span>${feeLabel}</span><strong>${fee ? centsToPeso(fee) : "FREE"}</strong></div>`;
  }).join("")}</div>`;
}

function summaryHTML(buttonText, target) {
  const summary = cartSummary();
  const count = summary.item_count;
  return `<h2>Order summary</h2>
    <p class="cart-summary-count">${count} ${count === 1 ? "item" : "items"} · ${summary.product_count} different ${summary.product_count === 1 ? "product" : "products"}</p>
    ${summary.store_count > 1 ? `<p class="muted">${summary.store_count} separate store orders</p>` : ""}
    <div class="summary-line"><span>Subtotal</span><strong>${centsToPeso(summary.subtotal_cents)}</strong></div>
    <div class="summary-line"><span>${summary.store_count > 1 ? "Delivery fees (per store)" : "Delivery fee"}</span><strong>${summary.delivery_fee_cents ? centsToPeso(summary.delivery_fee_cents) : "FREE"}</strong></div>
    <div class="summary-line"><span>Service fee</span><strong>${centsToPeso(summary.service_fee_cents)}</strong></div>
    <div class="summary-line"><span>Discount</span><strong>−${centsToPeso(summary.discount_cents)}</strong></div>
    <div class="summary-line summary-total"><strong>Total</strong><strong>${centsToPeso(summary.total_cents)}</strong></div>
    ${cartCanCheckout() ? "" : `<p class="cart-stock-warning" role="alert">${escapeHtml(cartCheckoutWarning())}</p>`}
    <button class="orange-button" type="button" data-page="${target}" ${!cartCanCheckout() ? "disabled" : ""}>${buttonText} <span aria-hidden="true">→</span></button>`;
}

function renderCart() {
  const host = document.getElementById("cart-items");
  const summary = document.getElementById("cart-summary");
  const entries = Object.values(cart);
  if (!entries.length) {
    host.innerHTML = `<div class="empty-state"><span aria-hidden="true">🛒</span><h2>Your cart is empty</h2><p>Browse the menu to find something delicious.</p><button class="orange-button" type="button" data-page="menu">Browse the menu</button></div>`;
    summary.innerHTML = `<h2>Order summary</h2><p class="muted">Add items to see your total here.</p>`;
    return;
  }
  const restaurant = cartStoreName();
  host.innerHTML = `
    <div class="figma-cart-header">
      <button type="button" class="figma-cart-back" data-page="menu">‹ Your Cart</button>
      <button type="button" class="figma-clear-all" data-cart-clear>Clear All</button>
    </div>
    <div class="cart-restaurant mb-3"><span aria-hidden="true">🏪</span><div><strong>${escapeHtml(restaurant)}</strong><small>${cartStoreGroups().length > 1 ? "Items are grouped into separate orders by store" : "Store order"}</small></div></div>
    ${cartStoreGroups().map(store => `
      <section class="cart-store-group" aria-label="Items from ${escapeHtml(store.restaurant)}">
        <h3>${escapeHtml(store.restaurant)}</h3>
        ${entries.filter(item => Number(item.restaurantId) === store.restaurantId).map(item => `
          <article class="figma-cart-card ${item.available ? "" : "cart-item-unavailable"}">
            <div class="figma-cart-thumb"><img src="${escapeHtml(imageFor(item))}" alt="" loading="lazy"></div>
            <div class="figma-cart-main">
              <h3>${escapeHtml(item.name)}</h3>
              <div class="figma-cart-price">${centsToPeso(moneyCents(item.price))}</div>
              <div class="figma-cart-stepper">
                <button type="button" data-cart-change="${item.id}" data-change="-1" aria-label="Decrease quantity">−</button>
                <strong>${item.quantity}</strong>
                <button type="button" data-cart-change="${item.id}" data-change="1" aria-label="Increase quantity" ${item.stockQuantity !== null && item.quantity >= item.stockQuantity ? "disabled" : ""}>+</button>
              </div>
            </div>
            <button type="button" class="figma-trash-btn" data-remove="${item.id}" aria-label="Remove item">🗑</button>
          </article>
        `).join("")}
      </section>
    `).join("")}
  `;

  const summaryData = cartSummary();
  summary.innerHTML = `
    <div class="figma-summary-box">
      ${cartStoreBreakdownMarkup()}
      <div class="summary-line"><span>Subtotal</span><strong>${centsToPeso(summaryData.subtotal_cents)}</strong></div>
      <div class="summary-line"><span>${summaryData.store_count > 1 ? "Delivery Fees" : "Delivery Fee"}</span><strong>${summaryData.delivery_fee_cents ? centsToPeso(summaryData.delivery_fee_cents) : "FREE"}</strong></div>
      <hr class="my-3 cart-summary-divider">
      <div class="summary-line summary-total"><strong class="fs-5">Total</strong><strong class="fs-5">${centsToPeso(summaryData.total_cents)}</strong></div>
      ${cartCanCheckout() ? "" : `<p class="cart-stock-warning" role="alert">${escapeHtml(cartCheckoutWarning())}</p>`}
      <button class="orange-button figma-cta-button mt-3" type="button" data-page="checkout" ${!cartCanCheckout() ? "disabled" : ""}>Proceed to checkout</button>
      <button type="button" class="continue-shopping mt-2" data-page="menu">Continue shopping</button>
    </div>
  `;
}

function renderCartDrawer() {
  const itemsHost = document.getElementById("cart-drawer-items");
  const summaryHost = document.getElementById("cart-drawer-summary");
  const count = cartCount();
  document.getElementById("cart-drawer-count").textContent =
    `${count} ${count === 1 ? "item" : "items"} · ${Object.keys(cart).length} products${cartStoreName() ? ` · ${cartStoreName()}` : ""}`;
  if (!count) {
    itemsHost.innerHTML = `<div class="cart-drawer-empty"><span aria-hidden="true">🛒</span><strong>Your cart is empty</strong><p>Browse the menu to find something delicious.</p><button type="button" class="orange-button" data-page="menu">Browse menu</button></div>`;
    summaryHost.innerHTML = "";
    return;
  }
  itemsHost.innerHTML = Object.values(cart).map(item => `<article class="drawer-cart-item">
    <img src="${escapeHtml(imageFor(item))}" alt="" loading="lazy">
    <div class="drawer-cart-item-info"><strong>${escapeHtml(item.name)}</strong><small>${peso(item.price)} each</small>
      ${cartItemAvailable(item) ? "" : `<small class="cart-stock-warning">Unavailable or stock changed</small>`}
      <div class="quantity"><button type="button" data-cart-change="${item.id}" data-change="-1" aria-label="Decrease ${escapeHtml(item.name)} quantity">−</button><strong>${item.quantity}</strong><button type="button" data-cart-change="${item.id}" data-change="1" aria-label="Increase ${escapeHtml(item.name)} quantity" ${item.stockQuantity !== null && item.quantity >= item.stockQuantity ? "disabled" : ""}>+</button></div>
    </div>
    <div class="drawer-cart-item-end"><strong>${centsToPeso(moneyCents(item.price) * item.quantity)}</strong><button type="button" class="drawer-remove" data-remove="${item.id}">Remove</button></div>
  </article>`).join("");
  summaryHost.innerHTML = summaryHTML("View cart and checkout", "cart")
    + `<button type="button" class="cart-clear-button" data-cart-clear>Clear cart</button>`;
}

function openCartDrawer() {
  const drawer = document.getElementById("cart-drawer");
  drawerReturnFocus = document.activeElement;
  drawer.classList.add("open");
  drawer.setAttribute("aria-hidden", "false");
  drawer.inert = false;
  document.getElementById("cart-drawer-backdrop").hidden = false;
  document.body.classList.add("cart-drawer-open");
  renderCartDrawer();
  drawer.querySelector("[data-cart-close]").focus();
}

function closeCartDrawer() {
  const drawer = document.getElementById("cart-drawer");
  if (!drawer?.classList.contains("open")) return;
  drawer.classList.remove("open");
  drawer.setAttribute("aria-hidden", "true");
  drawer.inert = true;
  document.getElementById("cart-drawer-backdrop").hidden = true;
  document.body.classList.remove("cart-drawer-open");
  if (drawerReturnFocus instanceof HTMLElement) drawerReturnFocus.focus();
}

function changeQuantity(id, amount) {
  const item = cart[id];
  if (!item) return;
  changeCartQuantity(Number(id), item.quantity + amount, true);
}

function changeCartQuantity(id, quantity, showSuccess = false, onSuccess = null) {
  const previous = cart[id] ? { ...cart[id] } : null;
  if (quantity > 0 && !previous) {
    const product = getProduct(id);
    if (!product) return;
    cart[id] = { ...product, id, quantity, stockQuantity: product.stockQuantity ?? null };
  } else if (quantity > 0) {
    cart[id] = { ...cart[id], quantity };
  } else {
    delete cart[id];
  }
  serverCartSummary = null;
  refreshCartUI();

  const operation = cartMutationQueue.then(() => apiPost(
    quantity > 0
      ? { action: "quantity", product_id: id, quantity }
      : { action: "remove", product_id: id }
  ));
  cartMutationQueue = operation.catch(() => {});
  operation.then(data => {
    updateCart(data.items || [], data.summary || null);
    if (showSuccess) notify(data.message || "Cart updated.");
    if (onSuccess) onSuccess();
  }).catch(error => {
    if (error.status === 401 && error.loginUrl) {
      window.location.assign(error.loginUrl);
      return;
    }
    notify(error.message);
    loadStore();
  });
}

function clearCart() {
  cart = {};
  serverCartSummary = null;
  refreshCartUI();
  const operation = cartMutationQueue.then(() => apiPost({ action: "clear" }));
  cartMutationQueue = operation.catch(() => {});
  operation.then(data => updateCart(data.items || [], data.summary || null)).catch(error => {
    if (error.status === 401 && error.loginUrl) {
      window.location.assign(error.loginUrl);
      return;
    }
    notify(error.message);
    loadStore();
  });
}

function showDetail(id) {
  const product = getProduct(id);
  if (!product) return;
  const detailBackPage = currentPage === "store-detail" ? "store-detail" : "menu";
  const detailBackLabel = detailBackPage === "store-detail" && activeStoreDetail
    ? `Back to ${activeStoreDetail.restaurant_name}`
    : "Go back";
  currentProduct = product;
  setPage("detail");
  const content = document.getElementById("detail-content");
  const available = itemAvailable(product);
  const isFavorite = favorites.has(product.id);
  const itemInCart = cart[product.id];
  const currentQty = itemInCart ? itemInCart.quantity : 1;

  content.innerHTML = `
    <article class="figma-detail-card">
      <div class="figma-detail-hero">
        <img src="${escapeHtml(imageFor(product))}" alt="${escapeHtml(product.name)}">
        <button type="button" class="figma-hero-back" data-page="${detailBackPage}" aria-label="${escapeHtml(detailBackLabel)}">‹</button>
        <button type="button" class="figma-hero-favorite ${isFavorite ? "saved" : ""}" data-favorite="${product.id}" aria-label="Toggle favorite">${isFavorite ? "♥" : "♡"}</button>
      </div>
      <div class="figma-detail-body">
        <h1 class="figma-detail-title">${escapeHtml(product.name)}</h1>
        <div class="figma-detail-price">${peso(product.price)}</div>
        <p class="product-shop-subtitle mb-2"><button type="button" class="border-0 bg-transparent p-0 fw-bold product-shop-link text-start" data-open-store-detail="${escapeHtml(product.restaurant)}">🏪 ${escapeHtml(product.restaurant)} ›</button></p>
        <p class="figma-detail-desc">${escapeHtml(product.description || "Crispy golden French fries topped with creamy cheese sauce, savory seasonings, and fresh herbs for a rich, cheesy, and flavorful snack.")}</p>
        <div class="figma-detail-stepper">
          <button type="button" onclick="const input = document.getElementById('detail-quantity'); if (Number(input.value) > 1) input.value = Number(input.value) - 1;">−</button>
          <input id="detail-quantity" type="number" min="1" max="99" value="${currentQty}" readonly>
          <button type="button" onclick="const input = document.getElementById('detail-quantity'); if (Number(input.value) < 99) input.value = Number(input.value) + 1;">+</button>
        </div>
        <button class="figma-cta-button orange-button" type="button" data-add-detail="${product.id}" ${available ? "" : "disabled"}>
          ${available ? "Add to Cart" : "Currently Unavailable"}
        </button>
      </div>
    </article>
  `;
}

function renderFavorites() {
  const list = products.filter(product => favorites.has(product.id));
  document.getElementById("favorite-products").innerHTML = list.length
    ? list.map(productCard).join("")
    : `<div class="empty-state"><span aria-hidden="true">♡</span><h2>No favorites saved</h2><p>Tap the heart on a food item to save it here.</p><button class="orange-button" type="button" data-page="menu">Explore menu</button></div>`;
  const favoriteStoreList = stores.filter(store => favoriteStores.has(store.restaurant_name));
  const storeHost = document.getElementById("favorite-stores");
  if (storeHost) {
    storeHost.innerHTML = favoriteStoreList.length
      ? favoriteStoreList.map(storeCard).join("")
      : `<div class="empty-state"><span aria-hidden="true">⌂</span><h2>No favorite stores</h2><p>Tap the heart on a store to save it here.</p></div>`;
  }
}

function isOrderHistory(order) {
  return ["Delivered", "Picked Up", "Cancelled"].includes(order.status)
    || order.delivery_status === "Delivered";
}

function orderCardMarkup(order, historyView, showClearAll = false) {
  const isPending = order.status === "Pending";
  const cancelBtn = !historyView && isPending
    ? `<button type="button" class="btn btn-outline-danger btn-sm" data-cancel-order="${Number(order.order_id)}" data-order-code="${escapeHtml(order.order_code)}">Cancel Order</button>`
    : "";
  const rateBtn = ["Delivered", "Picked Up"].includes(order.status)
    ? `<button type="button" class="btn btn-outline-warning btn-sm text-dark fw-bold" data-rate-store="${escapeHtml(order.restaurant_name || "Store")}">⭐ Rate Order</button>`
    : "";
  const trackLabel = historyView ? "View details" : "Track status";
  const trackBtn = `<button type="button" class="btn btn-warning btn-sm text-dark fw-bold" data-track-order="${Number(order.order_id)}">📍 ${trackLabel}</button>`;
  const statusLabel = orderRouteStatusLabel(order);
  const statusTone = ["Delivered", "Picked up"].includes(statusLabel)
    ? "is-success"
    : ["Cancelled", "Delivery failed"].includes(statusLabel) ? "is-alert" : "is-active";
  const itemCount = Math.max(0, Number(order.item_count) || 0);
  const details = `${itemCount} item${itemCount === 1 ? "" : "s"} · ${order.fulfillment_type || "Delivery"} · ${order.payment_method || "Payment pending"}`;
  const address = order.delivery_address || "Address unavailable";
  const storeMarkup = order.restaurant_name
    ? `<div class="customer-order-store">
        <span class="customer-order-store-icon" aria-hidden="true">⌂</span>
        ${Number(order.restaurant_count) > 1
          ? `<span class="customer-order-store-name">Stores: ${escapeHtml(order.restaurant_name)}</span>`
          : `<button type="button" class="customer-order-store-name" data-open-store-detail="${escapeHtml(order.restaurant_name)}">${escapeHtml(order.restaurant_name)} <span aria-hidden="true">›</span></button>`}
      </div>`
    : "";
  const clearAllButton = showClearAll
    ? `<button type="button" class="customer-order-clear-button" data-clear-order-history aria-label="Clear all order history">Clear All</button>`
    : "";

  return `<article class="order-card customer-order-card">
    <header class="customer-order-header">
      <div class="customer-order-identity">
        <h3 class="customer-order-code">Order code ${escapeHtml(order.order_code)}</h3>
        <p class="customer-order-placed">Placed on ${escapeHtml(formatOrderTimestamp(order.order_date))}</p>
      </div>
      ${clearAllButton}
    </header>
    <div class="customer-order-location">
      <span class="customer-order-location-pin" aria-hidden="true">📍</span>
      <div class="customer-order-location-copy">
        <span class="customer-order-status ${statusTone}">${escapeHtml(statusLabel)}</span>
        <strong class="customer-order-address">${escapeHtml(address)}</strong>
      </div>
    </div>
    ${orderStatusTracker(order)}
    <div class="customer-order-extras">
      ${storeMarkup}
      <span class="customer-order-meta-item">${escapeHtml(details)}</span>
      ${order.item_summary ? `<p class="order-item-summary">${escapeHtml(order.item_summary)}</p>` : ""}
    </div>
    <footer class="customer-order-footer">
      <div class="customer-order-total"><span>Total amount</span><strong>${peso(order.total_amount)}</strong></div>
      <div class="customer-order-actions">${cancelBtn}${rateBtn}${trackBtn}</div>
    </footer>
  </article>`;
}

function setOrdersView(view) {
  ordersView = view === "history" ? "history" : "active";
  const host = document.getElementById("orders-list");
  if (!host) return;
  host.querySelectorAll("[data-order-view]").forEach(button => {
    button.setAttribute("aria-pressed", String(button.dataset.orderView === ordersView));
  });
  host.querySelectorAll("[data-order-panel]").forEach(panel => {
    panel.hidden = panel.dataset.orderPanel !== ordersView;
  });
}

async function renderOrders() {
  const host = document.getElementById("orders-list");
  host.innerHTML = `<p class="muted" role="status">Loading your orders…</p>`;
  try {
    const data = await requestJson("store_api.php?action=orders");
    const allOrders = Array.isArray(data.orders) ? data.orders : [];
    const orders = allOrders.filter(order => Number(order.history_hidden) !== 1);
    const activeOrders = orders.filter(order => !isOrderHistory(order));
    const historyOrders = orders.filter(isOrderHistory);
    const activeContent = activeOrders.length
      ? activeOrders.map(order => orderCardMarkup(order, false)).join("")
      : `<div class="empty-state"><span aria-hidden="true">🛵</span><h2>No orders in progress</h2><p>New and active orders will appear here.</p><button class="orange-button" type="button" data-page="menu">Browse the menu</button></div>`;
    const historyContent = historyOrders.length
      ? historyOrders.map((order, index) => orderCardMarkup(order, true, index === 0)).join("")
      : `<div class="empty-state"><span aria-hidden="true">🧾</span><h2>No order history yet</h2><p>Completed and cancelled orders will be saved here.</p><button class="orange-button" type="button" data-page="menu">Order something tasty</button></div>`;
    host.innerHTML = `<div class="order-history-tabs" role="group" aria-label="Choose order list">
        <button type="button" class="order-history-tab" data-order-view="active" aria-pressed="true">In progress <span>${activeOrders.length}</span></button>
        <button type="button" class="order-history-tab" data-order-view="history" aria-pressed="false">Order history <span>${historyOrders.length}</span></button>
      </div>
      <section class="order-view-panel" data-order-panel="active" aria-label="Orders in progress">${activeContent}</section>
      <section class="order-view-panel" data-order-panel="history" aria-label="Past orders" hidden>${historyContent}</section>`;
    setOrdersView(ordersView);
    const complaintHost = document.getElementById("complaints-list");
    try {
      const complaintData = await requestJson("store_api.php?action=complaints");
      complaintHost.innerHTML = `<section class="checkout-form-card support-contact-card">
        <header class="support-contact-heading"><div><p class="eyebrow">WE'RE HERE TO HELP</p><h2>Contact support</h2><p class="support-contact-intro">Tell us what happened and our team will follow up.</p></div><span class="support-contact-icon" aria-hidden="true">✉</span></header>
        <form id="complaint-form" class="support-contact-form"><label class="support-field">Related order (optional)<select name="order_id"><option value="">General issue</option>${allOrders.map(order => `<option value="${Number(order.order_id)}">${escapeHtml(order.order_code)}</option>`).join("")}</select></label>
          <label class="support-field">Issue type<select name="issue_type" required><option value="" disabled selected>Choose a support topic</option><option>Order status or tracking</option><option>Late delivery</option><option>Missing or incorrect items</option><option>Food quality</option><option>Payment or refund</option><option>Cancel or change order</option><option>Account or app problem</option><option>Other</option></select></label>
          <label class="support-field">Subject (optional)<input name="subject_detail" maxlength="90" placeholder="Add a short title"></label>
          <label class="support-field support-field-full">What happened?<textarea name="message" maxlength="5000" rows="4" required></textarea></label>
          <button class="orange-button" type="submit">Send to support</button></form></section>
        <section class="support-requests"><h2 class="section-title">Support requests</h2>
        ${(complaintData.complaints || []).map(complaint => `<article class="order-card support-request-card"><div><h3>${escapeHtml(complaint.subject)}</h3><p>${complaint.order_code ? `Order code ${escapeHtml(complaint.order_code)} · ` : ""}${escapeHtml(complaint.created_at)}</p>${complaint.admin_response ? `<p>Support response: ${escapeHtml(complaint.admin_response)}</p>` : ""}</div><span class="status">${escapeHtml(complaint.status)}</span></article>`).join("") || `<p class="muted">No support requests yet.</p>`}</section>`;
    } catch (error) {
      if (error.status === 401 && error.loginUrl) window.location.assign(error.loginUrl);
      else complaintHost.innerHTML = `<p class="message" role="alert">${escapeHtml(error.message)}</p>`;
    }
  } catch (error) {
    host.innerHTML = `<p class="message" role="alert">${escapeHtml(error.message)}</p>`;
  }
}

let checkoutPinAddress = "";

function resetCheckoutDeliveryPin(message = "No GPS pin set. GPS pins must be inside Lianga, Surigao del Sur; written addresses are not geocoded.") {
  const latitude = document.getElementById("checkout-customer-latitude");
  const longitude = document.getElementById("checkout-customer-longitude");
  const setButton = document.getElementById("checkout-pin-set");
  const clearButton = document.getElementById("checkout-pin-clear");
  const status = document.getElementById("checkout-pin-status");
  if (!latitude || !longitude || !setButton || !clearButton || !status) return;

  latitude.value = "";
  longitude.value = "";
  checkoutPinAddress = "";
  setButton.disabled = false;
  setButton.textContent = "Use my current location";
  clearButton.hidden = true;
  status.textContent = message;
  status.classList.remove("is-error");
}

function setCheckoutDeliveryPin() {
  const address = document.getElementById("checkout-address");
  const latitude = document.getElementById("checkout-customer-latitude");
  const longitude = document.getElementById("checkout-customer-longitude");
  const setButton = document.getElementById("checkout-pin-set");
  const clearButton = document.getElementById("checkout-pin-clear");
  const status = document.getElementById("checkout-pin-status");
  if (!address || !latitude || !longitude || !setButton || !clearButton || !status) return;

  if (!window.isSecureContext || !navigator.geolocation) {
    status.textContent = "GPS requires a secure connection and a location-capable browser. You can still place the order using your written address.";
    status.classList.add("is-error");
    return;
  }

  setButton.disabled = true;
  status.textContent = "Requesting your device location. Allow access in your browser when prompted.";
  status.classList.remove("is-error");
  navigator.geolocation.getCurrentPosition(async position => {
    const pinLatitude = position.coords.latitude;
    const pinLongitude = position.coords.longitude;
    if (!Number.isFinite(pinLatitude) || !Number.isFinite(pinLongitude)
      || pinLatitude < -90 || pinLatitude > 90
      || pinLongitude < -180 || pinLongitude > 180) {
      setButton.disabled = false;
      status.textContent = "The device returned an invalid location. Try again or use your written address.";
      status.classList.add("is-error");
      return;
    }
    let pinInsideLianga = false;
    try {
      pinInsideLianga = Boolean(window.Eat2GoLiangaArea)
        && await window.Eat2GoLiangaArea.containsPoint(pinLatitude, pinLongitude);
    } catch (error) {
      setButton.disabled = false;
      status.textContent = "The Lianga boundary could not be verified. Reload the page and try again.";
      status.classList.add("is-error");
      return;
    }
    if (!pinInsideLianga) {
      setButton.disabled = false;
      status.textContent = "The delivery GPS pin must be inside Lianga, Surigao del Sur. You can still use a Lianga written address.";
      status.classList.add("is-error");
      return;
    }

    latitude.value = pinLatitude.toFixed(7);
    longitude.value = pinLongitude.toFixed(7);
    checkoutPinAddress = address.value.trim();
    setButton.disabled = false;
    setButton.textContent = "Update my pin";
    clearButton.hidden = false;
    const accuracy = Number.isFinite(position.coords.accuracy)
      ? ` GPS accuracy: about ${Math.round(position.coords.accuracy)} m.`
      : "";
    status.textContent = `Delivery pin set at ${pinLatitude.toFixed(5)}, ${pinLongitude.toFixed(5)}.${accuracy} It will be shared with the assigned rider.`;
  }, error => {
    setButton.disabled = false;
    if (error && error.code === 1) {
      status.textContent = "Location permission was denied. Allow location access in browser settings or continue with your written address.";
    } else if (error && error.code === 3) {
      status.textContent = "The location request timed out. Check device location services and try again.";
    } else {
      status.textContent = "Could not read your location. Check device location services and try again.";
    }
    status.classList.add("is-error");
  }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
}

document.getElementById("checkout-pin-set")?.addEventListener("click", setCheckoutDeliveryPin);
document.getElementById("checkout-pin-clear")?.addEventListener("click", () => resetCheckoutDeliveryPin());
document.getElementById("checkout-address")?.addEventListener("input", () => {
  const latitude = document.getElementById("checkout-customer-latitude");
  const longitude = document.getElementById("checkout-customer-longitude");
  if (latitude?.value || longitude?.value) {
    resetCheckoutDeliveryPin("Delivery address changed. Set the GPS pin again if it still matches this address.");
  }
});

async function loadCheckout() {
  renderCheckoutSummary();
  try {
    const data = await requestJson("customer_profile.php", { headers: { "Accept": "application/json" } });
    customerProfileCsrf = data.csrf_token || csrfToken;
    document.getElementById("checkout-name").value = data.full_name || "";
    document.getElementById("checkout-phone").value = data.phone || "";
    document.getElementById("checkout-address").value = data.address || "";
  } catch (error) {
    if (error.status === 401) window.location.assign("login.php?role=Customer");
    else notify(error.message);
  }
}

function renderCheckoutSummary() {
  const pickup = document.querySelector('input[name="fulfillment_type"]:checked')?.value === "Pickup";
  const fulfillment = pickup ? "Pickup" : "Delivery";
  const summary = cartSummary(fulfillment);
  const count = summary.item_count;
  document.getElementById("checkout-summary").innerHTML = `<h2>Order summary</h2>
    <p class="cart-store-destination"><strong>Order from:</strong> ${escapeHtml(cartStoreName() || "Store not identified")}${summary.store_count > 1 ? " (separate orders)" : ""}</p>
    <p class="cart-summary-count">${count} ${count === 1 ? "item" : "items"} · ${summary.product_count} different ${summary.product_count === 1 ? "product" : "products"}</p>
    ${cartStoreBreakdownMarkup(fulfillment)}
    <div class="summary-line"><span>Subtotal</span><strong>${centsToPeso(summary.subtotal_cents)}</strong></div>
    <div class="summary-line"><span>${pickup ? "Pickup" : summary.store_count > 1 ? "Delivery fees (per store)" : "Delivery fee"}</span><strong>${summary.delivery_fee_cents ? centsToPeso(summary.delivery_fee_cents) : "FREE"}</strong></div>
    <div class="summary-line"><span>${appliedVoucherCode ? `Discount (${escapeHtml(appliedVoucherCode)})` : "Voucher discount"}</span><strong>−${centsToPeso(summary.discount_cents)}</strong></div>
    <div class="summary-line summary-total"><strong>Total</strong><strong>${centsToPeso(summary.total_cents)}</strong></div>
    <div class="checkout-voucher">
      <label class="checkout-voucher-label" for="voucher-input">Have a voucher?</label>
      <div class="checkout-voucher-controls">
        <input id="voucher-input" type="text" inputmode="text" autocomplete="off" aria-describedby="voucher-feedback" placeholder="Enter code" value="${escapeHtml(appliedVoucherCode)}">
        <button type="button" id="apply-voucher-btn">Apply</button>
      </div>
      <p class="checkout-voucher-feedback${appliedVoucherCode ? " is-applied" : ""}" id="voucher-feedback" aria-live="polite">${appliedVoucherCode ? `${escapeHtml(appliedVoucherCode)} applied: 10% off your food subtotal.` : "Use CALYXX10 for 10% off your food subtotal."}</p>
    </div>
    ${cartCanCheckout() ? "" : `<p class="cart-stock-warning" role="alert">${escapeHtml(cartCheckoutWarning())}</p>`}
    <button class="orange-button" type="button" data-page="place-order" ${!cartCanCheckout() ? "disabled" : ""}>Place order <span aria-hidden="true">→</span></button>`;

  const voucherInput = document.getElementById("voucher-input");
  document.getElementById("apply-voucher-btn")?.addEventListener("click", applyCheckoutVoucher);
  voucherInput?.addEventListener("keydown", event => {
    if (event.key === "Enter") {
      event.preventDefault();
      applyCheckoutVoucher();
    }
  });
}

function applyCheckoutVoucher() {
  const input = document.getElementById("voucher-input");
  const feedback = document.getElementById("voucher-feedback");
  if (!input || !feedback) return;

  const code = input.value.trim().toUpperCase();
  input.removeAttribute("aria-invalid");
  feedback.classList.remove("is-error");

  if (code === checkoutVoucherCode) {
    appliedVoucherCode = code;
    renderCheckoutSummary();
    notify("Voucher CALYXX10 applied: 10% off your food subtotal.");
    return;
  }

  if (code === "") {
    const wasApplied = Boolean(appliedVoucherCode);
    appliedVoucherCode = "";
    renderCheckoutSummary();
    if (wasApplied) notify("Voucher removed.");
    return;
  }

  appliedVoucherCode = "";
  renderCheckoutSummary();
  const refreshedInput = document.getElementById("voucher-input");
  const refreshedFeedback = document.getElementById("voucher-feedback");
  refreshedInput.value = code;
  refreshedInput.setAttribute("aria-invalid", "true");
  refreshedFeedback.textContent = "That code is not valid. Try CALYXX10.";
  refreshedFeedback.classList.add("is-error");
  notify("Invalid voucher code. Try CALYXX10.");
}

function updateCheckoutFulfillment() {
  const pickup = document.querySelector('input[name="fulfillment_type"]:checked')?.value === "Pickup";
  const address = document.getElementById("checkout-address");
  document.getElementById("checkout-delivery-pin").hidden = pickup;
  address.required = !pickup;
  address.disabled = pickup;
  document.getElementById("checkout-description").textContent = pickup
    ? "Confirm your pickup details."
    : "Confirm your delivery details.";
  document.getElementById("cash-payment-method").value = pickup ? "Cash on Pickup" : "Cash on Delivery";
  document.getElementById("cash-payment-title").textContent = pickup ? "Cash at pickup" : "Cash on delivery";
  document.getElementById("cash-payment-help").textContent = pickup ? "Pay when you collect your order" : "Pay when your order arrives";
  renderCheckoutSummary();
}

document.querySelectorAll('input[name="fulfillment_type"]').forEach(input => {
  input.addEventListener("change", updateCheckoutFulfillment);
});

async function loadCustomerInfo() {
  const message = document.getElementById("profile-message");
  if (!message) return;
  message.textContent = "Loading customer information…";
  message.classList.remove("error");
  try {
    const data = await requestJson("customer_profile.php", { headers: { "Accept": "application/json" } });
    customerProfileCsrf = data.csrf_token || csrfToken;
    document.getElementById("customer-full-name").value = data.full_name || "";
    document.getElementById("customer-email").value = data.email || "";
    document.getElementById("customer-phone").value = data.phone || "";
    document.getElementById("customer-address").value = data.address || "";
    document.getElementById("profile-display-name").textContent = data.full_name || "Customer information";
    renderProfilePicture(data.profile_picture || "", data.full_name || "E");
    message.textContent = "Your saved information is loaded.";
  } catch (error) {
    message.textContent = error.message || "Could not load customer information.";
    message.classList.add("error");
  }
}

function renderProfilePicture(path, fullName) {
  const avatar = document.getElementById("profile-avatar");
  if (!avatar) return;
  avatar.replaceChildren();
  if (path) {
    const image = document.createElement("img");
    image.src = path;
    image.alt = "Customer profile picture";
    image.className = "profile-avatar-image";
    image.onerror = () => { avatar.textContent = (fullName || "E").trim().charAt(0).toUpperCase(); };
    avatar.appendChild(image);
  } else {
    avatar.textContent = (fullName || "E").trim().charAt(0).toUpperCase();
  }
}

document.addEventListener("click", event => {
  const target = event.target;
  if (!(target instanceof Element)) return;
  if (!target.closest("#product-sort-control")) closeProductSortMenu(false);
  if (!target.closest("#notification-center")) setNotificationPanelOpen(false);
  if (target.closest("[data-notifications]")) {
    const button = document.getElementById("notification-button");
    const opening = button?.getAttribute("aria-expanded") !== "true";
    setNotificationPanelOpen(opening);
    if (opening) refreshNotifications();
    return;
  }
  if (target.closest("[data-notifications-close]")) {
    setNotificationPanelOpen(false, true);
    return;
  }
  if (target.closest("[data-notification-read]")) {
    markNotificationsRead().catch(error => notify(error.message));
    return;
  }
  if (target.closest("[data-notification-clear-all]")) {
    clearAllNotifications().catch(error => notify(error.message));
    return;
  }
  const welcomeNotificationAction = target.closest("[data-notification-menu]");
  if (welcomeNotificationAction) {
    markNotificationsRead(Number(welcomeNotificationAction.dataset.notificationMenu))
      .catch(error => notify(error.message));
    setNotificationPanelOpen(false);
    setPage("menu");
    return;
  }
  const orderNotificationAction = target.closest("[data-notification-order]");
  if (orderNotificationAction) {
    markNotificationsRead(Number(orderNotificationAction.dataset.notificationOrder))
      .catch(error => notify(error.message));
    setNotificationPanelOpen(false);
    setPage("orders");
    renderOrders();
    return;
  }

  const openStoreDetailBtn = target.closest("[data-open-store-detail]");
  if (openStoreDetailBtn) {
    openStoreDetail(openStoreDetailBtn.dataset.openStoreDetail);
    return;
  }
  const storeTabButton = target.closest("[data-store-tab]");
  if (storeTabButton) {
    showStoreDetailTab(storeTabButton.dataset.storeTab);
    return;
  }
  const storeMenuFilterButton = target.closest("[data-store-menu-filter]");
  if (storeMenuFilterButton) {
    setStoreMenuFilter(storeMenuFilterButton.dataset.storeMenuFilter);
    return;
  }
  if (target.closest("[data-review-close]") || target.id === "review-modal-backdrop") {
    closeReviewModal();
    return;
  }
  const reviewRatingButton = target.closest("[data-review-rating]");
  if (reviewRatingButton) {
    setReviewRating(reviewRatingButton.dataset.reviewRating);
    return;
  }
  if (target.closest("[data-submit-review]")) {
    submitReview();
    return;
  }
  if (target.closest("[data-review-refresh]")) {
    if (activeStoreDetail) loadStoreReviews(activeStoreDetail).catch(error => notify(error.message));
    return;
  }
  const rateStoreIdButton = target.closest("[data-rate-store-id]");
  if (rateStoreIdButton) {
    openReviewModal(rateStoreIdButton.dataset.rateStoreId);
    return;
  }
  const orderViewButton = target.closest("[data-order-view]");
  if (orderViewButton) {
    setOrdersView(orderViewButton.dataset.orderView);
    return;
  }
  if (target.closest("[data-clear-order-history]")) {
    clearOrderHistory();
    return;
  }
  const shareCustomerPinButton = target.closest("[data-share-customer-pin]");
  if (shareCustomerPinButton) {
    shareCustomerDeliveryPin(shareCustomerPinButton);
    return;
  }
  if (target.closest("[data-refresh-tracking]")) {
    refreshOrderTracking();
    return;
  }
  const trackOrderBtn = target.closest("[data-track-order]");
  if (trackOrderBtn) {
    openOrderTracking(trackOrderBtn.dataset.trackOrder);
    return;
  }
  const cancelOrderBtn = target.closest("[data-cancel-order]");
  if (cancelOrderBtn) {
    cancelCustomerOrder(cancelOrderBtn.dataset.cancelOrder, cancelOrderBtn.dataset.orderCode);
    return;
  }
  const rateStoreBtn = target.closest("[data-rate-store]");
  if (rateStoreBtn) {
    openReviewModal(rateStoreBtn.dataset.rateStore);
    return;
  }

  if (target.closest("[data-cart-toggle]")) {
    openCartDrawer();
    return;
  }
  if (target.closest("[data-cart-close]") || target.id === "cart-drawer-backdrop") {
    closeCartDrawer();
    return;
  }
  if (target.closest("[data-cart-clear]")) {
    clearCart();
    return;
  }
  const pageButton = target.closest("[data-page]");
  if (pageButton) {
    event.preventDefault();
    if (pageButton.dataset.page === "place-order") {
      document.getElementById("checkout-form").requestSubmit();
      return;
    }
    setPage(pageButton.dataset.page);
    return;
  }
  const addButton = target.closest("[data-add]");
  if (addButton) {
    addToCart(addButton.dataset.add, 1, false, addButton);
    return;
  }
  const detailAddButton = target.closest("[data-add-detail]");
  if (detailAddButton) {
    const input = document.getElementById("detail-quantity");
    const quantity = Number(input.value);
    if (!Number.isInteger(quantity) || quantity < 1 || quantity > 99) {
      notify("Choose a quantity between 1 and 99.");
      input.focus();
      return;
    }
    addToCart(detailAddButton.dataset.addDetail, quantity, true, detailAddButton);
    return;
  }
  const storeButton = target.closest("[data-store]");
  if (storeButton) {
    openStoreDetail(storeButton.dataset.store);
    return;
  }
  if (target.closest("[data-clear-store]")) {
    selectedStoreName = "";
    currentCategory = "All";
    renderCategories();
    renderProducts("menu-products", currentCategory, currentProductSearch);
    return;
  }
  const storeFilterButton = target.closest("[data-store-filter]");
  if (storeFilterButton) {
    selectedStoreFilter = storeFilterButton.dataset.storeFilter;
    document.querySelectorAll("[data-store-filter]").forEach(button => {
      const selected = button === storeFilterButton;
      button.classList.toggle("active", selected);
      button.setAttribute("aria-pressed", String(selected));
    });
    renderStores();
    return;
  }
  const promoButton = target.closest("[data-promo]");
  if (promoButton) {
    const carousel = document.getElementById("promo-carousel");
    const slide = carousel.children[Number(promoButton.dataset.promo)];
    if (slide) carousel.scrollTo({ left: slide.offsetLeft, behavior: "smooth" });
    return;
  }
  const favoriteButton = target.closest("[data-favorite]");
  if (favoriteButton) {
    toggleFavorite(favoriteButton.dataset.favorite, favoriteButton);
    return;
  }
  const favoriteStoreButton = target.closest("[data-favorite-store]");
  if (favoriteStoreButton) {
    toggleStoreFavorite(favoriteStoreButton.dataset.favoriteStore, favoriteStoreButton);
    return;
  }
  const detailButton = target.closest("[data-detail]");
  if (detailButton) {
    showDetail(detailButton.dataset.detail);
    return;
  }
  const quantityButton = target.closest("[data-cart-change]");
  if (quantityButton) {
    changeQuantity(quantityButton.dataset.cartChange, Number(quantityButton.dataset.change));
    return;
  }
  const removeButton = target.closest("[data-remove]");
  if (removeButton) {
    changeQuantity(removeButton.dataset.remove, -cart[removeButton.dataset.remove].quantity);
    return;
  }
  const categoryButton = target.closest("[data-category]");
  if (categoryButton) {
    currentCategory = categoryButton.dataset.category;
    renderCategories();
    renderProducts("home-products", currentCategory, currentProductSearch);
    renderProducts("menu-products", currentCategory, currentProductSearch);
    return;
  }
  if (target.closest("#retry-store")) loadStore();
});

document.addEventListener("keydown", event => {
  const ratingButton = event.target instanceof Element ? event.target.closest("[data-review-rating]") : null;
  if (ratingButton && ["ArrowLeft", "ArrowRight", "Home", "End"].includes(event.key)) {
    event.preventDefault();
    const currentRating = Number(ratingButton.dataset.reviewRating);
    const nextRating = event.key === "Home" ? 1
      : event.key === "End" ? 5
        : event.key === "ArrowRight" ? Math.min(5, currentRating + 1)
          : Math.max(1, currentRating - 1);
    setReviewRating(nextRating);
    document.querySelector(`[data-review-rating="${nextRating}"]`)?.focus();
    return;
  }
  if (event.key === "Escape" && document.getElementById("review-modal-wrap")) closeReviewModal();
});

const productSortSelect = document.getElementById("product-sort");
const productSortTrigger = document.getElementById("product-sort-trigger");
const productSortMenu = document.getElementById("product-sort-options");
const productSortValue = document.getElementById("product-sort-value");
const productSortOptions = Array.from(productSortMenu.querySelectorAll("[data-sort-option]"));
let activeProductSortIndex = 0;

function syncProductSortControl() {
  const selected = productSortOptions.find(option => option.dataset.sortOption === productSortSelect.value);
  if (!selected) throw new Error(`Unknown product sort value: ${productSortSelect.value}`);
  productSortValue.textContent = selected.textContent.trim();
  productSortOptions.forEach(option => {
    option.setAttribute("aria-selected", String(option === selected));
    option.classList.toggle("is-selected", option === selected);
  });
  activeProductSortIndex = productSortOptions.indexOf(selected);
}

function setActiveProductSort(index) {
  activeProductSortIndex = (index + productSortOptions.length) % productSortOptions.length;
  const activeOption = productSortOptions[activeProductSortIndex];
  productSortOptions.forEach(option => option.classList.toggle("is-active", option === activeOption));
  productSortTrigger.setAttribute("aria-activedescendant", activeOption.id);
  activeOption.scrollIntoView({ block: "nearest" });
}

function openProductSortMenu(index = activeProductSortIndex) {
  productSortMenu.hidden = false;
  productSortTrigger.setAttribute("aria-expanded", "true");
  setActiveProductSort(index);
}

function closeProductSortMenu(restoreFocus = false) {
  if (productSortMenu.hidden) return;
  productSortMenu.hidden = true;
  productSortTrigger.setAttribute("aria-expanded", "false");
  productSortTrigger.removeAttribute("aria-activedescendant");
  productSortOptions.forEach(option => option.classList.remove("is-active"));
  if (restoreFocus) productSortTrigger.focus();
}

function chooseProductSort(option) {
  productSortSelect.value = option.dataset.sortOption;
  productSortSelect.dispatchEvent(new Event("change", { bubbles: true }));
  closeProductSortMenu(true);
}

syncProductSortControl();
productSortOptions.forEach((option, index) => {
  option.addEventListener("pointerenter", () => setActiveProductSort(index));
  option.addEventListener("click", () => chooseProductSort(option));
});
productSortTrigger.addEventListener("click", () => {
  if (productSortMenu.hidden) openProductSortMenu();
  else closeProductSortMenu();
});
productSortTrigger.addEventListener("keydown", event => {
  const selectedIndex = productSortOptions.findIndex(option => option.dataset.sortOption === productSortSelect.value);
  switch (event.key) {
    case "ArrowDown":
      event.preventDefault();
      openProductSortMenu(productSortMenu.hidden ? selectedIndex : activeProductSortIndex + 1);
      break;
    case "ArrowUp":
      event.preventDefault();
      openProductSortMenu(productSortMenu.hidden ? selectedIndex : activeProductSortIndex - 1);
      break;
    case "Home":
      event.preventDefault();
      openProductSortMenu(0);
      break;
    case "End":
      event.preventDefault();
      openProductSortMenu(productSortOptions.length - 1);
      break;
    case "Enter":
    case " ":
      event.preventDefault();
      if (productSortMenu.hidden) openProductSortMenu();
      else chooseProductSort(productSortOptions[activeProductSortIndex]);
      break;
    case "Escape":
      if (!productSortMenu.hidden) {
        event.preventDefault();
        closeProductSortMenu();
      }
      break;
    case "Tab":
      closeProductSortMenu();
      break;
  }
});
productSortSelect.addEventListener("change", () => {
  syncProductSortControl();
  renderProducts("menu-products", currentCategory, currentProductSearch);
});
document.getElementById("global-search").addEventListener("input", event => {
  currentProductSearch = event.currentTarget.value;
  renderProducts("home-products", currentCategory, currentProductSearch);
  renderProducts("menu-products", currentCategory, currentProductSearch);
  if (currentPage === "stores") renderStores();
});
document.getElementById("promo-carousel").addEventListener("scroll", event => {
  const carousel = event.currentTarget;
  const activeIndex = carousel.clientWidth ? Math.round(carousel.scrollLeft / carousel.clientWidth) : 0;
  document.querySelectorAll("[data-promo]").forEach((button, index) => {
    const active = index === activeIndex;
    button.classList.toggle("active", active);
    button.setAttribute("aria-pressed", String(active));
  });
}, { passive: true });
const promoCarousel = document.getElementById("promo-carousel");
const promoReducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");
const promoToggle = document.getElementById("promo-toggle");
let promoPaused = promoReducedMotion.matches;
function updatePromoToggle() {
  if (!promoToggle) return;
  promoToggle.textContent = promoPaused ? "▶" : "❚❚";
  promoToggle.setAttribute("aria-label", promoPaused ? "Start automatic promotions" : "Pause automatic promotions");
  promoToggle.setAttribute("aria-pressed", String(!promoPaused));
}
let promoInterval = null;
function startPromoLoop() {
  if (promoInterval) clearInterval(promoInterval);
  promoInterval = setInterval(() => {
    if (promoPaused || !promoCarousel || document.hidden) return;
    const currentSlide = promoCarousel.clientWidth ? Math.round(promoCarousel.scrollLeft / promoCarousel.clientWidth) : 0;
    const nextSlide = (currentSlide + 1) % 3;
    const slide = promoCarousel.children[nextSlide];
    if (slide) promoCarousel.scrollTo({ left: slide.offsetLeft, behavior: "smooth" });
  }, 4500);
}
promoToggle?.addEventListener("click", () => {
  promoPaused = !promoPaused;
  updatePromoToggle();
});
updatePromoToggle();
startPromoLoop();

document.getElementById("mobile-menu")?.addEventListener("click", () => {
  document.querySelector(".sidebar")?.classList.toggle("open");
});

function showOrderSuccessModal(orderResult = {}) {
  const backdrop = document.getElementById("order-success-backdrop");
  if (!backdrop) return;
  const orderCount = Array.isArray(orderResult.orders)
    ? orderResult.orders.length
    : Number(orderResult.store_count) || 1;
  const multipleOrders = orderCount > 1;
  const eyebrow = document.getElementById("order-success-eyebrow");
  if (eyebrow) eyebrow.textContent = multipleOrders ? "ORDERS CONFIRMED" : "ORDER CONFIRMED";
  const title = document.getElementById("order-success-title");
  if (title) title.textContent = multipleOrders ? "Orders placed successfully!" : "Order placed successfully!";
  const copy = document.getElementById("order-success-message");
  if (copy) {
    copy.textContent = orderResult.message
      || (multipleOrders ? "Your orders are being prepared by their stores." : "Your order is now being prepared.");
  }
  const actionLabel = document.getElementById("order-success-action-label");
  if (actionLabel) actionLabel.textContent = multipleOrders ? "View my orders" : "View my order";
  backdrop.hidden = false;
  document.body.classList.add("order-success-open");

  document.getElementById("order-success-action")?.focus();
  const closeModal = () => {
    backdrop.hidden = true;
    document.body.classList.remove("order-success-open");
    setPage("orders");
  };
  document.getElementById("order-success-action")?.addEventListener("click", closeModal, { once: true });
  backdrop.addEventListener("click", event => {
    if (event.target === backdrop) closeModal();
  }, { once: true });
  document.addEventListener("keydown", function escapeSuccess(event) {
    if (event.key === "Escape") {
      closeModal();
      document.removeEventListener("keydown", escapeSuccess);
    }
  });
}

document.getElementById("checkout-form").addEventListener("submit", async event => {
  event.preventDefault();
  const form = event.currentTarget;
  if (!form.reportValidity()) return;
  const button = form.querySelector('[data-page="place-order"]');
  if (!cartCount() || !button) {
    notify("Add an item to your cart before placing an order.");
    return;
  }
  const checkoutAddress = document.getElementById("checkout-address");
  const checkoutLatitude = document.getElementById("checkout-customer-latitude");
  const checkoutLongitude = document.getElementById("checkout-customer-longitude");
  if ((checkoutLatitude.value || checkoutLongitude.value)
    && checkoutPinAddress !== checkoutAddress.value.trim()) {
    resetCheckoutDeliveryPin("Delivery address changed. Set the GPS pin again if it still matches this address.");
  }
  button.disabled = true;
  try {
    const formData = new FormData(form);
    const result = await apiPost({
      action: "checkout",
      name: formData.get("name"),
      phone: formData.get("phone"),
      address: formData.get("address"),
      customer_latitude: formData.get("fulfillment_type") === "Delivery" ? formData.get("customer_latitude") : "",
      customer_longitude: formData.get("fulfillment_type") === "Delivery" ? formData.get("customer_longitude") : "",
      payment: formData.get("payment"),
      fulfillment_type: formData.get("fulfillment_type"),
      voucher_code: appliedVoucherCode
    });
    appliedVoucherCode = "";
    updateCart([]);
    form.reset();
    resetCheckoutDeliveryPin();
    updateCheckoutFulfillment();
    showOrderSuccessModal(result);
  } catch (error) {
    if (error.status === 401 && error.loginUrl) window.location.assign(error.loginUrl);
    else notify(error.message);
  } finally {
    if (button) button.disabled = false;
  }
});

document.addEventListener("submit", async event => {
  const form = event.target;
  if (!(form instanceof HTMLFormElement) || form.id !== "complaint-form") return;
  event.preventDefault();
  const formData = new FormData(form);
  const issueType = String(formData.get("issue_type") || "").trim();
  const subjectDetail = String(formData.get("subject_detail") || "").trim();
  try {
    const result = await apiPost({
      action: "complaint",
      order_id: formData.get("order_id") || null,
      subject: subjectDetail ? `${issueType}: ${subjectDetail}` : issueType,
      message: formData.get("message")
    });
    notify(result.message || "Support request submitted.");
    form.reset();
    await renderOrders();
  } catch (error) {
    if (error.status === 401 && error.loginUrl) window.location.assign(error.loginUrl);
    else notify(error.message);
  }
});

const profilePictureInput = document.getElementById("customer-profile-picture");
profilePictureInput?.addEventListener("change", async () => {
  const file = profilePictureInput.files?.[0];
  if (!file) return;
  const message = document.getElementById("profile-message");
  if (file.size > 2 * 1024 * 1024) {
    message.textContent = "Choose an image smaller than 2 MB.";
    message.classList.add("error");
    profilePictureInput.value = "";
    return;
  }
  const formData = new FormData();
  formData.append("profile_picture", file);
  formData.append("csrf_token", customerProfileCsrf);
  message.classList.remove("error");
  message.textContent = "Uploading profile picture…";
  try {
    const response = await fetch("customer_profile_picture.php", {
      method: "POST", credentials: "same-origin", body: formData, headers: { "Accept": "application/json" }
    });

    const data = await response.json();
    if (!response.ok) throw new Error(data.message || "Could not upload profile picture.");
    renderProfilePicture(data.profile_picture || "", document.getElementById("customer-full-name").value || "E");
    message.textContent = "Profile picture updated successfully.";
    notify("Profile picture updated");
  } catch (error) {
    message.textContent = error.message || "Could not upload profile picture.";
    message.classList.add("error");
  } finally {
    profilePictureInput.value = "";
  }
});

document.getElementById("setting-theme")?.addEventListener("change", saveDisplaySettings);
document.getElementById("setting-reduced-motion")?.addEventListener("change", saveDisplaySettings);
document.getElementById("setting-compact-menu")?.addEventListener("change", saveDisplaySettings);
document.getElementById("theme-toggle")?.addEventListener("click", () => {
  const theme = document.getElementById("setting-theme");
  theme.value = displaySettings.theme === "dark" ? "light" : "dark";
  saveDisplaySettings();
});
document.body.classList.toggle("eat2go-dark-mode", displaySettings.theme === "dark");
document.body.classList.toggle("eat2go-reduced-motion", displaySettings.reducedMotion);
document.body.classList.toggle("eat2go-compact-menu", displaySettings.compactMenu);
syncThemeToggle();

document.addEventListener("wheel", event => {
  const scrollable = event.target.closest(".category-grid, .filter-row, .store-filter-row");
  if (scrollable && event.deltaY !== 0) {
    event.preventDefault();
    scrollable.scrollLeft += event.deltaY;
  }
}, { passive: false });

document.getElementById("customer-info-form").addEventListener("submit", async event => {
  event.preventDefault();
  const message = document.getElementById("profile-message");
  const button = document.getElementById("save-customer-info");
  message.classList.remove("error");
  message.textContent = "Saving your information…";
  button.disabled = true;
  const payload = {
    csrf_token: customerProfileCsrf,
    full_name: document.getElementById("customer-full-name").value.trim(),
    email: document.getElementById("customer-email").value.trim(),
    phone: document.getElementById("customer-phone").value.trim(),
    address: document.getElementById("customer-address").value.trim()
  };
  try {
    const response = await fetch("customer_profile.php", {
      method: "POST", credentials: "same-origin",
      headers: { "Content-Type": "application/json", "Accept": "application/json" },
      body: JSON.stringify(payload)
    });
    const data = await response.json();
    if (!response.ok) throw new Error(data.message || "Could not save your information.");
    customerProfileCsrf = data.csrf_token || customerProfileCsrf;
    document.getElementById("profile-display-name").textContent = data.full_name;
    renderProfilePicture(data.profile_picture || "", data.full_name || "E");
    setDeliveryAddress(payload.address);
    message.textContent = "Customer information saved successfully.";
    notify("Customer information saved");
  } catch (error) {
    message.textContent = error.message || "Could not save your information.";
    message.classList.add("error");
  } finally {
    button.disabled = false;
  }
});

window.addEventListener("eat2go:open-page", event => {
  const page = event.detail;
  if (["home", "menu", "stores", "cart", "checkout", "orders", "favorites", "profile", "settings", "store-detail", "tracking"].includes(page)) setPage(page);
});
window.addEventListener("eat2go:store-open", () => {
  const page = window.location.hash.slice(1);
  if (["home", "menu", "stores", "cart", "checkout", "orders", "favorites", "profile", "settings", "store-detail", "tracking"].includes(page)) setPage(page);
});
document.addEventListener("keydown", event => {
  if (event.key === "Escape") {
    closeCartDrawer();
    if (document.getElementById("notification-panel")?.hidden === false) {
      setNotificationPanelOpen(false, true);
    }
  }
});

function initLocationPicker() {
  const btn = document.getElementById("location-picker-btn");
  const modal = document.getElementById("location-modal");
  const backdrop = document.getElementById("location-modal-backdrop");
  const closeBtn = document.getElementById("close-location-modal");
  const saveBtn = document.getElementById("save-location-btn");
  const addressText = document.getElementById("current-delivery-address");

  if (!btn || !modal) return;

  const openModal = () => {
    modal.hidden = false;
    backdrop.hidden = false;
  };

  const closeModal = () => {
    modal.hidden = true;
    backdrop.hidden = true;
  };

  btn.addEventListener("click", openModal);
  closeBtn?.addEventListener("click", closeModal);
  backdrop?.addEventListener("click", closeModal);

  document.querySelectorAll("[data-select-address]").forEach(card => {
    card.addEventListener("click", () => {
      document.querySelectorAll("[data-select-address]").forEach(c => c.classList.remove("selected"));
      card.classList.add("selected");
      const chosen = card.dataset.selectAddress;
      if (addressText) addressText.innerHTML = `${escapeHtml(chosen)} <span aria-hidden="true">▾</span>`;
      localStorage.setItem("eat2go-address", chosen);
      closeModal();
      notify("Delivery location set to: " + chosen);
    });
  });

  saveBtn?.addEventListener("click", () => {
    const labelInput = document.getElementById("new-address-label");
    const fullInput = document.getElementById("new-address-full");
    const label = labelInput ? labelInput.value.trim() : "";
    const full = fullInput ? fullInput.value.trim() : "";
    if (!full) {
      notify("Please enter a full address.");
      return;
    }
    const chosen = label ? `${label} (${full})` : full;
    if (addressText) addressText.innerHTML = `${escapeHtml(chosen)} <span aria-hidden="true">▾</span>`;
    localStorage.setItem("eat2go-address", chosen);
    closeModal();
    notify("New address saved: " + chosen);
  });

  const saved = localStorage.getItem("eat2go-address");
  if (saved && addressText) {
    addressText.innerHTML = `${escapeHtml(saved)} <span aria-hidden="true">▾</span>`;
  }
}

initLocationPicker();
loadStore().then(refreshStoreStatuses);
window.setInterval(refreshStoreStatuses, 30000);
document.addEventListener("visibilitychange", () => {
  if (document.visibilityState === "visible") {
    refreshStoreStatuses();
    refreshNotifications();
    sendCustomerPresence();
  }
});
window.addEventListener("eat2go:store-open", sendCustomerPresence);
