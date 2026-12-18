<?php
require_once __DIR__ . '/includes/config.php';
require_login();

$user = current_user();
$orderId = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT o.*, d.tracking_code, d.delivery_status
    FROM orders o 
    JOIN deliveries d ON d.order_id = o.id 
    WHERE o.id = ? AND o.customer_id = ?
");
$stmt->execute([$orderId, $user['id']]);
$order = $stmt->fetch();

if (!$order) {
    header('Location: ' . BASE_URL . '/orders.php');
    exit;
}

$page_title = 'Order Confirmed #' . $orderId;
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm rounded-4 p-4 text-center my-4">
      <div class="mb-3">
        <i class="bi bi-check-circle-fill text-success" style="font-size: 4rem;"></i>
      </div>
      <h1 class="h3 fw-bold text-success mb-2">Thank you! Your order is placed.</h1>
      <p class="text-secondary mb-4">We've received your order and notified the sellers to begin preparing your items.</p>

      <div class="p-3 bg-light rounded-3 text-start mb-4">
        <div class="d-flex justify-content-between mb-2">
          <span class="text-secondary">Order Number:</span>
          <strong>#<?= $order['id'] ?></strong>
        </div>
        <div class="d-flex justify-content-between mb-2">
          <span class="text-secondary">Tracking Code:</span>
          <span class="fw-bold text-primary font-monospace"><?= e($order['tracking_code']) ?></span>
        </div>
        <div class="d-flex justify-content-between mb-2">
          <span class="text-secondary">Order Amount:</span>
          <span class="fw-bold text-success"><?= money((float)$order['total']) ?></span>
        </div>
        <div class="d-flex justify-content-between mb-2">
          <span class="text-secondary">Payment Method:</span>
          <span class="text-uppercase"><?= e($order['payment_method']) ?> (Pending MVP)</span>
        </div>
        <div class="d-flex justify-content-between">
          <span class="text-secondary">Delivery Method:</span>
          <span class="text-capitalize"><?= e($order['delivery_method']) ?> Delivery</span>
        </div>
      </div>

      <div class="d-grid gap-2">
        <a href="<?= BASE_URL ?>/track.php?code=<?= urlencode($order['tracking_code']) ?>" class="btn btn-primary btn-lg">
          <i class="bi bi-geo-alt me-1"></i>Track Delivery Real-Time
        </a>
        <a href="<?= BASE_URL ?>/order_details.php?id=<?= $orderId ?>" class="btn btn-outline-secondary">
          <i class="bi bi-receipt me-1"></i>View Full Order Receipt
        </a>
        <a href="<?= BASE_URL ?>/" class="btn btn-link text-decoration-none">
          <i class="bi bi-arrow-left me-1"></i>Continue Shopping
        </a>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
