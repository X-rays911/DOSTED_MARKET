<?php
require_once __DIR__ . '/includes/config.php';
require_role(['seller', 'admin']);

$user = current_user();
$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
$stmt->execute([$id]);
$product = $stmt->fetch();

if (!$product) {
    http_response_code(404);
    exit('Product not found.');
}

if ($user['role'] !== 'admin' && (int)$product['seller_id'] !== (int)$user['id']) {
    http_response_code(403);
    exit('You do not have permission to edit this product.');
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $cat = trim($_POST['category'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $price = (float)($_POST['price'] ?? 0);
    $stock = (int)($_POST['stock'] ?? 0);
    $postedUrl = trim($_POST['image_url'] ?? '');

    // Handle high quality photo upload if a new file was provided
    $uploadResult = upload_product_image('image_file');

    // Status can only be changed by admin, or if seller edits and it was rejected, it resets to pending
    $status = $product['status'];
    if ($user['role'] === 'admin' && isset($_POST['status'])) {
        $validStatuses = ['pending', 'approved', 'rejected'];
        if (in_array($_POST['status'], $validStatuses, true)) {
            $status = $_POST['status'];
        }
    }

    if ($uploadResult['error']) {
        $error = $uploadResult['error'];
    } elseif ($postedUrl !== '' && (!filter_var($postedUrl, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $postedUrl))) {
        $error = 'Please enter a valid HTTP or HTTPS image URL.';
    } elseif ($name === '' || $cat === '' || $price <= 0 || $stock < 0) {
        $error = 'Please fill out all required fields with a valid price and non-negative stock.';
    } else {
        // Determine final image: newly uploaded file > newly entered URL > existing image
        if ($uploadResult['path']) {
            $finalImage = $uploadResult['path'];
        } elseif ($postedUrl !== '') {
            $finalImage = $postedUrl;
        } else {
            $finalImage = $product['image_url'];
        }

        $updateStmt = $pdo->prepare("
            UPDATE products 
            SET name = ?, category = ?, description = ?, price = ?, stock = ?, image_url = ?, status = ?
            WHERE id = ?
        ");
        $updateStmt->execute([$name, $cat, $desc, $price, $stock, $finalImage, $status, $id]);
        header('Location: ' . BASE_URL . '/dashboard.php?updated=1');
        exit;
    }
}

$page_title = 'Edit Product: ' . $product['name'];
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-8">
    <div class="form-panel">
      <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
          <a href="<?= BASE_URL ?>/dashboard.php" class="text-secondary small text-decoration-none">
            <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
          </a>
          <h1 class="h3 fw-bold mb-0 mt-1">Edit Product Listing</h1>
        </div>
        <div>
          <?= status_badge($product['status']) ?>
        </div>
      </div>

      <?php if ($error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" enctype="multipart/form-data">
        <div class="mb-3">
          <label class="form-label fw-semibold">Product Name *</label>
          <input type="text" name="name" class="form-control" value="<?= e($_POST['name'] ?? $product['name']) ?>" required>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="form-label fw-semibold">Category *</label>
            <input type="text" name="category" list="categoryList" class="form-control" value="<?= e($_POST['category'] ?? $product['category']) ?>" required>
            <datalist id="categoryList">
              <option value="Mobiles">
              <option value="Laptops">
              <option value="Electronics">
              <option value="Fashion">
              <option value="Home & Living">
              <option value="Beauty">
              <option value="Health & Beauty">
              <option value="Skin Care">
              <option value="Hair Care">
              <option value="Makeup">
              <option value="Groceries">
              <option value="Accessories">
            </datalist>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold">Price (GH₵) *</label>
            <input type="number" step="0.01" min="0.01" name="price" class="form-control" value="<?= e((string)($_POST['price'] ?? $product['price'])) ?>" required>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold">Available Stock *</label>
            <input type="number" min="0" name="stock" class="form-control" value="<?= e((string)($_POST['stock'] ?? $product['stock'])) ?>" required>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">Description</label>
          <textarea name="description" class="form-control" rows="4"><?= e($_POST['description'] ?? $product['description']) ?></textarea>
        </div>

        <!-- Product Picture & Image URL Card -->
        <div class="card p-3 mb-4 bg-light border rounded-3">
          <label class="form-label fw-bold mb-1">
            <i class="bi bi-camera-fill text-primary me-1"></i>Product Picture
          </label>
          <p class="text-secondary small mb-3">Update or replace your product picture with a high-resolution photo.</p>

          <?php if (!empty($product['image_url'])): ?>
            <div class="mb-3">
              <div class="small fw-semibold text-secondary mb-1">Current Picture:</div>
              <div class="p-2 bg-white rounded border d-inline-block">
                <img src="<?= e(product_image_url($product['image_url'])) ?>" alt="Current Product Image" class="rounded" style="max-height: 120px; max-width: 100%; object-fit: contain;">
              </div>
            </div>
          <?php endif; ?>

          <div class="mb-3">
            <label class="form-label small fw-semibold">Upload New Picture from Device (Recommended)</label>
            <input type="file" name="image_file" id="imageFileInput" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif" onchange="previewSelectedImage(this)">
            <div class="form-text">Choose a file from your device to replace the current picture (up to 8MB).</div>
          </div>

          <!-- Live Preview for newly selected file -->
          <div id="imagePreviewContainer" class="mb-3 d-none">
            <div class="small fw-semibold text-success mb-1">New Selected Picture Preview:</div>
            <div class="p-2 bg-white rounded border d-inline-block">
              <img id="imagePreview" src="" alt="New Picture Preview" class="rounded" style="max-height: 180px; max-width: 100%; object-fit: contain;">
            </div>
          </div>

          <div class="d-flex align-items-center my-2">
            <hr class="flex-grow-1 my-0">
            <span class="px-3 text-secondary small fw-bold">OR</span>
            <hr class="flex-grow-1 my-0">
          </div>

          <div>
            <label class="form-label small fw-semibold">Product Image URL (Optional)</label>
            <?php
              $existingUrlValue = preg_match('#^https?://#i', (string)$product['image_url']) ? $product['image_url'] : '';
            ?>
            <input type="url" name="image_url" id="imageUrlInput" class="form-control" placeholder="https://example.com/product.jpg" value="<?= e($_POST['image_url'] ?? $existingUrlValue) ?>">
            <div class="form-text">Optional: Paste an external image URL if you are not uploading a file.</div>
          </div>
        </div>

        <?php if ($user['role'] === 'admin'): ?>
          <div class="mb-4 p-3 bg-light rounded border">
            <label class="form-label fw-semibold text-danger"><i class="bi bi-shield-lock me-1"></i>Admin Moderation Status</label>
            <select name="status" class="form-select">
              <option value="pending" <?= ($product['status'] === 'pending') ? 'selected' : '' ?>>Pending Review</option>
              <option value="approved" <?= ($product['status'] === 'approved') ? 'selected' : '' ?>>Approved (Active in Shop)</option>
              <option value="rejected" <?= ($product['status'] === 'rejected') ? 'selected' : '' ?>>Rejected</option>
            </select>
          </div>
        <?php endif; ?>

        <div class="d-flex gap-2">
          <button type="submit" class="btn btn-primary px-4"><i class="bi bi-check2 me-1"></i>Save Changes</button>
          <a href="<?= BASE_URL ?>/dashboard.php" class="btn btn-outline-secondary">Cancel</a>
          <a href="<?= BASE_URL ?>/product_delete.php?id=<?= $id ?>" class="btn btn-outline-danger ms-auto" onclick="return confirm('Are you sure you want to delete this product?');">
            <i class="bi bi-trash me-1"></i>Delete
          </a>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
function previewSelectedImage(input) {
  const container = document.getElementById('imagePreviewContainer');
  const preview = document.getElementById('imagePreview');
  if (input.files && input.files[0]) {
    const reader = new FileReader();
    reader.onload = function(e) {
      preview.src = e.target.result;
      container.classList.remove('d-none');
    };
    reader.readAsDataURL(input.files[0]);
  } else {
    container.classList.add('d-none');
    preview.src = '';
  }
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
