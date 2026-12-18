<?php
require_once __DIR__ . '/includes/config.php';
http_response_code(404);
$page_title = 'Page Not Found (404)';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center my-5">
  <div class="col-lg-6 text-center">
    <div class="card border-0 shadow-sm rounded-4 p-5">
      <div class="display-1 text-primary fw-bold mb-2">404</div>
      <h1 class="h4 fw-bold mb-3">Page or Product Not Found</h1>
      <p class="text-secondary mb-4">The page you were looking for doesn't exist, was renamed, or has been removed from DOSTED MARKET.</p>
      <div class="d-flex justify-content-center gap-2">
        <a href="<?= BASE_URL ?>/" class="btn btn-primary"><i class="bi bi-shop me-1"></i>Go to Shop</a>
        <a href="<?= BASE_URL ?>/track.php" class="btn btn-outline-secondary"><i class="bi bi-geo-alt me-1"></i>Track Order</a>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
