<?php
require_once __DIR__ . '/includes/config.php';
require_login('checkout.php');

if (empty($_SESSION['cart'])) {
    header('Location: ' . BASE_URL . '/cart.php');
    exit;
}

$user = current_user();

// Fetch current cart items
$ids = array_values(array_filter(array_map('intval', array_keys($_SESSION['cart'])), static fn(int $id): bool => $id > 0));
if (empty($ids)) {
    $_SESSION['cart'] = [];
    header('Location: ' . BASE_URL . '/cart.php');
    exit;
}
$marks = implode(',', array_fill(0, count($ids), '?'));
$stmt = $pdo->prepare("SELECT * FROM products WHERE status = 'approved' AND id IN ($marks)");
$stmt->execute($ids);
$products = $stmt->fetchAll();

if (!$products) {
    $_SESSION['cart'] = [];
    header('Location: ' . BASE_URL . '/cart.php');
    exit;
}

// Calculate subtotal
$subtotal = 0.0;
foreach ($products as $p) {
    $qty = max(1, (int)($_SESSION['cart'][$p['id']] ?? 1));
    $subtotal += (float)$p['price'] * $qty;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $address = trim($_POST['address'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $deliveryMethod = (($_POST['delivery_method'] ?? 'platform') === 'seller') ? 'seller' : 'platform';
    $paymentMethod = (($_POST['payment_method'] ?? 'momo') === 'card') ? 'card' : 'momo';

    if ($address === '') {
        $error = 'Please enter your complete delivery destination address.';
    } else {
        try {
            // Pre-verify stock before writing order (safe on both InnoDB and MyISAM)
            foreach ($products as $p) {
                $qty = max(1, (int)($_SESSION['cart'][$p['id']] ?? 1));
                if ((int)$p['stock'] < $qty) {
                    throw new DomainException('Insufficient stock available for ' . $p['name'] . '. Please adjust your cart.');
                }
            }

            $pdo->beginTransaction();

            // Set delivery fee placeholder (can be customized per zone in future)
            $deliveryFee = 0.00;
            $grandTotal = $subtotal + $deliveryFee;

            $fullDeliveryInfo = $address;
            if ($phone !== '') {
                $fullDeliveryInfo .= "\nContact Phone: " . $phone;
            }

            // 1. Create order
            $orderStmt = $pdo->prepare("
                INSERT INTO orders (customer_id, subtotal, delivery_fee, total, delivery_method, delivery_address, payment_method, payment_status, order_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', 'placed')
            ");
            $orderStmt->execute([
                $user['id'],
                $subtotal,
                $deliveryFee,
                $grandTotal,
                $deliveryMethod,
                $fullDeliveryInfo,
                $paymentMethod
            ]);
            $orderId = (int)$pdo->lastInsertId();

            // 2. Prepare statements for items, stock decrement, and seller payouts
            $itemStmt = $pdo->prepare("
                INSERT INTO order_items (order_id, product_id, seller_id, quantity, unit_price, commission_amount)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stockStmt = $pdo->prepare("
                UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?
            ");

            $payoutStmt = $pdo->prepare("
                INSERT INTO seller_payouts (seller_id, order_item_id, gross_amount, commission_amount, net_amount, payout_status)
                VALUES (?, ?, ?, ?, ?, 'pending')
            ");

            foreach ($products as $p) {
                $qty = max(1, (int)($_SESSION['cart'][$p['id']] ?? 1));

                // Decrement stock safely
                $stockStmt->execute([$qty, $p['id'], $qty]);
                if ($stockStmt->rowCount() !== 1) {
                    throw new DomainException('Insufficient stock available for ' . $p['name'] . '. Please adjust your cart.');
                }

                $gross = (float)$p['price'] * $qty;
                $comm = $gross * COMMISSION_PERCENT / 100.0;
                $net = $gross - $comm;

                // Insert item
                $itemStmt->execute([$orderId, $p['id'], $p['seller_id'], $qty, $p['price'], $comm]);
                $orderItemId = (int)$pdo->lastInsertId();

                // Insert seller payout record
                $payoutStmt->execute([$p['seller_id'], $orderItemId, $gross, $comm, $net]);
            }

            // 3. Generate tracking code & delivery record
            $trackingCode = 'DST' . date('ymd') . str_pad((string)$orderId, 6, '0', STR_PAD_LEFT);
            $deliveryStmt = $pdo->prepare("
                INSERT INTO deliveries (order_id, delivery_method, tracking_code, delivery_status)
                VALUES (?, ?, ?, 'awaiting_assignment')
            ");
            $deliveryStmt->execute([$orderId, $deliveryMethod, $trackingCode]);

            // 4. Create payment record
            $paymentStmt = $pdo->prepare("
                INSERT INTO payments (order_id, provider, amount, status)
                VALUES (?, ?, ?, 'pending')
            ");
            $paymentStmt->execute([$orderId, $paymentMethod, $grandTotal]);

            $pdo->commit();

            // Clear session cart
            $_SESSION['cart'] = [];
            header('Location: ' . BASE_URL . '/order_success.php?id=' . $orderId);
            exit;

        } catch (DomainException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $ex->getMessage();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('DOSTED MARKET checkout error: ' . $ex->getMessage());
            $error = 'We could not process your order right now. Please try again.';
        }
    }
}

$page_title = 'Checkout';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-7">
    <div class="form-panel">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 fw-bold mb-0"><i class="bi bi-shield-check text-success me-2"></i>Secure Checkout</h1>
        <a href="<?= BASE_URL ?>/cart.php" class="text-secondary small text-decoration-none">Review Cart</a>
      </div>

      <div class="card bg-light border-0 p-3 mb-4 rounded-3">
        <div class="d-flex justify-content-between mb-1">
          <span class="text-secondary">Subtotal (<?= count($products) ?> items):</span>
          <span class="fw-bold"><?= money($subtotal) ?></span>
        </div>
        <div class="d-flex justify-content-between mb-1">
          <span class="text-secondary">Delivery Fee:</span>
          <span class="text-success fw-semibold">GH₵0.00 (Standard)</span>
        </div>
        <div class="d-flex justify-content-between border-top pt-2 mt-1">
          <span class="fw-bold fs-5">Order Total:</span>
          <span class="fw-bold fs-5 text-success"><?= money($subtotal) ?></span>
        </div>
      </div>

      <?php if ($error): ?>
        <div class="alert alert-danger mb-4"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post">
        <h2 class="h6 fw-bold mb-3"><i class="bi bi-geo-alt-fill text-danger me-1"></i>1. Delivery Address</h2>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Delivery Address &amp; Location Details *</label>
          <textarea class="form-control" name="address" rows="3" placeholder="House/Apartment #, Street name, Landmark, City/Town (e.g., East Legon, Accra)" required><?= e($_POST['address'] ?? '') ?></textarea>
        </div>

        <div class="mb-4">
          <label class="form-label small fw-semibold">Contact Phone for Delivery *</label>
          <input type="tel" name="phone" class="form-control" placeholder="+233 24 123 4567" value="<?= e($_POST['phone'] ?? '') ?>" required>
          <div class="form-text">Delivery drivers will contact you on this number upon arrival.</div>
        </div>

        <h2 class="h6 fw-bold mb-3"><i class="bi bi-truck text-primary me-1"></i>2. Delivery Method</h2>
        <div class="mb-4">
          <select class="form-select" name="delivery_method">
            <option value="platform" <?= (($_POST['delivery_method'] ?? '') === 'platform') ? 'selected' : '' ?>>DOSTED MARKET Courier Delivery (Recommended)</option>
            <option value="seller" <?= (($_POST['delivery_method'] ?? '') === 'seller') ? 'selected' : '' ?>>Seller-Arranged Direct Delivery</option>
          </select>
        </div>

        <h2 class="h6 fw-bold mb-3"><i class="bi bi-credit-card text-success me-1"></i>3. Payment Method</h2>
        <div class="mb-4">
          <select class="form-select mb-2" name="payment_method">
            <option value="momo" <?= (($_POST['payment_method'] ?? '') === 'momo') ? 'selected' : '' ?>>Mobile Money (MTN MoMo, Telecel Cash, AT Money)</option>
            <option value="card" <?= (($_POST['payment_method'] ?? '') === 'card') ? 'selected' : '' ?>>Debit / Credit Card (Visa / Mastercard)</option>
          </select>
          <div class="small text-muted">
            <i class="bi bi-info-circle me-1"></i>Development MVP note: Payment is recorded as pending test order; no actual funds will be charged.
          </div>
        </div>

        <button type="submit" class="btn btn-primary btn-lg w-100 fw-bold">
          <i class="bi bi-lock-fill me-1"></i>Place Order (<?= money($subtotal) ?>)
        </button>
      </form>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
