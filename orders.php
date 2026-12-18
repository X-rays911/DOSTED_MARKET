<?php
require_once __DIR__ . '/includes/config.php';
require_login();

$user = current_user();
$page_title = 'Orders';

// Customer's own purchases
$stmtMyOrders = $pdo->prepare("
    SELECT o.*, d.tracking_code, d.delivery_status,
           (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count
    FROM orders o
    LEFT JOIN deliveries d ON d.order_id = o.id
    WHERE o.customer_id = ?
    ORDER BY o.created_at DESC
");
$stmtMyOrders->execute([$user['id']]);
$myOrders = $stmtMyOrders->fetchAll();

// If Seller, fetch sales received
$sellerOrders = [];
if ($user['role'] === 'seller' || $user['role'] === 'admin') {
    $sqlSales = "
        SELECT oi.*, o.created_at AS order_date, o.order_status, o.payment_status,
               o.delivery_method, o.delivery_address, d.tracking_code, d.delivery_status,
               p.name AS product_name, p.image_url,
               u.full_name AS customer_name, u.phone AS customer_phone,
               sp.net_amount, sp.payout_status
        FROM order_items oi
        JOIN orders o ON o.id = oi.order_id
        JOIN products p ON p.id = oi.product_id
        JOIN users u ON u.id = o.customer_id
        LEFT JOIN deliveries d ON d.order_id = o.id
        LEFT JOIN seller_payouts sp ON sp.order_item_id = oi.id
    ";
    if ($user['role'] === 'seller') {
        $sqlSales .= " WHERE oi.seller_id = ? ORDER BY oi.id DESC";
        $stmtSales = $pdo->prepare($sqlSales);
        $stmtSales->execute([$user['id']]);
    } else {
        $sqlSales .= " ORDER BY oi.id DESC LIMIT 100";
        $stmtSales = $pdo->prepare($sqlSales);
        $stmtSales->execute();
    }
    $sellerOrders = $stmtSales->fetchAll();
}

require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h1 class="h3 fw-bold mb-1"><i class="bi bi-bag-check-fill text-primary me-2"></i>Orders &amp; Receipts</h1>
    <p class="text-secondary mb-0">Track order history, invoices, and delivery statuses.</p>
  </div>
  <?php if ($user['role'] === 'seller'): ?>
    <a href="<?= BASE_URL ?>/product_add.php" class="btn btn-primary">
      <i class="bi bi-plus-lg me-1"></i>List New Product
    </a>
  <?php endif; ?>
</div>

<?php if ($user['role'] === 'seller'): ?>
  <ul class="nav nav-pills mb-4" id="orderTabs" role="tablist">
    <li class="nav-item" role="presentation">
      <button class="nav-link active" id="sales-tab" data-bs-toggle="pill" data-bs-target="#sales-content" type="button" role="tab">
        <i class="bi bi-shop me-1"></i>Customer Orders for My Products (<?= count($sellerOrders) ?>)
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link" id="purchases-tab" data-bs-toggle="pill" data-bs-target="#purchases-content" type="button" role="tab">
        <i class="bi bi-cart-check me-1"></i>My Purchases (<?= count($myOrders) ?>)
      </button>
    </li>
  </ul>
<?php endif; ?>

<div class="tab-content">
  <!-- Purchases View (Default for customers) -->
  <div class="tab-pane fade <?= $user['role'] !== 'seller' ? 'show active' : '' ?>" id="purchases-content" role="tabpanel">
    <?php if (!$myOrders): ?>
      <div class="card border-0 shadow-sm rounded-4 p-5 text-center">
        <i class="bi bi-cart-x text-muted display-4 mb-3"></i>
        <h2 class="h5 fw-bold">No orders placed yet</h2>
        <p class="text-secondary">When you shop and place orders on DOSTED MARKET, they will appear here.</p>
        <div>
          <a href="<?= BASE_URL ?>/" class="btn btn-primary"><i class="bi bi-grid me-1"></i>Start Shopping</a>
        </div>
      </div>
    <?php else: ?>
      <div class="card border-0 shadow-sm rounded-4 p-3">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Order #</th>
                <th>Date</th>
                <th>Items</th>
                <th>Total</th>
                <th>Order Status</th>
                <th>Delivery Tracking</th>
                <th class="text-end">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($myOrders as $ord): ?>
                <tr>
                  <td class="fw-bold">#<?= (int)$ord['id'] ?></td>
                  <td class="small text-secondary"><?= date('M d, Y', strtotime($ord['created_at'])) ?></td>
                  <td><?= (int)$ord['item_count'] ?> item(s)</td>
                  <td class="fw-bold text-success"><?= money((float)$ord['total']) ?></td>
                  <td><?= status_badge($ord['order_status']) ?></td>
                  <td>
                    <?php if (!empty($ord['tracking_code'])): ?>
                      <a href="<?= BASE_URL ?>/track.php?code=<?= urlencode($ord['tracking_code']) ?>" class="badge bg-light text-primary border text-decoration-none">
                        <i class="bi bi-geo-alt me-1"></i><?= e($ord['tracking_code']) ?>
                      </a>
                      <div class="small text-muted mt-1"><?= status_badge($ord['delivery_status'] ?? 'pending') ?></div>
                    <?php else: ?>
                      <span class="text-muted small">N/A</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-end">
                    <a href="<?= BASE_URL ?>/order_details.php?id=<?= (int)$ord['id'] ?>" class="btn btn-outline-primary btn-sm">
                      <i class="bi bi-receipt me-1"></i>Invoice
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <!-- Seller Sales View -->
  <?php if ($user['role'] === 'seller' || $user['role'] === 'admin'): ?>
    <div class="tab-pane fade <?= $user['role'] === 'seller' ? 'show active' : '' ?>" id="sales-content" role="tabpanel">
      <?php if (!$sellerOrders): ?>
        <div class="card border-0 shadow-sm rounded-4 p-5 text-center">
          <i class="bi bi-inbox text-muted display-4 mb-3"></i>
          <h2 class="h5 fw-bold">No product sales yet</h2>
          <p class="text-secondary">Orders placed by customers for your listed products will show up here automatically.</p>
        </div>
      <?php else: ?>
        <div class="card border-0 shadow-sm rounded-4 p-3">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th>Item</th>
                  <th>Customer</th>
                  <th>Qty</th>
                  <th>Gross Price</th>
                  <th>Net Earnings</th>
                  <th>Delivery</th>
                  <th>Order Status</th>
                  <th class="text-end">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($sellerOrders as $sale): 
                  $gross = (float)$sale['unit_price'] * (int)$sale['quantity'];
                  $net = $sale['net_amount'] !== null ? (float)$sale['net_amount'] : ($gross * 0.95);
                ?>
                  <tr>
                    <td>
                      <div class="d-flex align-items-center gap-2">
                        <img src="<?= e(product_image_url($sale['image_url'])) ?>" style="width:40px;height:40px;object-fit:cover;" class="rounded" alt="">
                        <div>
                          <div class="fw-semibold"><?= e($sale['product_name']) ?></div>
                          <span class="small text-muted">Order #<?= (int)$sale['order_id'] ?></span>
                        </div>
                      </div>
                    </td>
                    <td>
                      <div class="fw-semibold"><?= e($sale['customer_name']) ?></div>
                      <div class="small text-muted"><?= e($sale['customer_phone'] ?? '') ?></div>
                    </td>
                    <td><?= (int)$sale['quantity'] ?></td>
                    <td><?= money($gross) ?></td>
                    <td class="fw-bold text-success">
                      <?= money($net) ?>
                      <div class="small text-muted" style="font-size:0.75rem;">(5% comm. deducted)</div>
                    </td>
                    <td>
                      <span class="badge bg-light text-dark border"><?= e(ucfirst($sale['delivery_method'])) ?></span>
                      <?php if (!empty($sale['tracking_code'])): ?>
                        <div class="mt-1">
                          <a href="<?= BASE_URL ?>/track.php?code=<?= urlencode($sale['tracking_code']) ?>" class="small text-primary text-decoration-none">
                            <?= e($sale['tracking_code']) ?>
                          </a>
                        </div>
                      <?php endif; ?>
                    </td>
                    <td><?= status_badge($sale['order_status']) ?></td>
                    <td class="text-end">
                      <a href="<?= BASE_URL ?>/order_details.php?id=<?= (int)$sale['order_id'] ?>" class="btn btn-outline-secondary btn-sm">
                        Details
                      </a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
