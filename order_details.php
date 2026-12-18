<?php
require_once __DIR__ . '/includes/config.php';
require_login();

$orderId = (int)($_GET['id'] ?? 0);
if ($orderId <= 0) {
    header('Location: ' . BASE_URL . '/orders.php');
    exit;
}

$user = current_user();

// Fetch order
$stmt = $pdo->prepare("
    SELECT o.*, d.tracking_code, d.delivery_status, d.updated_at AS delivery_updated,
           u.full_name AS customer_name, u.email AS customer_email, u.phone AS customer_phone,
           dp.full_name AS delivery_person_name
    FROM orders o
    JOIN users u ON u.id = o.customer_id
    LEFT JOIN deliveries d ON d.order_id = o.id
    LEFT JOIN users dp ON dp.id = d.delivery_person_id
    WHERE o.id = ?
");
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order) {
    http_response_code(404);
    $page_title = 'Order Not Found';
    require __DIR__ . '/includes/header.php';
    echo '<div class="alert alert-danger my-5 text-center"><h4>Order Not Found</h4><p>We could not locate this order.</p><a href="' . BASE_URL . '/orders.php" class="btn btn-primary mt-2">Back to Orders</a></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

// Fetch items
$itemStmt = $pdo->prepare("
    SELECT oi.*, p.name AS product_name, p.image_url, u.full_name AS seller_name, u.id AS seller_id
    FROM order_items oi
    JOIN products p ON p.id = oi.product_id
    JOIN users u ON u.id = oi.seller_id
    WHERE oi.order_id = ?
");
$itemStmt->execute([$orderId]);
$items = $itemStmt->fetchAll();

// Permission check
$isOwner = ((int)$order['customer_id'] === (int)$user['id']);
$isAdmin = ($user['role'] === 'admin');
$isDelivery = ($user['role'] === 'delivery');
$isItemSeller = false;
foreach ($items as $it) {
    if ((int)$it['seller_id'] === (int)$user['id']) {
        $isItemSeller = true;
        break;
    }
}

if (!$isOwner && !$isAdmin && !$isDelivery && !$isItemSeller) {
    http_response_code(403);
    exit('Access denied. You do not have permission to view this order.');
}

$page_title = 'Order #' . $orderId;
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-10">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
      <div>
        <a href="<?= BASE_URL ?>/orders.php" class="text-decoration-none text-secondary small d-inline-block mb-1">
          <i class="bi bi-arrow-left me-1"></i>Back to Orders
        </a>
        <h1 class="h3 fw-bold mb-0">Order #<?= $orderId ?></h1>
        <div class="text-secondary small">Placed on <?= date('F j, Y \a\t g:i A', strtotime($order['created_at'])) ?></div>
      </div>
      <div class="d-flex gap-2">
        <?php if (!empty($order['tracking_code'])): ?>
          <a href="<?= BASE_URL ?>/track.php?code=<?= urlencode($order['tracking_code']) ?>" class="btn btn-outline-primary">
            <i class="bi bi-geo-alt me-1"></i>Track Package
          </a>
        <?php endif; ?>
        <button onclick="window.print()" class="btn btn-light border">
          <i class="bi bi-printer me-1"></i>Print Invoice
        </button>
      </div>
    </div>

    <div class="row g-4 mb-4">
      <div class="col-md-6 col-lg-3">
        <div class="card border-0 shadow-sm rounded-3 h-100 p-3">
          <div class="small text-secondary mb-1">Order Status</div>
          <div><?= status_badge($order['order_status']) ?></div>
        </div>
      </div>
      <div class="col-md-6 col-lg-3">
        <div class="card border-0 shadow-sm rounded-3 h-100 p-3">
          <div class="small text-secondary mb-1">Payment Status</div>
          <div><?= status_badge($order['payment_status']) ?> (<?= strtoupper(e($order['payment_method'])) ?>)</div>
        </div>
      </div>
      <div class="col-md-6 col-lg-3">
        <div class="card border-0 shadow-sm rounded-3 h-100 p-3">
          <div class="small text-secondary mb-1">Delivery Method</div>
          <div class="fw-semibold text-capitalize"><?= e($order['delivery_method']) ?> Delivery</div>
        </div>
      </div>
      <div class="col-md-6 col-lg-3">
        <div class="card border-0 shadow-sm rounded-3 h-100 p-3">
          <div class="small text-secondary mb-1">Tracking Code</div>
          <div class="fw-bold text-primary font-monospace"><?= e($order['tracking_code'] ?? 'N/A') ?></div>
        </div>
      </div>
    </div>

    <div class="row g-4 mb-4">
      <div class="col-md-6">
        <div class="card border-0 shadow-sm rounded-3 h-100 p-4">
          <h2 class="h6 fw-bold mb-3"><i class="bi bi-person me-2 text-primary"></i>Customer Details</h2>
          <div class="mb-1"><strong><?= e($order['customer_name']) ?></strong></div>
          <div class="text-secondary small mb-1"><i class="bi bi-envelope me-1"></i><?= e($order['customer_email']) ?></div>
          <?php if (!empty($order['customer_phone'])): ?>
            <div class="text-secondary small"><i class="bi bi-telephone me-1"></i><?= e($order['customer_phone']) ?></div>
          <?php endif; ?>
        </div>
      </div>
      <div class="col-md-6">
        <div class="card border-0 shadow-sm rounded-3 h-100 p-4">
          <h2 class="h6 fw-bold mb-3"><i class="bi bi-geo-alt me-2 text-danger"></i>Delivery Address</h2>
          <p class="text-secondary mb-2"><?= nl2br(e($order['delivery_address'])) ?></p>
          <div class="small text-muted">
            Status: <strong><?= e(ucwords(str_replace('_', ' ', $order['delivery_status'] ?? 'pending'))) ?></strong>
            <?php if (!empty($order['delivery_person_name'])): ?>
              · Agent: <?= e($order['delivery_person_name']) ?>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>

    <!-- Items Table -->
    <div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
      <h2 class="h5 fw-bold mb-3">Items Ordered</h2>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead class="table-light">
            <tr>
              <th>Item</th>
              <th>Seller</th>
              <th>Unit Price</th>
              <th>Quantity</th>
              <th class="text-end">Total</th>
              <?php if ($isAdmin || $isItemSeller): ?>
                <th class="text-end">Commission (5%)</th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item): 
              $lineTotal = (float)$item['unit_price'] * (int)$item['quantity'];
            ?>
              <tr>
                <td>
                  <div class="d-flex align-items-center gap-3">
                    <img src="<?= e(product_image_url($item['image_url'])) ?>" style="width:48px;height:48px;object-fit:cover;" class="rounded" alt="">
                    <div>
                      <div class="fw-semibold"><?= e($item['product_name']) ?></div>
                      <a href="<?= BASE_URL ?>/product.php?id=<?= (int)$item['product_id'] ?>" class="small text-primary text-decoration-none">View Product</a>
                    </div>
                  </div>
                </td>
                <td class="text-secondary small"><?= e($item['seller_name']) ?></td>
                <td><?= money((float)$item['unit_price']) ?></td>
                <td><?= (int)$item['quantity'] ?></td>
                <td class="text-end fw-bold"><?= money($lineTotal) ?></td>
                <?php if ($isAdmin || $isItemSeller): ?>
                  <td class="text-end text-muted small"><?= money((float)$item['commission_amount']) ?></td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot class="table-group-divider">
            <tr>
              <td colspan="4" class="text-end">Subtotal:</td>
              <td class="text-end fw-semibold"><?= money((float)$order['subtotal']) ?></td>
              <?php if ($isAdmin || $isItemSeller): ?><td></td><?php endif; ?>
            </tr>
            <tr>
              <td colspan="4" class="text-end">Delivery Fee:</td>
              <td class="text-end"><?= money((float)$order['delivery_fee']) ?></td>
              <?php if ($isAdmin || $isItemSeller): ?><td></td><?php endif; ?>
            </tr>
            <tr class="fs-5">
              <td colspan="4" class="text-end fw-bold">Order Total:</td>
              <td class="text-end fw-bold text-success"><?= money((float)$order['total']) ?></td>
              <?php if ($isAdmin || $isItemSeller): ?><td></td><?php endif; ?>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
