<?php
require_once __DIR__ . '/includes/config.php';

$page_title = 'Better Products, Lower Prices';
$q = trim($_GET['q'] ?? '');
$category = trim($_GET['category'] ?? '');
$sort = trim($_GET['sort'] ?? 'featured');
$view = trim($_GET['view'] ?? '');
$minPriceRaw = trim($_GET['min_price'] ?? '');
$maxPriceRaw = trim($_GET['max_price'] ?? '');
$inStockOnly = ($_GET['in_stock'] ?? '') === '1';

$minPrice = ($minPriceRaw !== '' && is_numeric($minPriceRaw) && (float)$minPriceRaw >= 0) ? (float)$minPriceRaw : null;
$maxPrice = ($maxPriceRaw !== '' && is_numeric($maxPriceRaw) && (float)$maxPriceRaw >= 0) ? (float)$maxPriceRaw : null;

$isFiltered = ($q !== '' || $category !== '' || $view !== '' || $minPrice !== null || $maxPrice !== null || $inStockOnly || ($sort !== '' && $sort !== 'featured'));

// Fetch all approved products for default storefront curation
$allStmt = $pdo->prepare("
    SELECT p.*, u.full_name AS seller_name
    FROM products p
    JOIN users u ON u.id = p.seller_id
    WHERE p.status = 'approved'
    ORDER BY p.created_at DESC, p.id ASC
");
$allStmt->execute();
$allProducts = $allStmt->fetchAll();

// Build filtered query when searching, filtering, or viewing a section
$sql = "
    SELECT p.*, u.full_name AS seller_name
    FROM products p
    JOIN users u ON u.id = p.seller_id
    WHERE p.status = 'approved'
";
$params = [];

if ($q !== '') {
    $sql .= " AND (p.name LIKE ? OR p.category LIKE ? OR p.description LIKE ?)";
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($category !== '') {
    $catLower = strtolower($category);
    if ($catLower === 'mobiles') {
        $sql .= " AND (LOWER(p.category) = 'mobiles' OR p.name LIKE ? OR p.name LIKE ? OR p.name LIKE ? OR p.name LIKE ?)";
        $params[] = '%iPhone%';
        $params[] = '%Samsung%';
        $params[] = '%Galaxy%';
        $params[] = '%Phone%';
    } elseif ($catLower === 'laptops') {
        $sql .= " AND (LOWER(p.category) = 'laptops' OR p.name LIKE ? OR p.name LIKE ? OR p.name LIKE ? OR p.name LIKE ?)";
        $params[] = '%Laptop%';
        $params[] = '%MacBook%';
        $params[] = '%Notebook%';
        $params[] = '%Computer%';
    } elseif ($catLower === 'beauty') {
        $sql .= " AND LOWER(p.category) IN ('beauty', 'health & beauty', 'skin care', 'hair care', 'makeup')";
    } else {
        $sql .= " AND p.category = ?";
        $params[] = $category;
    }
}

if ($minPrice !== null) {
    $sql .= " AND p.price >= ?";
    $params[] = $minPrice;
}
if ($maxPrice !== null) {
    $sql .= " AND p.price <= ?";
    $params[] = $maxPrice;
}
if ($inStockOnly) {
    $sql .= " AND p.stock > 0";
}

switch ($sort) {
    case 'price_asc':
        $sql .= " ORDER BY p.price ASC, p.id DESC";
        break;
    case 'price_desc':
        $sql .= " ORDER BY p.price DESC, p.id DESC";
        break;
    case 'newest':
        $sql .= " ORDER BY p.created_at DESC, p.id DESC";
        break;
    default:
        $sql .= " ORDER BY p.created_at DESC, p.id ASC";
        break;
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Distinct DB categories for Filter Modal
$catStmt = $pdo->prepare("SELECT DISTINCT category FROM products WHERE status = 'approved' ORDER BY category ASC");
$catStmt->execute();
$dbCategories = $catStmt->fetchAll(PDO::FETCH_COLUMN);

/**
 * Deterministic storefront display metadata (discount %, compare price, rating, review label).
 *
 * @return array{discount: int, old_price: float, rating: string, reviews: string}
 */
function dosted_product_meta(array $product): array {
    $id = (int)$product['id'];
    $price = (float)$product['price'];
    $discounts = [60, 67, 50, 70, 45, 55, 40, 65];
    $ratings = ['4.8', '4.7', '4.6', '4.5', '4.9', '4.6', '4.8', '4.4'];
    $reviews = ['1.2k', '850', '620', '430', '940', '310', '520', '280'];

    $idx = abs($id - 1) % count($discounts);
    $discount = $discounts[$idx];
    $oldPrice = round($price / (1 - ($discount / 100)), 2);

    return [
        'discount'  => $discount,
        'old_price' => $oldPrice,
        'rating'    => $ratings[$idx],
        'reviews'   => $reviews[$idx],
    ];
}

// Curate Hot Deals (4 distinct products) and Best Sellers (5 distinct products)
$hotDeals = [];
$bestSellers = [];
$usedDealIds = [];

// Prefer visually varied featured items first for Hot Deals
$preferredDealOrder = [1, 2, 8, 5, 3, 7, 101, 4, 6, 9];
$byId = [];
foreach ($allProducts as $item) {
    $byId[(int)$item['id']] = $item;
}

foreach ($preferredDealOrder as $prefId) {
    if (isset($byId[$prefId]) && count($hotDeals) < 4) {
        $hotDeals[] = $byId[$prefId];
        $usedDealIds[$prefId] = true;
    }
}
foreach ($allProducts as $item) {
    $pid = (int)$item['id'];
    if (!isset($usedDealIds[$pid]) && count($hotDeals) < 4) {
        $hotDeals[] = $item;
        $usedDealIds[$pid] = true;
    }
}

$preferredBestOrder = [3, 8, 2, 5, 101, 103, 106, 109, 6, 104];
$usedBestIds = [];
foreach ($preferredBestOrder as $prefId) {
    if (isset($byId[$prefId]) && !isset($usedDealIds[$prefId]) && count($bestSellers) < 5) {
        $bestSellers[] = $byId[$prefId];
        $usedBestIds[$prefId] = true;
    }
}
foreach ($allProducts as $item) {
    $pid = (int)$item['id'];
    if (!isset($usedDealIds[$pid]) && !isset($usedBestIds[$pid]) && count($bestSellers) < 5) {
        $bestSellers[] = $item;
        $usedBestIds[$pid] = true;
    }
}
if (count($bestSellers) < 5) {
    foreach ($allProducts as $item) {
        $pid = (int)$item['id'];
        if (!isset($usedBestIds[$pid]) && count($bestSellers) < 5) {
            $bestSellers[] = $item;
            $usedBestIds[$pid] = true;
        }
    }
}

function render_deal_card(array $p): void {
    $meta = dosted_product_meta($p);
    $imgUrl = product_image_url($p['image_url']);
    $fallbackImg = BASE_URL . '/assets/images/categories/electronics.jpg';
    $priceStr = money((float)$p['price']);
    $oldPriceStr = money($meta['old_price']);
    $inStock = ((int)$p['stock'] > 0);
    ?>
    <article class="deal-card">
      <div class="deal-img-wrap">
        <span class="badge-discount">-<?= $meta['discount'] ?>%</span>
        <button type="button"
                class="btn-wishlist js-wishlist-toggle"
                data-id="<?= (int)$p['id'] ?>"
                data-name="<?= e($p['name']) ?>"
                data-price="<?= e($priceStr) ?>"
                data-image="<?= e($imgUrl) ?>"
                aria-label="Save <?= e($p['name']) ?> to wishlist">
          <i class="bi bi-heart"></i>
        </button>
        <a href="<?= BASE_URL ?>/product.php?id=<?= (int)$p['id'] ?>" class="w-100 h-100 d-block text-decoration-none">
          <img src="<?= e($imgUrl) ?>" alt="<?= e($p['name']) ?>" loading="lazy" onerror="this.onerror=null;this.src='<?= e($fallbackImg) ?>';">
        </a>
      </div>

      <a href="<?= BASE_URL ?>/product.php?id=<?= (int)$p['id'] ?>" class="deal-title" title="<?= e($p['name']) ?>">
        <?= e($p['name']) ?>
      </a>

      <div class="rating-row">
        <i class="bi bi-star-fill rating-star"></i>
        <span class="rating-val"><?= $meta['rating'] ?></span>
        <span class="rating-cnt">(<?= $meta['reviews'] ?>)</span>
      </div>

      <div class="deal-price-old"><?= e($oldPriceStr) ?></div>
      <div class="deal-price-new"><?= e($priceStr) ?></div>

      <?php if ($inStock): ?>
        <form method="post" action="<?= BASE_URL ?>/cart.php" class="js-ajax-cart mt-auto">
          <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
          <input type="hidden" name="quantity" value="1">
          <button type="submit" class="btn-add-cart">
            <i class="bi bi-cart3"></i>
            <span>Add to Cart</span>
          </button>
        </form>
      <?php else: ?>
        <button type="button" class="btn-add-cart mt-auto" disabled>Out of Stock</button>
      <?php endif; ?>
    </article>
    <?php
}

$activeFilterCount = (int)($category !== '') + (int)($minPrice !== null) + (int)($maxPrice !== null) + (int)$inStockOnly + (int)($sort !== '' && $sort !== 'featured');

require __DIR__ . '/includes/header.php';
?>

<!-- Search & Filter Bar -->
<form method="get" action="<?= BASE_URL ?>/" class="search-filter-row">
  <?php if ($category !== ''): ?>
    <input type="hidden" name="category" value="<?= e($category) ?>">
  <?php endif; ?>
  <?php if ($sort !== '' && $sort !== 'featured'): ?>
    <input type="hidden" name="sort" value="<?= e($sort) ?>">
  <?php endif; ?>
  <?php if ($minPrice !== null): ?>
    <input type="hidden" name="min_price" value="<?= e((string)$minPrice) ?>">
  <?php endif; ?>
  <?php if ($maxPrice !== null): ?>
    <input type="hidden" name="max_price" value="<?= e((string)$maxPrice) ?>">
  <?php endif; ?>
  <?php if ($inStockOnly): ?>
    <input type="hidden" name="in_stock" value="1">
  <?php endif; ?>

  <div class="search-pill-box">
    <i class="bi bi-search search-pill-icon"></i>
    <input type="search"
           name="q"
           class="search-pill-input"
           value="<?= e($q) ?>"
           placeholder="Search for products..."
           aria-label="Search for products">
    <?php if ($q !== ''): ?>
      <a href="<?= BASE_URL ?>/<?= $category !== '' ? '?category=' . urlencode($category) : '' ?>" class="search-clear-link" aria-label="Clear search">
        <i class="bi bi-x-circle-fill"></i>
      </a>
    <?php endif; ?>
  </div>

  <button type="button"
          class="filter-square-btn <?= $activeFilterCount > 0 ? 'has-filters' : '' ?>"
          data-bs-toggle="modal"
          data-bs-target="#filterModal"
          aria-label="Filter and sort products">
    <i class="bi bi-sliders"></i>
    <?php if ($activeFilterCount > 0): ?>
      <span class="filter-active-dot"></span>
    <?php endif; ?>
  </button>
</form>

<?php if (!$isFiltered): ?>
<!-- Hero Promotional Carousel Banner -->
<section class="hero-banner-shell" id="heroCarousel" aria-label="Featured promotions">
  <div class="hero-slides-track">
    <!-- Slide 1: Exact Reference Match -->
    <div class="hero-slide">
      <div class="hero-copy">
        <div class="hero-deal-pill"><span>&#128293;</span> Best Deals</div>
        <h1 class="hero-title">
          <span class="hero-title-dark">Top Products</span>
          <span class="hero-title-blue">Lowest Prices!</span>
        </h1>
        <p class="hero-subtitle">Quality Products <span>&bull;</span> Fast Delivery <span>&bull;</span> Trusted Shop</p>
        <a href="#hot-deals" class="btn-hero-cta">
          Shop Now <i class="bi bi-arrow-right"></i>
        </a>
      </div>

      <div class="hero-discount-tag" aria-label="Up to 70% off">
        <span class="tag-top">UP TO</span>
        <span class="tag-big">70%</span>
        <span class="tag-bot">OFF</span>
      </div>

      <div class="hero-visual-right">
        <img src="<?= BASE_URL ?>/assets/images/hero-showcase.jpg" alt="Smartphones, earbuds, smartwatch and sneakers on sale" class="hero-showcase-img">
      </div>
    </div>

    <!-- Slide 2: Tech & Electronics -->
    <div class="hero-slide hero-slide-alt-1">
      <div class="hero-copy">
        <div class="hero-deal-pill"><span>&#9889;</span> Flash Tech</div>
        <h2 class="hero-title">
          <span class="hero-title-dark">Smart Gadgets</span>
          <span class="hero-title-blue">Best Value!</span>
        </h2>
        <p class="hero-subtitle">Mobiles <span>&bull;</span> Audio <span>&bull;</span> Smartwatches</p>
        <a href="<?= BASE_URL ?>/?category=Electronics" class="btn-hero-cta">
          Explore Tech <i class="bi bi-arrow-right"></i>
        </a>
      </div>
      <div class="hero-discount-tag">
        <span class="tag-top">SAVE</span>
        <span class="tag-big">50%</span>
        <span class="tag-bot">TODAY</span>
      </div>
      <div class="hero-visual-right">
        <div class="hero-alt-collage">
          <?php if (isset($byId[1])): ?>
            <img src="<?= e(product_image_url($byId[1]['image_url'])) ?>" alt="<?= e($byId[1]['name']) ?>" class="hero-alt-thumb" onerror="this.onerror=null;this.src='<?= e(BASE_URL . '/assets/images/categories/electronics.jpg') ?>';">
          <?php endif; ?>
          <?php if (isset($byId[2])): ?>
            <img src="<?= e(product_image_url($byId[2]['image_url'])) ?>" alt="<?= e($byId[2]['name']) ?>" class="hero-alt-thumb" onerror="this.onerror=null;this.src='<?= e(BASE_URL . '/assets/images/categories/electronics.jpg') ?>';">
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Slide 3: Beauty & Fashion -->
    <div class="hero-slide hero-slide-alt-2">
      <div class="hero-copy">
        <div class="hero-deal-pill"><span>&#10024;</span> Fresh Picks</div>
        <h2 class="hero-title">
          <span class="hero-title-dark">Beauty &amp; Style</span>
          <span class="hero-title-blue">Made For You</span>
        </h2>
        <p class="hero-subtitle">Skincare <span>&bull;</span> Fashion <span>&bull;</span> Accessories</p>
        <a href="<?= BASE_URL ?>/?category=Beauty" class="btn-hero-cta">
          Shop Beauty <i class="bi bi-arrow-right"></i>
        </a>
      </div>
      <div class="hero-discount-tag">
        <span class="tag-top">UP TO</span>
        <span class="tag-big">60%</span>
        <span class="tag-bot">OFF</span>
      </div>
      <div class="hero-visual-right">
        <div class="hero-alt-collage">
          <?php if (isset($byId[101])): ?>
            <img src="<?= e(product_image_url($byId[101]['image_url'])) ?>" alt="<?= e($byId[101]['name']) ?>" class="hero-alt-thumb" onerror="this.onerror=null;this.src='<?= e(BASE_URL . '/assets/images/categories/beauty-personal-care.jpg') ?>';">
          <?php endif; ?>
          <?php if (isset($byId[4])): ?>
            <img src="<?= e(product_image_url($byId[4]['image_url'])) ?>" alt="<?= e($byId[4]['name']) ?>" class="hero-alt-thumb" onerror="this.onerror=null;this.src='<?= e(BASE_URL . '/assets/images/categories/fashion.jpg') ?>';">
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Slide 4: Home & Living -->
    <div class="hero-slide hero-slide-alt-4">
      <div class="hero-copy">
        <div class="hero-deal-pill"><span>&#127968;</span> Home &amp; Living</div>
        <h2 class="hero-title">
          <span class="hero-title-dark">Home Upgrades</span>
          <span class="hero-title-blue">Great Value!</span>
        </h2>
        <p class="hero-subtitle">Kitchen <span>&bull;</span> Decor <span>&bull;</span> Everyday Living</p>
        <a href="<?= BASE_URL ?>/?category=<?= urlencode('Home & Living') ?>" class="btn-hero-cta">
          Shop Home <i class="bi bi-arrow-right"></i>
        </a>
      </div>
      <div class="hero-discount-tag">
        <span class="tag-top">SAVE</span>
        <span class="tag-big">45%</span>
        <span class="tag-bot">DEALS</span>
      </div>
      <div class="hero-visual-right">
        <div class="hero-alt-collage">
          <?php if (isset($byId[7])): ?>
            <img src="<?= e(product_image_url($byId[7]['image_url'])) ?>" alt="<?= e($byId[7]['name']) ?>" class="hero-alt-thumb" onerror="this.onerror=null;this.src='<?= e(BASE_URL . '/assets/images/categories/home-furniture.jpg') ?>';">
          <?php endif; ?>
          <?php if (isset($byId[5])): ?>
            <img src="<?= e(product_image_url($byId[5]['image_url'])) ?>" alt="<?= e($byId[5]['name']) ?>" class="hero-alt-thumb" onerror="this.onerror=null;this.src='<?= e(BASE_URL . '/assets/images/categories/fashion.jpg') ?>';">
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Slide 5: Multi-Vendor Seller Hub -->
    <div class="hero-slide hero-slide-alt-3">
      <div class="hero-copy">
        <div class="hero-deal-pill"><span>&#128666;</span> Ghana Hub</div>
        <h2 class="hero-title">
          <span class="hero-title-dark">Verified Sellers</span>
          <span class="hero-title-blue">Fast Delivery</span>
        </h2>
        <p class="hero-subtitle">Mobile Money <span>&bull;</span> Live Tracking <span>&bull;</span> 5% Fee</p>
        <a href="<?= BASE_URL ?>/register.php?role=seller" class="btn-hero-cta">
          Start Selling <i class="bi bi-arrow-right"></i>
        </a>
      </div>
      <div class="hero-discount-tag">
        <span class="tag-top">ONLY</span>
        <span class="tag-big">5%</span>
        <span class="tag-bot">FEE</span>
      </div>
      <div class="hero-visual-right">
        <div class="hero-alt-collage">
          <?php if (isset($byId[8])): ?>
            <img src="<?= e(product_image_url($byId[8]['image_url'])) ?>" alt="<?= e($byId[8]['name']) ?>" class="hero-alt-thumb" onerror="this.onerror=null;this.src='<?= e(BASE_URL . '/assets/images/categories/electronics.jpg') ?>';">
          <?php endif; ?>
          <?php if (isset($byId[3])): ?>
            <img src="<?= e(product_image_url($byId[3]['image_url'])) ?>" alt="<?= e($byId[3]['name']) ?>" class="hero-alt-thumb" onerror="this.onerror=null;this.src='<?= e(BASE_URL . '/assets/images/categories/electronics.jpg') ?>';">
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <div class="hero-dots" role="tablist" aria-label="Banner slides">
    <button type="button" class="hero-dot active" aria-label="Slide 1"></button>
    <button type="button" class="hero-dot" aria-label="Slide 2"></button>
    <button type="button" class="hero-dot" aria-label="Slide 3"></button>
    <button type="button" class="hero-dot" aria-label="Slide 4"></button>
    <button type="button" class="hero-dot" aria-label="Slide 5"></button>
  </div>
</section>
<?php endif; ?>

<!-- Quick Category Icon Strip -->
<section class="category-strip" aria-label="Shop by category">
  <a href="<?= BASE_URL ?>/?category=Mobiles" class="cat-tile-link <?= strcasecmp($category, 'Mobiles') === 0 ? 'active' : '' ?>">
    <span class="cat-icon-box cat-bg-mobiles">
      <svg width="26" height="26" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <rect x="6" y="2" width="12" height="20" rx="2.5" fill="#2563eb"/>
        <rect x="7.8" y="4.5" width="8.4" height="13.5" rx="1.2" fill="#93c5fd"/>
        <circle cx="12" cy="19.8" r="0.9" fill="#ffffff"/>
      </svg>
    </span>
    <span class="cat-label">Mobiles</span>
  </a>

  <a href="<?= BASE_URL ?>/?category=Laptops" class="cat-tile-link <?= strcasecmp($category, 'Laptops') === 0 ? 'active' : '' ?>">
    <span class="cat-icon-box cat-bg-laptops">
      <svg width="28" height="26" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <rect x="4" y="4.5" width="16" height="11" rx="1.6" fill="#2563eb"/>
        <rect x="5.8" y="6.3" width="12.4" height="7.4" rx="0.8" fill="#dbeafe"/>
        <path d="M2 17.5H22L20.5 19.5H3.5L2 17.5Z" fill="#1d4ed8"/>
      </svg>
    </span>
    <span class="cat-label">Laptops</span>
  </a>

  <a href="<?= BASE_URL ?>/?category=Fashion" class="cat-tile-link <?= strcasecmp($category, 'Fashion') === 0 ? 'active' : '' ?>">
    <span class="cat-icon-box cat-bg-fashion">
      <svg width="26" height="26" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <path d="M8.5 3.5L4 6.5L5.8 10.5L8 9.4V20.5H16V9.4L18.2 10.5L20 6.5L15.5 3.5C14.7 4.7 13.4 5.4 12 5.4C10.6 5.4 9.3 4.7 8.5 3.5Z" fill="#f43f5e"/>
      </svg>
    </span>
    <span class="cat-label">Fashion</span>
  </a>

  <a href="<?= BASE_URL ?>/?category=<?= urlencode('Home & Living') ?>" class="cat-tile-link <?= strcasecmp($category, 'Home & Living') === 0 ? 'active' : '' ?>">
    <span class="cat-icon-box cat-bg-home">
      <svg width="26" height="26" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <path d="M3 10.8L12 3.5L21 10.8V19.5C21 20.3 20.3 21 19.5 21H4.5C3.7 21 3 20.3 3 19.5V10.8Z" fill="#f59e0b"/>
        <rect x="9.5" y="13.5" width="5" height="7.5" rx="0.8" fill="#fef3c7"/>
      </svg>
    </span>
    <span class="cat-label">Home &amp; Living</span>
  </a>

  <a href="<?= BASE_URL ?>/?category=Electronics" class="cat-tile-link <?= strcasecmp($category, 'Electronics') === 0 ? 'active' : '' ?>">
    <span class="cat-icon-box cat-bg-electronics">
      <svg width="26" height="26" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <path d="M4.5 14V12C4.5 7.86 7.86 4.5 12 4.5C16.14 4.5 19.5 7.86 19.5 12V14" stroke="#1d4ed8" stroke-width="2.4" stroke-linecap="round"/>
        <rect x="3.5" y="12.5" width="4" height="6.8" rx="1.8" fill="#2563eb"/>
        <rect x="16.5" y="12.5" width="4" height="6.8" rx="1.8" fill="#2563eb"/>
      </svg>
    </span>
    <span class="cat-label">Electronics</span>
  </a>

  <a href="<?= BASE_URL ?>/?category=Beauty" class="cat-tile-link <?= strcasecmp($category, 'Beauty') === 0 ? 'active' : '' ?>">
    <span class="cat-icon-box cat-bg-beauty">
      <svg width="26" height="26" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <rect x="6" y="8" width="5" height="12" rx="1.5" fill="#9333ea"/>
        <rect x="7" y="4.5" width="3" height="3.5" rx="0.8" fill="#c084fc"/>
        <rect x="13" y="10" width="5" height="10" rx="1.5" fill="#a855f7"/>
        <rect x="14.2" y="6.5" width="2.6" height="3.5" rx="0.7" fill="#7e22ce"/>
      </svg>
    </span>
    <span class="cat-label">Beauty</span>
  </a>

  <button type="button" class="cat-tile-link" data-bs-toggle="modal" data-bs-target="#categoriesModal">
    <span class="cat-icon-box cat-bg-more">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <rect x="4" y="4" width="6.8" height="6.8" rx="1.8" fill="#10b981"/>
        <rect x="13.2" y="4" width="6.8" height="6.8" rx="1.8" fill="#10b981"/>
        <rect x="4" y="13.2" width="6.8" height="6.8" rx="1.8" fill="#10b981"/>
        <rect x="13.2" y="13.2" width="6.8" height="6.8" rx="1.8" fill="#10b981"/>
      </svg>
    </span>
    <span class="cat-label">More</span>
  </button>
</section>

<?php if (!$isFiltered): ?>
  <!-- Hot Deals Section -->
  <section id="hot-deals" class="mb-2">
    <div class="section-head-row">
      <h2 class="section-heading">
        <span aria-hidden="true">&#128293;</span> Hot Deals
      </h2>
      <a href="<?= BASE_URL ?>/?view=deals" class="see-all-link">
        See All <i class="bi bi-arrow-right"></i>
      </a>
    </div>

    <div class="deals-rail">
      <?php foreach ($hotDeals as $dealProduct): ?>
        <?php render_deal_card($dealProduct); ?>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- 4-Column Trust Value Strip -->
  <section class="trust-strip-card" aria-label="Marketplace promises">
    <div class="trust-item">
      <span class="trust-icon"><i class="bi bi-truck"></i></span>
      <div class="trust-title">Free Shipping</div>
      <div class="trust-sub">On All Orders</div>
    </div>
    <div class="trust-item">
      <span class="trust-icon"><i class="bi bi-shield-fill-check"></i></span>
      <div class="trust-title">Secure Payment</div>
      <div class="trust-sub">100% Secure</div>
    </div>
    <div class="trust-item">
      <span class="trust-icon"><i class="bi bi-headset"></i></span>
      <div class="trust-title">24/7 Support</div>
      <div class="trust-sub">Get Help Anytime</div>
    </div>
    <div class="trust-item">
      <span class="trust-icon"><i class="bi bi-arrow-repeat"></i></span>
      <div class="trust-title">Easy Returns</div>
      <div class="trust-sub">7 Days Return</div>
    </div>
  </section>

  <!-- Best Selling Products Section -->
  <section id="best-sellers" class="mb-3">
    <div class="section-head-row">
      <h2 class="section-heading">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path d="M3 18H21L19.5 8L15 12L12 5L9 12L4.5 8L3 18Z" fill="#1677ff"/>
          <rect x="4" y="19.5" width="16" height="2" rx="1" fill="#1677ff"/>
        </svg>
        Best Selling Products
      </h2>
      <a href="<?= BASE_URL ?>/?view=bestsellers" class="see-all-link">
        See All <i class="bi bi-arrow-right"></i>
      </a>
    </div>

    <div class="bestsellers-rail">
      <?php foreach ($bestSellers as $bs):
        $meta = dosted_product_meta($bs);
        $imgUrl = product_image_url($bs['image_url']);
      ?>
        <a href="<?= BASE_URL ?>/product.php?id=<?= (int)$bs['id'] ?>" class="bestseller-card">
          <div class="bestseller-img-wrap">
            <span class="badge-bestseller">Best Seller</span>
            <img src="<?= e($imgUrl) ?>" alt="<?= e($bs['name']) ?>" loading="lazy" onerror="this.onerror=null;this.src='<?= e(BASE_URL . '/assets/images/categories/electronics.jpg') ?>';">
          </div>
          <div class="bestseller-title" title="<?= e($bs['name']) ?>"><?= e($bs['name']) ?></div>
          <div class="bestseller-price-line">
            <span class="bestseller-price"><?= e(money((float)$bs['price'])) ?></span>
            <span class="bestseller-old"><?= e(money($meta['old_price'])) ?></span>
          </div>
          <div class="rating-row mb-0">
            <i class="bi bi-star-fill rating-star"></i>
            <span class="rating-val"><?= $meta['rating'] ?></span>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Full Marketplace Catalog -->
  <?php if (count($allProducts) > 0): ?>
    <section id="all-products" class="mt-4 pt-2">
      <div class="section-head-row">
        <h2 class="section-heading">
          <i class="bi bi-bag-heart-fill text-primary"></i>
          Explore Marketplace
        </h2>
        <a href="<?= BASE_URL ?>/?view=all" class="see-all-link">
          View All (<?= count($allProducts) ?>) <i class="bi bi-arrow-right"></i>
        </a>
      </div>

      <div class="catalog-grid">
        <?php foreach ($allProducts as $prod): ?>
          <?php render_deal_card($prod); ?>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

<?php else: ?>
  <!-- Filtered / Search / See All Catalog View -->
  <section class="mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <div>
        <h1 class="h5 fw-bold mb-0">
          <?php
          if ($view === 'deals') {
              echo '&#128293; All Hot Deals';
          } elseif ($view === 'bestsellers') {
              echo '&#128081; Best Selling Products';
          } elseif ($category !== '') {
              echo e($category);
          } elseif ($q !== '') {
              echo 'Results for "' . e($q) . '"';
          } else {
              echo 'All Marketplace Products';
          }
          ?>
        </h1>
        <div class="small text-secondary"><?= count($products) ?> product(s) found</div>
      </div>

      <div class="d-flex align-items-center gap-2">
        <a href="<?= BASE_URL ?>/" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
          <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
        </a>
      </div>
    </div>

    <?php if ($products): ?>
      <div class="catalog-grid">
        <?php foreach ($products as $prod): ?>
          <?php render_deal_card($prod); ?>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="card border-0 shadow-sm rounded-4 p-5 text-center my-3 bg-white">
        <i class="bi bi-search text-muted display-4 mb-3"></i>
        <h2 class="h5 fw-bold">No products found</h2>
        <p class="text-secondary small mb-3">Try adjusting your search keywords, category, or price filters.</p>
        <div>
          <a href="<?= BASE_URL ?>/" class="btn btn-primary rounded-pill px-4">Browse All Products</a>
        </div>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<!-- Filter & Sort Modal -->
<div class="modal fade" id="filterModal" tabindex="-1" aria-labelledby="filterModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="get" action="<?= BASE_URL ?>/" class="modal-content border-0 rounded-4 shadow-lg">
      <div class="modal-header border-bottom">
        <h5 class="modal-title fw-bold" id="filterModalLabel"><i class="bi bi-sliders text-primary me-2"></i>Filter &amp; Sort</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-3">
        <?php if ($q !== ''): ?>
          <input type="hidden" name="q" value="<?= e($q) ?>">
        <?php endif; ?>

        <div class="mb-3">
          <label class="form-label fw-semibold small">Category</label>
          <select name="category" class="form-select rounded-3">
            <option value="">All Categories</option>
            <option value="Mobiles" <?= strcasecmp($category, 'Mobiles') === 0 ? 'selected' : '' ?>>Mobiles</option>
            <option value="Laptops" <?= strcasecmp($category, 'Laptops') === 0 ? 'selected' : '' ?>>Laptops</option>
            <option value="Beauty" <?= strcasecmp($category, 'Beauty') === 0 ? 'selected' : '' ?>>Beauty</option>
            <?php foreach ($dbCategories as $dbCat): ?>
              <option value="<?= e($dbCat) ?>" <?= strcasecmp($category, $dbCat) === 0 ? 'selected' : '' ?>><?= e($dbCat) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold small">Sort By</label>
          <select name="sort" class="form-select rounded-3">
            <option value="featured" <?= $sort === 'featured' ? 'selected' : '' ?>>Featured</option>
            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest Arrivals</option>
            <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
            <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
          </select>
        </div>

        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label fw-semibold small">Min Price (GH&#8373;)</label>
            <input type="number" step="1" min="0" name="min_price" class="form-control rounded-3" placeholder="0" value="<?= e($minPriceRaw) ?>">
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold small">Max Price (GH&#8373;)</label>
            <input type="number" step="1" min="0" name="max_price" class="form-control rounded-3" placeholder="Any" value="<?= e($maxPriceRaw) ?>">
          </div>
        </div>

        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" id="inStockFilter" name="in_stock" value="1" <?= $inStockOnly ? 'checked' : '' ?>>
          <label class="form-check-label small fw-semibold" for="inStockFilter">Show in-stock items only</label>
        </div>
      </div>
      <div class="modal-footer border-top">
        <a href="<?= BASE_URL ?>/" class="btn btn-light rounded-pill px-3">Clear All</a>
        <button type="submit" class="btn btn-primary rounded-pill px-4 fw-semibold">Apply Filters</button>
      </div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
