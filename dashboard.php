<?php
require_once __DIR__ . '/includes/config.php';
require_login();

$user = current_user();
$page_title = 'Dashboard';
$role = $user['role'];
$feedbackMsg = '';
$feedbackType = 'success';

// Handle POST actions for Admin and Delivery roles
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Admin Product Approval / Rejection
    if ($role === 'admin' && ($action === 'approve_product' || $action === 'reject_product')) {
        $prodId = (int)($_POST['product_id'] ?? 0);
        $newStatus = ($action === 'approve_product') ? 'approved' : 'rejected';
        if ($prodId > 0) {
            $stmt = $pdo->prepare("UPDATE products SET status = ? WHERE id = ?");
            $stmt->execute([$newStatus, $prodId]);
            $feedbackMsg = 'Product #' . $prodId . ' has been ' . $newStatus . '.';
        }
    }

    // Admin Order Status Update
    if ($role === 'admin' && $action === 'update_order_status') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $orderStatus = $_POST['order_status'] ?? 'placed';
        $validStatuses = ['placed', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'];
        if ($orderId > 0 && in_array($orderStatus, $validStatuses, true)) {
            $stmt = $pdo->prepare("UPDATE orders SET order_status = ? WHERE id = ?");
            $stmt->execute([$orderStatus, $orderId]);
            $feedbackMsg = 'Order #' . $orderId . ' status updated to ' . ucfirst($orderStatus) . '.';
        }
    }

    // Admin / Delivery Agent Delivery Status Update
    if (($role === 'admin' || $role === 'delivery') && $action === 'update_delivery_status') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $delStatus = $_POST['delivery_status'] ?? 'awaiting_assignment';
        $validDelStatuses = ['awaiting_assignment', 'assigned', 'picked_up', 'in_transit', 'delivered'];
        if ($orderId > 0 && in_array($delStatus, $validDelStatuses, true)) {
            // Also link delivery agent if role is delivery
            if ($role === 'delivery') {
                $stmt = $pdo->prepare("UPDATE deliveries SET delivery_status = ?, delivery_person_id = ? WHERE order_id = ?");
                $stmt->execute([$delStatus, $user['id'], $orderId]);
            } else {
                $stmt = $pdo->prepare("UPDATE deliveries SET delivery_status = ? WHERE order_id = ?");
                $stmt->execute([$delStatus, $orderId]);
            }
            $feedbackMsg = 'Delivery status for Order #' . $orderId . ' updated to ' . ucwords(str_replace('_', ' ', $delStatus)) . '.';
        }
    }

    // Admin Mark Seller Payout as Paid
    if ($role === 'admin' && $action === 'mark_payout_paid') {
        $payoutId = (int)($_POST['payout_id'] ?? 0);
        if ($payoutId > 0) {
            $stmt = $pdo->prepare("UPDATE seller_payouts SET payout_status = 'paid' WHERE id = ?");
            $stmt->execute([$payoutId]);
            $feedbackMsg = 'Seller payout #' . $payoutId . ' marked as paid.';
        }
    }
}

// Alerts from query string
if (isset($_GET['added'])) $feedbackMsg = 'Product submitted successfully! It is now pending administrator review.';
if (isset($_GET['updated'])) $feedbackMsg = 'Product updated successfully.';
if (isset($_GET['deleted'])) $feedbackMsg = 'Product deleted successfully.';

require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h1 class="h3 fw-bold mb-1">
      Welcome, <?= e($user['name']) ?>
      <span class="badge bg-primary text-uppercase fs-6 ms-2"><?= e($role) ?></span>
    </h1>
    <p class="text-secondary mb-0">Manage your <?= e($role) ?> activities and operations.</p>
  </div>
  <?php if ($role === 'seller'): ?>
    <a class="btn btn-primary" href="<?= BASE_URL ?>/product_add.php">
      <i class="bi bi-plus-circle me-1"></i>List New Product
    </a>
  <?php elseif ($role === 'customer'): ?>
    <a class="btn btn-primary" href="<?= BASE_URL ?>/">
      <i class="bi bi-shop me-1"></i>Browse Marketplace
    </a>
  <?php endif; ?>
</div>

<?php if ($feedbackMsg): ?>
  <div class="alert alert-success alert-dismissible fade show" role="alert">
    <i class="bi bi-check-circle-fill me-2"></i><?= e($feedbackMsg) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<!-- ============================================================== -->
<!-- 1. ADMIN DASHBOARD                                             -->
<!-- ============================================================== -->
<?php if ($role === 'admin'): 
    // Admin metrics (using prepared statements consistently across all queries)
    $stmtSalesSum = $pdo->prepare("SELECT COALESCE(SUM(total), 0) FROM orders WHERE payment_status = 'paid' OR order_status != 'cancelled'");
    $stmtSalesSum->execute();
    $totalSales = (float)$stmtSalesSum->fetchColumn();

    $stmtCommSum = $pdo->prepare("SELECT COALESCE(SUM(commission_amount), 0) FROM order_items");
    $stmtCommSum->execute();
    $totalCommission = (float)$stmtCommSum->fetchColumn();

    $stmtPendingCnt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE status = 'pending'");
    $stmtPendingCnt->execute();
    $pendingProductsCount = (int)$stmtPendingCnt->fetchColumn();

    $stmtOrderCnt = $pdo->prepare("SELECT COUNT(*) FROM orders");
    $stmtOrderCnt->execute();
    $totalOrdersCount = (int)$stmtOrderCnt->fetchColumn();

    $stmtUserCnt = $pdo->prepare("SELECT COUNT(*) FROM users");
    $stmtUserCnt->execute();
    $totalUsersCount = (int)$stmtUserCnt->fetchColumn();

    // Pending products queue
    $pendingStmt = $pdo->prepare("
        SELECT p.*, u.full_name AS seller_name 
        FROM products p 
        JOIN users u ON u.id = p.seller_id 
        WHERE p.status = 'pending' 
        ORDER BY p.created_at ASC
    ");
    $pendingStmt->execute();
    $pendingProducts = $pendingStmt->fetchAll();

    // All orders
    $ordersStmt = $pdo->prepare("
        SELECT o.*, u.full_name AS customer_name, d.tracking_code, d.delivery_status
        FROM orders o
        JOIN users u ON u.id = o.customer_id
        LEFT JOIN deliveries d ON d.order_id = o.id
        ORDER BY o.created_at DESC
        LIMIT 25
    ");
    $ordersStmt->execute();
    $allOrders = $ordersStmt->fetchAll();

    // Seller Payouts
    $payoutsStmt = $pdo->prepare("
        SELECT sp.*, u.full_name AS seller_name, p.name AS product_name, oi.order_id
        FROM seller_payouts sp
        JOIN users u ON u.id = sp.seller_id
        JOIN order_items oi ON oi.id = sp.order_item_id
        JOIN products p ON p.id = oi.product_id
        ORDER BY sp.id DESC
        LIMIT 25
    ");
    $payoutsStmt->execute();
    $allPayouts = $payoutsStmt->fetchAll();
?>

  <!-- Admin Stat Cards -->
  <div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3">
      <div class="stat-card">
        <div class="stat-label">Total Platform Volume</div>
        <div class="stat-val text-success"><?= money($totalSales) ?></div>
        <div class="small text-muted mt-1"><i class="bi bi-cart me-1"></i><?= $totalOrdersCount ?> total orders</div>
      </div>
    </div>
    <div class="col-sm-6 col-lg-3">
      <div class="stat-card">
        <div class="stat-label">Commission Earned (5%)</div>
        <div class="stat-val text-primary"><?= money($totalCommission) ?></div>
        <div class="small text-muted mt-1"><i class="bi bi-wallet2 me-1"></i>Platform net revenue</div>
      </div>
    </div>
    <div class="col-sm-6 col-lg-3">
      <div class="stat-card">
        <div class="stat-label">Pending Approvals</div>
        <div class="stat-val text-warning"><?= $pendingProductsCount ?></div>
        <div class="small text-muted mt-1"><i class="bi bi-clock-history me-1"></i>Products waiting</div>
      </div>
    </div>
    <div class="col-sm-6 col-lg-3">
      <div class="stat-card">
        <div class="stat-label">Registered Users</div>
        <div class="stat-val text-dark"><?= $totalUsersCount ?></div>
        <div class="small text-muted mt-1"><i class="bi bi-people me-1"></i>Sellers &amp; Customers</div>
      </div>
    </div>
  </div>

  <!-- Admin Tabbed Navigation -->
  <ul class="nav nav-pills mb-4" id="adminTabs" role="tablist">
    <li class="nav-item">
      <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#admin-approvals">
        <i class="bi bi-shield-check me-1"></i>Product Approvals (<?= count($pendingProducts) ?>)
      </button>
    </li>
    <li class="nav-item">
      <button class="nav-link" data-bs-toggle="pill" data-bs-target="#admin-orders">
        <i class="bi bi-box-seam me-1"></i>Orders &amp; Deliveries (<?= count($allOrders) ?>)
      </button>
    </li>
    <li class="nav-item">
      <button class="nav-link" data-bs-toggle="pill" data-bs-target="#admin-payouts">
        <i class="bi bi-cash-stack me-1"></i>Seller Payouts Ledger
      </button>
    </li>
  </ul>

  <div class="tab-content">
    <!-- Approvals Queue -->
    <div class="tab-pane fade show active" id="admin-approvals">
      <div class="card border-0 shadow-sm rounded-4 p-4">
        <h2 class="h5 fw-bold mb-3"><i class="bi bi-hourglass-split text-warning me-2"></i>Pending Product Moderation</h2>
        <?php if (!$pendingProducts): ?>
          <div class="text-center py-4 text-muted">
            <i class="bi bi-check2-circle display-4 text-success mb-2"></i>
            <p>No products are currently awaiting review. All listings are up to date!</p>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover align-middle">
              <thead class="table-light">
                <tr>
                  <th>Product</th>
                  <th>Category</th>
                  <th>Seller</th>
                  <th>Price</th>
                  <th>Stock</th>
                  <th class="text-end">Moderation Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($pendingProducts as $p): ?>
                  <tr>
                    <td>
                      <div class="d-flex align-items-center gap-2">
                        <img src="<?= e(product_image_url($p['image_url'])) ?>" style="width:44px;height:44px;object-fit:cover;" class="rounded" alt="">
                        <div>
                          <div class="fw-semibold"><?= e($p['name']) ?></div>
                          <div class="small text-muted"><?= e(substr($p['description'] ?? '', 0, 50)) ?>...</div>
                        </div>
                      </div>
                    </td>
                    <td><span class="badge bg-light text-dark border"><?= e($p['category']) ?></span></td>
                    <td><?= e($p['seller_name']) ?></td>
                    <td class="fw-bold text-success"><?= money((float)$p['price']) ?></td>
                    <td><?= (int)$p['stock'] ?></td>
                    <td class="text-end">
                      <div class="d-flex justify-content-end gap-1">
                        <form method="post" class="d-inline">
                          <input type="hidden" name="action" value="approve_product">
                          <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                          <button type="submit" class="btn btn-success btn-sm"><i class="bi bi-check-lg me-1"></i>Approve</button>
                        </form>
                        <form method="post" class="d-inline">
                          <input type="hidden" name="action" value="reject_product">
                          <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                          <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-x-lg me-1"></i>Reject</button>
                        </form>
                        <a href="<?= BASE_URL ?>/product_edit.php?id=<?= (int)$p['id'] ?>" class="btn btn-light border btn-sm">Edit</a>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Orders Tab -->
    <div class="tab-pane fade" id="admin-orders">
      <div class="card border-0 shadow-sm rounded-4 p-4">
        <h2 class="h5 fw-bold mb-3"><i class="bi bi-truck text-primary me-2"></i>Platform Orders &amp; Fulfillment</h2>
        <div class="table-responsive">
          <table class="table table-hover align-middle">
            <thead class="table-light">
              <tr>
                <th>Order #</th>
                <th>Customer</th>
                <th>Total</th>
                <th>Order Status</th>
                <th>Delivery Status</th>
                <th>Tracking</th>
                <th class="text-end">Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($allOrders as $ord): ?>
                <tr>
                  <td class="fw-bold">#<?= (int)$ord['id'] ?></td>
                  <td><?= e($ord['customer_name']) ?></td>
                  <td class="fw-bold text-success"><?= money((float)$ord['total']) ?></td>
                  <td>
                    <form method="post" class="d-inline-flex gap-1">
                      <input type="hidden" name="action" value="update_order_status">
                      <input type="hidden" name="order_id" value="<?= (int)$ord['id'] ?>">
                      <select name="order_status" class="form-select form-select-sm" onchange="this.form.submit()">
                        <?php foreach (['placed', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'] as $st): ?>
                          <option value="<?= $st ?>" <?= $ord['order_status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </form>
                  </td>
                  <td>
                    <form method="post" class="d-inline-flex gap-1">
                      <input type="hidden" name="action" value="update_delivery_status">
                      <input type="hidden" name="order_id" value="<?= (int)$ord['id'] ?>">
                      <select name="delivery_status" class="form-select form-select-sm" onchange="this.form.submit()">
                        <?php foreach (['awaiting_assignment', 'assigned', 'picked_up', 'in_transit', 'delivered'] as $dst): ?>
                          <option value="<?= $dst ?>" <?= ($ord['delivery_status'] ?? '') === $dst ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $dst)) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </form>
                  </td>
                  <td>
                    <?php if (!empty($ord['tracking_code'])): ?>
                      <a href="<?= BASE_URL ?>/track.php?code=<?= urlencode($ord['tracking_code']) ?>" class="badge bg-light text-primary border text-decoration-none">
                        <?= e($ord['tracking_code']) ?>
                      </a>
                    <?php endif; ?>
                  </td>
                  <td class="text-end">
                    <a href="<?= BASE_URL ?>/order_details.php?id=<?= (int)$ord['id'] ?>" class="btn btn-outline-primary btn-sm">Receipt</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Payouts Tab -->
    <div class="tab-pane fade" id="admin-payouts">
      <div class="card border-0 shadow-sm rounded-4 p-4">
        <h2 class="h5 fw-bold mb-3"><i class="bi bi-wallet2 text-success me-2"></i>Seller Payouts &amp; Commission Tracking</h2>
        <?php if (!$allPayouts): ?>
          <p class="text-muted text-center py-4">No seller payouts recorded yet.</p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover align-middle">
              <thead class="table-light">
                <tr>
                  <th>Payout #</th>
                  <th>Seller</th>
                  <th>Product</th>
                  <th>Gross Amount</th>
                  <th>Commission (5%)</th>
                  <th>Net Payout</th>
                  <th>Status</th>
                  <th class="text-end">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($allPayouts as $py): ?>
                  <tr>
                    <td>#<?= (int)$py['id'] ?></td>
                    <td><strong><?= e($py['seller_name']) ?></strong></td>
                    <td><?= e($py['product_name']) ?> (Order #<?= (int)$py['order_id'] ?>)</td>
                    <td><?= money((float)$py['gross_amount']) ?></td>
                    <td class="text-primary fw-semibold"><?= money((float)$py['commission_amount']) ?></td>
                    <td class="text-success fw-bold"><?= money((float)$py['net_amount']) ?></td>
                    <td><?= status_badge($py['payout_status']) ?></td>
                    <td class="text-end">
                      <?php if ($py['payout_status'] === 'pending'): ?>
                        <form method="post" class="d-inline">
                          <input type="hidden" name="action" value="mark_payout_paid">
                          <input type="hidden" name="payout_id" value="<?= (int)$py['id'] ?>">
                          <button type="submit" class="btn btn-sm btn-outline-success">Mark Paid</button>
                        </form>
                      <?php else: ?>
                        <span class="text-muted small"><i class="bi bi-check-all text-success me-1"></i>Settled</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

<!-- ============================================================== -->
<!-- 2. SELLER DASHBOARD                                            -->
<!-- ============================================================== -->
<?php elseif ($role === 'seller'): 
    $sellerId = $user['id'];
    
    // Seller products
    $itemsStmt = $pdo->prepare("SELECT * FROM products WHERE seller_id = ? ORDER BY created_at DESC");
    $itemsStmt->execute([$sellerId]);
    $items = $itemsStmt->fetchAll();

    // Seller metrics
    $totalProducts = count($items);
    $salesQuery = $pdo->prepare("
        SELECT COALESCE(SUM(sp.gross_amount), 0) AS gross_total,
               COALESCE(SUM(sp.commission_amount), 0) AS commission_total,
               COALESCE(SUM(sp.net_amount), 0) AS net_total,
               COALESCE(SUM(CASE WHEN sp.payout_status = 'pending' THEN sp.net_amount ELSE 0 END), 0) AS pending_payout
        FROM seller_payouts sp
        WHERE sp.seller_id = ?
    ");
    $salesQuery->execute([$sellerId]);
    $salesMetrics = $salesQuery->fetch();
?>

  <!-- Seller Stats -->
  <div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3">
      <div class="stat-card">
        <div class="stat-label">Listed Products</div>
        <div class="stat-val"><?= $totalProducts ?></div>
        <div class="small text-muted mt-1"><a href="<?= BASE_URL ?>/product_add.php" class="text-decoration-none">+ Add another</a></div>
      </div>
    </div>
    <div class="col-sm-6 col-lg-3">
      <div class="stat-card">
        <div class="stat-label">Gross Sales</div>
        <div class="stat-val text-primary"><?= money((float)$salesMetrics['gross_total']) ?></div>
        <div class="small text-muted mt-1">Total revenue generated</div>
      </div>
    </div>
    <div class="col-sm-6 col-lg-3">
      <div class="stat-card">
        <div class="stat-label">Net Earnings</div>
        <div class="stat-val text-success"><?= money((float)$salesMetrics['net_total']) ?></div>
        <div class="small text-muted mt-1">After 5% platform fee</div>
      </div>
    </div>
    <div class="col-sm-6 col-lg-3">
      <div class="stat-card">
        <div class="stat-label">Pending Payouts</div>
        <div class="stat-val text-warning"><?= money((float)$salesMetrics['pending_payout']) ?></div>
        <div class="small text-muted mt-1">Awaiting disbursement</div>
      </div>
    </div>
  </div>

  <div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h2 class="h5 fw-bold mb-0"><i class="bi bi-box-seam text-primary me-2"></i>Your Inventory</h2>
      <a href="<?= BASE_URL ?>/product_add.php" class="btn btn-primary btn-sm"><i class="bi bi-plus me-1"></i>Add Product</a>
    </div>

    <?php if (!$items): ?>
      <div class="text-center py-5 text-muted">
        <i class="bi bi-boxes display-4 text-secondary mb-3"></i>
        <h5>You haven't listed any products yet</h5>
        <p>Start selling across Ghana by publishing your first product listing.</p>
        <a href="<?= BASE_URL ?>/product_add.php" class="btn btn-primary">List Your First Product</a>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover align-middle">
          <thead class="table-light">
            <tr>
              <th>Product</th>
              <th>Category</th>
              <th>Price</th>
              <th>Stock</th>
              <th>Status</th>
              <th class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $p): ?>
              <tr>
                <td>
                  <div class="d-flex align-items-center gap-3">
                    <img src="<?= e(product_image_url($p['image_url'])) ?>" style="width:48px;height:48px;object-fit:cover;" class="rounded" alt="">
                    <div>
                      <div class="fw-semibold"><?= e($p['name']) ?></div>
                      <?php if ($p['status'] === 'approved'): ?>
                        <a href="<?= BASE_URL ?>/product.php?id=<?= (int)$p['id'] ?>" class="small text-primary text-decoration-none">View Live Page</a>
                      <?php else: ?>
                        <span class="small text-muted">Preview only</span>
                      <?php endif; ?>
                    </div>
                  </div>
                </td>
                <td><span class="badge bg-light text-dark border"><?= e($p['category']) ?></span></td>
                <td class="fw-bold text-success"><?= money((float)$p['price']) ?></td>
                <td>
                  <?php if ((int)$p['stock'] < 5): ?>
                    <span class="text-danger fw-bold"><?= (int)$p['stock'] ?> (Low)</span>
                  <?php else: ?>
                    <span class="fw-semibold"><?= (int)$p['stock'] ?></span>
                  <?php endif; ?>
                </td>
                <td><?= status_badge($p['status']) ?></td>
                <td class="text-end">
                  <a href="<?= BASE_URL ?>/product_edit.php?id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-outline-primary me-1">
                    <i class="bi bi-pencil me-1"></i>Edit
                  </a>
                  <a href="<?= BASE_URL ?>/product_delete.php?id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure you want to delete this listing?');">
                    <i class="bi bi-trash"></i>
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="text-end">
    <a href="<?= BASE_URL ?>/orders.php" class="btn btn-outline-secondary">
      <i class="bi bi-receipt me-1"></i>View Customer Sales History
    </a>
  </div>

<!-- ============================================================== -->
<!-- 3. DELIVERY AGENT DASHBOARD                                    -->
<!-- ============================================================== -->
<?php elseif ($role === 'delivery'): 
    $delStmt = $pdo->prepare("
        SELECT d.*, o.id AS order_id, o.total, o.delivery_address, o.created_at AS order_date,
               u.full_name AS customer_name, u.phone AS customer_phone
        FROM deliveries d
        JOIN orders o ON o.id = d.order_id
        JOIN users u ON u.id = o.customer_id
        WHERE d.delivery_person_id = ? OR d.delivery_status = 'awaiting_assignment'
        ORDER BY d.id DESC
    ");
    $delStmt->execute([$user['id']]);
    $deliveries = $delStmt->fetchAll();
?>

  <div class="card border-0 shadow-sm rounded-4 p-4">
    <h2 class="h5 fw-bold mb-3"><i class="bi bi-bicycle text-primary me-2"></i>Deliveries Assigned to You &amp; Available</h2>
    <?php if (!$deliveries): ?>
      <p class="text-muted text-center py-4">No deliveries available right now. Check back when new orders are placed.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover align-middle">
          <thead class="table-light">
            <tr>
              <th>Tracking Code</th>
              <th>Customer</th>
              <th>Destination Address</th>
              <th>Status</th>
              <th class="text-end">Update Delivery Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($deliveries as $del): ?>
              <tr>
                <td>
                  <div class="fw-bold font-monospace text-primary"><?= e($del['tracking_code']) ?></div>
                  <span class="small text-muted">Order #<?= (int)$del['order_id'] ?></span>
                </td>
                <td>
                  <div><strong><?= e($del['customer_name']) ?></strong></div>
                  <div class="small text-muted"><?= e($del['customer_phone'] ?? 'No phone') ?></div>
                </td>
                <td class="small text-secondary" style="max-width:250px;"><?= nl2br(e($del['delivery_address'])) ?></td>
                <td><?= status_badge($del['delivery_status']) ?></td>
                <td class="text-end">
                  <form method="post" class="d-inline-flex gap-1 justify-content-end">
                    <input type="hidden" name="action" value="update_delivery_status">
                    <input type="hidden" name="order_id" value="<?= (int)$del['order_id'] ?>">
                    <select name="delivery_status" class="form-select form-select-sm" style="width:auto;">
                      <option value="assigned" <?= $del['delivery_status'] === 'assigned' ? 'selected' : '' ?>>Assigned</option>
                      <option value="picked_up" <?= $del['delivery_status'] === 'picked_up' ? 'selected' : '' ?>>Picked Up</option>
                      <option value="in_transit" <?= $del['delivery_status'] === 'in_transit' ? 'selected' : '' ?>>In Transit</option>
                      <option value="delivered" <?= $del['delivery_status'] === 'delivered' ? 'selected' : '' ?>>Delivered</option>
                    </select>
                    <button type="submit" class="btn btn-sm btn-primary">Update</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

<!-- ============================================================== -->
<!-- 4. CUSTOMER DASHBOARD                                          -->
<!-- ============================================================== -->
<?php else: 
    $custOrdersStmt = $pdo->prepare("
        SELECT o.*, d.tracking_code, d.delivery_status
        FROM orders o
        LEFT JOIN deliveries d ON d.order_id = o.id
        WHERE o.customer_id = ?
        ORDER BY o.created_at DESC
        LIMIT 10
    ");
    $custOrdersStmt->execute([$user['id']]);
    $recentOrders = $custOrdersStmt->fetchAll();
?>

  <div class="row g-4 mb-4">
    <div class="col-md-4">
      <div class="stat-card">
        <div class="stat-label">Orders Placed</div>
        <div class="stat-val text-primary"><?= count($recentOrders) ?></div>
        <div class="small text-muted mt-1"><a href="<?= BASE_URL ?>/orders.php" class="text-decoration-none">View all orders</a></div>
      </div>
    </div>
    <div class="col-md-8">
      <div class="card border-0 shadow-sm rounded-4 p-4 h-100 bg-white">
        <h2 class="h5 fw-bold mb-2">Want to sell your own products?</h2>
        <p class="text-secondary mb-3">Join hundreds of merchants selling across Ghana on DOSTED MARKET with platform delivery support and low commission.</p>
        <div>
          <a href="<?= BASE_URL ?>/register.php?role=seller" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-shop me-1"></i>Create a Seller Account
          </a>
        </div>
      </div>
    </div>
  </div>

  <div class="card border-0 shadow-sm rounded-4 p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h2 class="h5 fw-bold mb-0"><i class="bi bi-clock-history text-primary me-2"></i>Recent Purchases</h2>
      <a href="<?= BASE_URL ?>/orders.php" class="btn btn-outline-secondary btn-sm">View All Orders</a>
    </div>

    <?php if (!$recentOrders): ?>
      <div class="text-center py-4 text-muted">
        <i class="bi bi-bag-x display-4 text-secondary mb-2"></i>
        <p>You haven't placed any orders yet.</p>
        <a href="<?= BASE_URL ?>/" class="btn btn-primary"><i class="bi bi-grid me-1"></i>Start Shopping</a>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Order #</th>
              <th>Date</th>
              <th>Total</th>
              <th>Status</th>
              <th>Tracking</th>
              <th class="text-end">Receipt</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentOrders as $ord): ?>
              <tr>
                <td class="fw-bold">#<?= (int)$ord['id'] ?></td>
                <td class="small text-secondary"><?= date('M d, Y', strtotime($ord['created_at'])) ?></td>
                <td class="fw-bold text-success"><?= money((float)$ord['total']) ?></td>
                <td><?= status_badge($ord['order_status']) ?></td>
                <td>
                  <?php if (!empty($ord['tracking_code'])): ?>
                    <a href="<?= BASE_URL ?>/track.php?code=<?= urlencode($ord['tracking_code']) ?>" class="badge bg-light text-primary border text-decoration-none">
                      <i class="bi bi-geo-alt me-1"></i><?= e($ord['tracking_code']) ?>
                    </a>
                  <?php else: ?>
                    <span class="text-muted small">N/A</span>
                  <?php endif; ?>
                </td>
                <td class="text-end">
                  <a href="<?= BASE_URL ?>/order_details.php?id=<?= (int)$ord['id'] ?>" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-receipt me-1"></i>View
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
