<?php
require_once __DIR__ . '/includes/config.php';

$page_title = 'Track Delivery';
$trackingCode = strtoupper(trim($_GET['code'] ?? $_POST['code'] ?? ''));
$delivery = null;
$order = null;
$items = [];
$error = '';

if ($trackingCode !== '') {
    $stmt = $pdo->prepare("
        SELECT d.*, o.id AS order_id, o.customer_id, o.total, o.delivery_fee, o.subtotal,
               o.delivery_method AS order_delivery_method, o.delivery_address, o.payment_method,
               o.payment_status, o.order_status, o.created_at AS order_date,
               u.full_name AS customer_name,
               dp.full_name AS delivery_person_name, dp.phone AS delivery_person_phone
        FROM deliveries d
        JOIN orders o ON o.id = d.order_id
        JOIN users u ON u.id = o.customer_id
        LEFT JOIN users dp ON dp.id = d.delivery_person_id
        WHERE d.tracking_code = ?
    ");
    $stmt->execute([$trackingCode]);
    $delivery = $stmt->fetch();

    if ($delivery) {
        $stmtItems = $pdo->prepare("
            SELECT oi.*, p.name AS product_name, p.image_url, u.full_name AS seller_name
            FROM order_items oi
            JOIN products p ON p.id = oi.product_id
            JOIN users u ON u.id = oi.seller_id
            WHERE oi.order_id = ?
        ");
        $stmtItems->execute([$delivery['order_id']]);
        $items = $stmtItems->fetchAll();
    } else {
        $error = 'No shipment found with tracking code: ' . e($trackingCode) . '. Please check and try again.';
    }
}

$steps = [
    'awaiting_assignment' => ['title' => 'Order Placed', 'icon' => '1'],
    'assigned'            => ['title' => 'Delivery Assigned', 'icon' => '2'],
    'picked_up'           => ['title' => 'Picked Up', 'icon' => '3'],
    'in_transit'          => ['title' => 'In Transit', 'icon' => '4'],
    'delivered'           => ['title' => 'Delivered', 'icon' => '✓']
];

$stepKeys = array_keys($steps);
$currentStepIndex = $delivery ? array_search($delivery['delivery_status'], $stepKeys, true) : -1;
if ($currentStepIndex === false) {
    $currentStepIndex = 0;
}

require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-8">
    <div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
      <h1 class="h3 fw-bold mb-2"><i class="bi bi-geo-alt-fill text-primary me-2"></i>Track Your Order</h1>
      <p class="text-secondary mb-4">Enter your tracking code (e.g. <code>DST...</code>) to get real-time delivery status updates.</p>

      <form method="get" class="row g-2">
        <div class="col-md-9">
          <div class="input-group input-group-lg">
            <span class="input-group-text bg-white"><i class="bi bi-upc-scan"></i></span>
            <input type="text" name="code" class="form-control" placeholder="Enter tracking code (e.g. DST261122000001)" value="<?= e($trackingCode) ?>" required>
          </div>
        </div>
        <div class="col-md-3">
          <button type="submit" class="btn btn-primary btn-lg w-100">Track</button>
        </div>
      </form>

      <?php if ($error): ?>
        <div class="alert alert-danger mt-4 mb-0"><?= $error ?></div>
      <?php endif; ?>
    </div>

    <?php if ($delivery): ?>
      <div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center border-bottom pb-3 mb-4 gap-2">
          <div>
            <span class="text-secondary small text-uppercase">Tracking Code</span>
            <h2 class="h4 fw-bold mb-0 text-primary"><?= e($delivery['tracking_code']) ?></h2>
          </div>
          <div class="text-md-end">
            <span class="text-secondary small text-uppercase">Status</span>
            <div><?= status_badge($delivery['delivery_status']) ?></div>
          </div>
        </div>

        <!-- Visual Stepper -->
        <div class="stepper-track">
          <?php foreach ($steps as $key => $s): 
            $idx = array_search($key, $stepKeys, true);
            $class = 'inactive';
            if ($idx < $currentStepIndex) {
                $class = 'completed';
            } elseif ($idx === $currentStepIndex) {
                $class = 'active';
            }
          ?>
            <div class="stepper-step <?= $class ?>">
              <div class="stepper-icon"><?= $idx < $currentStepIndex ? '✓' : $s['icon'] ?></div>
              <div class="stepper-title"><?= e($s['title']) ?></div>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="row g-3 mt-3 pt-3 border-top">
          <div class="col-sm-6 col-md-3">
            <div class="small text-secondary">Order Number</div>
            <div class="fw-bold">#<?= (int)$delivery['order_id'] ?></div>
          </div>
          <div class="col-sm-6 col-md-3">
            <div class="small text-secondary">Order Date</div>
            <div class="fw-semibold"><?= date('M d, Y H:i', strtotime($delivery['order_date'])) ?></div>
          </div>
          <div class="col-sm-6 col-md-3">
            <div class="small text-secondary">Delivery Method</div>
            <div class="fw-semibold text-capitalize"><?= e($delivery['delivery_method']) ?> Delivery</div>
          </div>
          <div class="col-sm-6 col-md-3">
            <div class="small text-secondary">Payment</div>
            <div><?= status_badge($delivery['payment_status']) ?> (<?= strtoupper(e($delivery['payment_method'])) ?>)</div>
          </div>
        </div>

        <div class="mt-4 p-3 bg-light rounded-3">
          <h3 class="h6 fw-bold mb-1"><i class="bi bi-pin-map-fill text-danger me-1"></i>Destination Address</h3>
          <p class="mb-0 text-secondary"><?= nl2br(e($delivery['delivery_address'])) ?></p>
          <?php if (!empty($delivery['delivery_person_name'])): ?>
            <div class="small text-muted mt-2">
              <i class="bi bi-person-badge me-1"></i>Delivery Agent: <strong><?= e($delivery['delivery_person_name']) ?></strong>
              <?php if (!empty($delivery['delivery_person_phone'])): ?>
                (<?= e($delivery['delivery_person_phone']) ?>)
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>

        <h3 class="h5 fw-bold mt-4 mb-3">Order Items</h3>
        <div class="table-responsive">
          <table class="table align-middle">
            <thead class="table-light">
              <tr>
                <th>Product</th>
                <th>Seller</th>
                <th>Qty</th>
                <th>Price</th>
                <th class="text-end">Total</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($items as $item): ?>
                <tr>
                  <td>
                    <div class="d-flex align-items-center gap-2">
                      <img src="<?= e(product_image_url($item['image_url'])) ?>" style="width:40px;height:40px;object-fit:cover;" class="rounded" alt="">
                      <span class="fw-semibold"><?= e($item['product_name']) ?></span>
                    </div>
                  </td>
                  <td class="small text-secondary"><?= e($item['seller_name']) ?></td>
                  <td><?= (int)$item['quantity'] ?></td>
                  <td><?= money((float)$item['unit_price']) ?></td>
                  <td class="text-end fw-bold"><?= money((float)$item['unit_price'] * (int)$item['quantity']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot>
              <tr>
                <td colspan="4" class="text-end fw-bold">Grand Total:</td>
                <td class="text-end fw-bold text-success fs-5"><?= money((float)$delivery['total']) ?></td>
              </tr>
            </tfoot>
          </table>
        </div>

        <div class="text-end mt-2">
          <a href="<?= BASE_URL ?>/order_details.php?id=<?= (int)$delivery['order_id'] ?>" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-receipt me-1"></i>View Full Receipt
          </a>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
