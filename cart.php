<?php
require_once __DIR__ . '/includes/config.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// 1. Add to cart
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['product_id'])) {
    $id = (int)$_POST['product_id'];
    $qty = max(1, (int)($_POST['quantity'] ?? 1));

    $stmt = $pdo->prepare("SELECT id, name, stock FROM products WHERE id = ? AND status = 'approved'");
    $stmt->execute([$id]);
    $p = $stmt->fetch();

    $added = false;
    $message = 'This product is currently unavailable or out of stock.';
    if ($p && (int)$p['stock'] > 0) {
        $currentInCart = $_SESSION['cart'][$id] ?? 0;
        $maxStock = (int)$p['stock'];
        $_SESSION['cart'][$id] = min($maxStock, $currentInCart + $qty);
        $added = true;
        $message = $p['name'] . ' added to cart';
    }

    $isAjax = (($_POST['ajax'] ?? '') === '1')
        || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok'        => $added,
            'cartCount' => array_sum($_SESSION['cart'] ?? []),
            'message'   => $message,
        ]);
        exit;
    }

    header('Location: ' . BASE_URL . '/cart.php');
    exit;
}

// 2. Update quantity
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_cart'])) {
    if (isset($_POST['quantities']) && is_array($_POST['quantities'])) {
        foreach ($_POST['quantities'] as $pid => $newQty) {
            $pid = (int)$pid;
            $newQty = (int)$newQty;
            if ($newQty <= 0) {
                unset($_SESSION['cart'][$pid]);
            } else {
                $stmt = $pdo->prepare("SELECT stock FROM products WHERE id = ? AND status = 'approved'");
                $stmt->execute([$pid]);
                $st = (int)($stmt->fetchColumn() ?: 0);
                if ($st > 0) {
                    $_SESSION['cart'][$pid] = min($st, $newQty);
                } else {
                    unset($_SESSION['cart'][$pid]);
                }
            }
        }
    }
    header('Location: ' . BASE_URL . '/cart.php');
    exit;
}

// 3. Remove single item
if (isset($_GET['remove'])) {
    $removeId = (int)$_GET['remove'];
    unset($_SESSION['cart'][$removeId]);
    header('Location: ' . BASE_URL . '/cart.php');
    exit;
}

// 4. Clear entire cart
if (isset($_GET['clear'])) {
    $_SESSION['cart'] = [];
    header('Location: ' . BASE_URL . '/cart.php');
    exit;
}

// Fetch active cart items from DB
$rows = [];
$subtotal = 0.0;

if (!empty($_SESSION['cart'])) {
    $ids = array_values(array_filter(array_map('intval', array_keys($_SESSION['cart'])), static fn(int $id): bool => $id > 0));
    $products = [];
    if (!empty($ids)) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT * FROM products WHERE status = 'approved' AND id IN ($marks)");
        $stmt->execute($ids);
        $products = $stmt->fetchAll();
    }

    $validProductIds = [];
    foreach ($products as $p) {
        $pid = (int)$p['id'];
        $validProductIds[] = $pid;
        $qty = min((int)$p['stock'], (int)$_SESSION['cart'][$pid]);
        if ($qty > 0) {
            $lineTotal = $qty * (float)$p['price'];
            $subtotal += $lineTotal;
            $rows[] = [
                'product'   => $p,
                'quantity'  => $qty,
                'max_stock' => (int)$p['stock'],
                'line'      => $lineTotal
            ];
            $_SESSION['cart'][$pid] = $qty; // sync back valid qty
        } else {
            unset($_SESSION['cart'][$pid]);
        }
    }

    // Remove any orphaned IDs no longer in DB
    foreach ($ids as $checkId) {
        if (!in_array($checkId, $validProductIds, true)) {
            unset($_SESSION['cart'][$checkId]);
        }
    }
}

$page_title = 'Shopping Cart';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <h1 class="h3 fw-bold mb-0"><i class="bi bi-cart3 text-primary me-2"></i>Shopping Cart</h1>
  <?php if (!empty($rows)): ?>
    <a href="<?= BASE_URL ?>/cart.php?clear=1" class="btn btn-outline-danger btn-sm" onclick="return confirm('Clear all items from your cart?');">
      <i class="bi bi-trash me-1"></i>Clear Cart
    </a>
  <?php endif; ?>
</div>

<?php if (empty($rows)): ?>
  <div class="card border-0 shadow-sm rounded-4 p-5 text-center my-4">
    <i class="bi bi-cart-x text-muted display-3 mb-3"></i>
    <h2 class="h5 fw-bold">Your cart is empty</h2>
    <p class="text-secondary">Explore thousands of quality products from sellers across Ghana.</p>
    <div>
      <a href="<?= BASE_URL ?>/" class="btn btn-primary btn-lg"><i class="bi bi-grid me-1"></i>Continue Shopping</a>
    </div>
  </div>
<?php else: ?>
  <form method="post">
    <input type="hidden" name="update_cart" value="1">
    <div class="row g-4">
      <div class="col-lg-8">
        <div class="card border-0 shadow-sm rounded-4 p-3">
          <div class="table-responsive">
            <table class="table align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th>Product</th>
                  <th>Price</th>
                  <th style="width:140px;">Quantity</th>
                  <th class="text-end">Total</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($rows as $r): 
                  $p = $r['product'];
                ?>
                  <tr>
                    <td>
                      <div class="d-flex align-items-center gap-3">
                        <img src="<?= e(product_image_url($p['image_url'])) ?>" style="width:55px;height:55px;object-fit:cover;" class="rounded" alt="">
                        <div>
                          <a href="<?= BASE_URL ?>/product.php?id=<?= (int)$p['id'] ?>" class="fw-semibold text-dark text-decoration-none">
                            <?= e($p['name']) ?>
                          </a>
                          <div class="small text-muted"><?= e($p['category']) ?> · <?= (int)$p['stock'] ?> in stock</div>
                        </div>
                      </div>
                    </td>
                    <td class="fw-semibold"><?= money((float)$p['price']) ?></td>
                    <td>
                      <input type="number" name="quantities[<?= (int)$p['id'] ?>]" min="1" max="<?= $r['max_stock'] ?>" value="<?= $r['quantity'] ?>" class="form-control form-control-sm text-center">
                    </td>
                    <td class="text-end fw-bold text-success"><?= money($r['line']) ?></td>
                    <td class="text-end">
                      <a href="<?= BASE_URL ?>/cart.php?remove=<?= (int)$p['id'] ?>" class="btn btn-sm btn-link text-danger p-0" title="Remove item">
                        <i class="bi bi-x-circle fs-5"></i>
                      </a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="d-flex justify-content-between align-items-center p-2 mt-2 border-top">
            <a href="<?= BASE_URL ?>/" class="btn btn-link text-decoration-none p-0">
              <i class="bi bi-arrow-left me-1"></i>Continue Shopping
            </a>
            <button type="submit" class="btn btn-outline-secondary btn-sm">
              <i class="bi bi-arrow-repeat me-1"></i>Update Quantities
            </button>
          </div>
        </div>
      </div>

      <div class="col-lg-4">
        <div class="card border-0 shadow-sm rounded-4 p-4">
          <h2 class="h5 fw-bold mb-3">Order Summary</h2>
          <div class="d-flex justify-content-between mb-2">
            <span class="text-secondary">Subtotal:</span>
            <span class="fw-semibold"><?= money($subtotal) ?></span>
          </div>
          <div class="d-flex justify-content-between mb-2">
            <span class="text-secondary">Delivery:</span>
            <span class="text-success small fw-semibold">Calculated at checkout</span>
          </div>
          <hr>
          <div class="d-flex justify-content-between mb-4 fs-5">
            <span class="fw-bold">Total:</span>
            <span class="fw-bold text-success"><?= money($subtotal) ?></span>
          </div>
          <a href="<?= BASE_URL ?>/checkout.php" class="btn btn-primary btn-lg w-100 fw-bold">
            Proceed to Checkout <i class="bi bi-arrow-right ms-1"></i>
          </a>
        </div>
      </div>
    </div>
  </form>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
