<?php
require_once __DIR__ . '/includes/config.php';

$id = (int)($_GET['id'] ?? 0);
$user = current_user();

$stmt = $pdo->prepare("
    SELECT p.*, u.full_name AS seller_name, u.phone AS seller_phone
    FROM products p 
    JOIN users u ON u.id = p.seller_id 
    WHERE p.id = ?
");
$stmt->execute([$id]);
$product = $stmt->fetch();

// Check existence & approval permissions
$canView = false;
if ($product) {
    if ($product['status'] === 'approved') {
        $canView = true;
    } elseif ($user && ($user['role'] === 'admin' || (int)$product['seller_id'] === (int)$user['id'])) {
        $canView = true;
    }
}

if (!$product || !$canView) {
    http_response_code(404);
    $page_title = 'Product Not Found';
    require __DIR__ . '/includes/header.php';
    echo '<div class="card border-0 shadow-sm rounded-4 p-5 text-center my-5">
            <i class="bi bi-exclamation-triangle text-warning display-3 mb-3"></i>
            <h1 class="h4 fw-bold">Product Not Found</h1>
            <p class="text-secondary">The product you are looking for is unavailable or has been removed.</p>
            <div><a href="' . BASE_URL . '/" class="btn btn-primary">Return to Shop</a></div>
          </div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$page_title = $product['name'];
$stock = (int)$product['stock'];
$isPending = ($product['status'] !== 'approved');

require __DIR__ . '/includes/header.php';
?>

<nav aria-label="breadcrumb" class="mb-4">
  <ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/" class="text-decoration-none">Shop</a></li>
    <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/?q=<?= urlencode($product['category']) ?>" class="text-decoration-none"><?= e($product['category']) ?></a></li>
    <li class="breadcrumb-item active text-truncate" style="max-width:300px;" aria-current="page"><?= e($product['name']) ?></li>
  </ol>
</nav>

<?php if ($isPending): ?>
  <div class="alert alert-warning d-flex align-items-center mb-4 rounded-3" role="alert">
    <i class="bi bi-info-circle-fill fs-5 me-2"></i>
    <div>
      <strong>Listing Preview Mode:</strong> This product status is currently <strong><?= e(strtoupper($product['status'])) ?></strong>. Only you and marketplace administrators can view this page until approved.
    </div>
  </div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm rounded-4 p-2 bg-white text-center">
      <img class="img-fluid rounded-3" style="max-height:480px;width:100%;object-fit:cover;" src="<?= e(product_image_url($product['image_url'])) ?>" alt="<?= e($product['name']) ?>">
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card border-0 shadow-sm rounded-4 p-4 bg-white h-100 d-flex flex-column">
      <div class="d-flex justify-content-between align-items-start mb-2">
        <span class="badge bg-light text-primary border px-2 py-1"><?= e($product['category']) ?></span>
        <div><?= status_badge($product['status']) ?></div>
      </div>

      <h1 class="h2 fw-bold text-dark mb-2"><?= e($product['name']) ?></h1>

      <div class="price fs-2 mb-3"><?= money((float)$product['price']) ?></div>

      <div class="mb-3">
        <?php if ($stock > 0): ?>
          <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
            <i class="bi bi-check-circle me-1"></i>In Stock (<?= $stock ?> units available)
          </span>
        <?php else: ?>
          <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2">
            <i class="bi bi-x-circle me-1"></i>Out of Stock
          </span>
        <?php endif; ?>
      </div>

      <div class="mb-4">
        <h2 class="h6 fw-bold text-secondary text-uppercase mb-2">Product Description</h2>
        <div class="text-secondary" style="line-height: 1.7;">
          <?= nl2br(e($product['description'] ?: 'No detailed description provided by seller.')) ?>
        </div>
      </div>

      <div class="mt-auto pt-3 border-top">
        <?php if ($stock > 0): ?>
          <form method="post" action="<?= BASE_URL ?>/cart.php" class="row g-2 align-items-center">
            <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
            <div class="col-auto">
              <label class="form-label small fw-semibold mb-0">Quantity:</label>
            </div>
            <div class="col-auto">
              <input class="form-control" style="width:90px;" type="number" name="quantity" min="1" max="<?= $stock ?>" value="1">
            </div>
            <div class="col">
              <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                <i class="bi bi-cart-plus me-1"></i>Add to Cart
              </button>
            </div>
          </form>
        <?php else: ?>
          <button class="btn btn-secondary w-100 py-2" disabled>Out of Stock</button>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
