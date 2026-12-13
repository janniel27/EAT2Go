<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$items = [];
$error = '';
try {
    $sql = "SELECT p.product_id,p.name,p.description,p.price,p.image,p.status,c.category_name,r.restaurant_name
            FROM product p
            JOIN category c ON c.category_id=p.category_id
            JOIN restaurant r ON r.restaurant_id=p.restaurant_id
            WHERE p.status='Available' AND r.status='Open' AND (r.admin_approved IS NULL OR r.admin_approved = 1)
            ORDER BY c.category_name,p.name";
    $items = db()->query($sql)->fetchAll();
} catch (Throwable $ex) {
    $error = 'The catalog could not load. Import database.sql in phpMyAdmin and refresh this page.';
}

$categories = array_values(array_unique(array_column($items, 'category_name')));
$categoryIcons = [
    'Meals' => '🍛',
    'Burgers' => '🍔',
    'Snacks' => '🍟',
    'Drinks' => '🥤',
    'Desserts' => '🍰',
];
$categoryPhotos = [
    'Meals' => 'https://images.unsplash.com/photo-1512621776951-a57141f2eefd?auto=format&fit=crop&w=900&q=85',
    'Burgers' => 'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=900&q=85',
    'Pizza' => 'https://images.unsplash.com/photo-1513104890138-7c749659a591?auto=format&fit=crop&w=900&q=85',
    'Pasta' => 'https://images.unsplash.com/photo-1473093295043-cdd812d0e601?auto=format&fit=crop&w=900&q=85',
    'Drinks' => 'https://images.unsplash.com/photo-1511920170033-f8396924c348?auto=format&fit=crop&w=900&q=85',
    'Beverages' => 'https://images.unsplash.com/photo-1511920170033-f8396924c348?auto=format&fit=crop&w=900&q=85',
    'Desserts' => 'https://images.unsplash.com/photo-1578985545062-69928b1d9587?auto=format&fit=crop&w=900&q=85',
    'Snacks' => 'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=900&q=85',
];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <meta name="theme-color" content="#FF8900">
  <title>Browse the menu — EAT2Go</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
  <link rel="stylesheet" href="auth.css">
  <link rel="stylesheet" href="catalog.css">
</head>
<body>
  <a class="skip-link" href="#main-content">Skip to main content</a>
  <header class="catalog-header">
    <a class="brand catalog-brand" href="index.html" aria-label="EAT2Go home">
      <img class="brand-logo" src="assets/eat2go-logo.png" alt="EAT2Go">
    </a>
    <nav class="catalog-nav" aria-label="Main navigation">
      <a class="home-link" href="index.html?launch=1#store-dashboard">Home</a>
      <a class="home-link" href="index.html?launch=1#cart">Cart <span id="catalog-cart-count" aria-live="polite">0</span></a>
      <a class="login-link" href="login.php?role=Customer">Log in</a>
    </nav>
  </header>

  <main class="catalog" id="main-content" tabindex="-1">
    <section class="catalog-hero" aria-labelledby="catalog-title">
      <div class="catalog-hero-copy">
        <p class="eyebrow">GOOD FOOD. GOOD MOOD.</p>
        <h1 id="catalog-title">Find your next<br><span>favorite bite.</span></h1>
        <p>Browse freshly prepared favorites from open EAT2Go restaurants in Lianga.</p>
        <a class="hero-link" href="#product-list">Explore all food <span aria-hidden="true">↓</span></a>
      </div>
      <div class="catalog-hero-art" aria-hidden="true">
        <span class="hero-spark">✦</span><span class="hero-food">🍔</span><span class="hero-side">🍟</span>
      </div>
    </section>

    <section class="menu-section" id="product-list" aria-labelledby="products-heading">
      <div class="menu-heading">
        <div>
          <p class="eyebrow">MADE FRESH FOR YOU</p>
          <h2 id="products-heading">Explore the menu</h2>
          <p class="menu-intro">Choose a favorite to get started. Prices are in Philippine pesos.</p>
        </div>
        <?php if ($items): ?>
          <label class="catalog-search">
            <span aria-hidden="true">⌕</span>
            <span class="visually-hidden">Search menu</span>
            <input id="product-search" type="search" placeholder="Search food..." autocomplete="off">
          </label>
        <?php endif; ?>
      </div>

      <?php if ($error !== ''): ?>
        <p class="catalog-message" role="alert"><?= e($error) ?></p>
      <?php elseif (!$items): ?>
        <div class="empty-catalog" role="status">
          <span aria-hidden="true">🍽️</span>
          <h3>No menu items yet</h3>
          <p>There are no available products from open restaurants right now. Please check back soon.</p>
        </div>
      <?php else: ?>
        <div class="category-filters" role="group" aria-label="Filter products by category">
          <button type="button" class="category-filter is-selected" data-filter="all" aria-pressed="true">All food</button>
          <?php foreach ($categories as $category): ?>
            <button type="button" class="category-filter" data-filter="<?= e(strtolower($category)) ?>" aria-pressed="false">
              <span aria-hidden="true"><?= e($categoryIcons[$category] ?? '🍽️') ?></span> <?= e($category) ?>
            </button>
          <?php endforeach; ?>
        </div>
        <p class="results-count" id="results-count" role="status" aria-live="polite"><?= count($items) ?> <?= count($items) === 1 ? 'product' : 'products' ?> available</p>
        <p class="store-feedback" id="store-feedback" role="status" aria-live="polite"></p>
        <div class="products" id="products-grid" aria-label="Available food products">
          <?php foreach ($items as $item): ?>
            <?php
              $category = (string)$item['category_name'];
              $image = trim((string)($item['image'] ?? ''));
              $description = trim((string)($item['description'] ?? ''));
              $searchText = strtolower(implode(' ', [$item['name'], $category, $item['restaurant_name'], $description]));
            ?>
            <article class="product-card" data-category="<?= e(strtolower($category)) ?>" data-search="<?= e($searchText) ?>">
              <div class="product-art">
                <?php if ($image !== ''): ?>
                  <img src="<?= e($image) ?>" alt="<?= e($item['name']) ?>" loading="lazy">
                <?php elseif (!empty($categoryPhotos[$category])): ?>
                  <img src="<?= e($categoryPhotos[$category]) ?>" alt="<?= e($item['name']) ?>" loading="lazy">
                <?php else: ?>
                  <span class="product-emoji" aria-hidden="true"><?= e($categoryIcons[$category] ?? '🍽️') ?></span>
                <?php endif; ?>
                <span class="product-category"><?= e($category) ?></span>
              </div>
              <div class="product-info">
                <h3><?= e($item['name']) ?></h3>
                <p class="product-description"><?= e($description !== '' ? $description : 'Freshly prepared and ready to enjoy.') ?></p>
                <p class="restaurant-name">From <?= e($item['restaurant_name']) ?></p>
                <div class="product-bottom">
                  <span class="price">₱<?= number_format((float)$item['price'], 2) ?></span>
                  <a class="add-to-cart" href="login.php?role=Customer" data-add-item="<?= (int)$item['product_id'] ?>" aria-label="Add <?= e($item['name']) ?> to your cart">
                    <span aria-hidden="true">+</span><span>Add to cart</span>
                  </a>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
        <p class="no-results" id="no-results" hidden>No products match your search. Try another name or category.</p>
      <?php endif; ?>
    </section>

    <footer class="catalog-footer">
      <span><strong>EAT2Go</strong> — Good food, good mood.</span>
      <a href="login.php?role=Customer">Log in to add items to your cart</a>
    </footer>
  </main>
  <script>
    (() => {
      const cards = [...document.querySelectorAll('.product-card')];
      if (!cards.length) return;
      const search = document.getElementById('product-search');
      const count = document.getElementById('results-count');
      const noResults = document.getElementById('no-results');
      const cartCount = document.getElementById('catalog-cart-count');
      let activeCategory = 'all';
      let csrfToken = '';

      const stateReady = fetch('store_api.php?action=state', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(response => response.json().then(data => ({ response, data })))
        .then(({ response, data }) => {
          if (!response.ok) throw new Error(data.message || 'Could not load cart status.');
          csrfToken = data.csrf_token || '';
          cartCount.textContent = (data.items || []).reduce((total, item) => total + Number(item.quantity), 0);
        })
        .catch(() => {
          document.querySelectorAll('[data-add-item]').forEach(link => { link.href = 'login.php?role=Customer'; });
        });

      function updateProducts() {
        const query = search.value.trim().toLowerCase();
        let visible = 0;
        cards.forEach((card) => {
          const matches = (activeCategory === 'all' || card.dataset.category === activeCategory)
            && card.dataset.search.includes(query);
          card.hidden = !matches;
          if (matches) visible += 1;
        });
        count.textContent = `${visible} ${visible === 1 ? 'product' : 'products'} available`;
        noResults.hidden = visible !== 0;
      }

      document.querySelectorAll('.category-filter').forEach((button) => {
        button.addEventListener('click', () => {
          activeCategory = button.dataset.filter;
          document.querySelectorAll('.category-filter').forEach((filter) => {
            const selected = filter === button;
            filter.classList.toggle('is-selected', selected);
            filter.setAttribute('aria-pressed', String(selected));
          });
          updateProducts();
        });
      });
      search.addEventListener('input', updateProducts);
      document.addEventListener('click', async event => {
        const button = event.target.closest('[data-add-item]');
        if (!button || button.hasAttribute('aria-busy')) return;
        event.preventDefault();
        button.setAttribute('aria-busy', 'true');
        button.setAttribute('aria-disabled', 'true');
        try {
          await stateReady;
          const response = await fetch('store_api.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ action: 'add', product_id: Number(button.dataset.addItem), quantity: 1, csrf_token: csrfToken })
          });
          const data = await response.json();
          if (response.status === 401 && data.login_url) {
            window.location.assign(data.login_url);
            return;
          }
          if (!response.ok) throw new Error(data.message || 'Could not add that item.');
          csrfToken = data.csrf_token || csrfToken;
          cartCount.textContent = data.items.reduce((total, item) => total + Number(item.quantity), 0);
          document.getElementById('store-feedback').textContent = data.message || 'Product successfully added to your cart!';
        } catch (error) {
          const feedback = document.getElementById('store-feedback');
          feedback.textContent = error.message || 'Could not add that item to your cart.';
          feedback.classList.add('is-error');
        } finally {
          button.removeAttribute('aria-busy');
          button.removeAttribute('aria-disabled');
        }
      });
    })();
  </script>
</body>
</html>
