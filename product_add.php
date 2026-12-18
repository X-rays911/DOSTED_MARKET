<?php
require_once __DIR__ . '/includes/config.php';
require_role('seller');

$user = current_user();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $cat = trim($_POST['category'] ?? '');
    $price = (float)($_POST['price'] ?? 0);
    $stock = (int)($_POST['stock'] ?? 0);
    $imageUrl = trim($_POST['image_url'] ?? '');

    // Handle high quality picture upload
    $uploadResult = upload_product_image('image_file');

    if ($uploadResult['error']) {
        $error = $uploadResult['error'];
    } elseif ($imageUrl !== '' && (!filter_var($imageUrl, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $imageUrl))) {
        $error = 'Please enter a valid HTTP or HTTPS image URL.';
    } elseif ($name === '' || $cat === '' || $price <= 0 || $stock < 0) {
        $error = 'Please complete all required fields with a valid price and non-negative stock quantity.';
    } else {
        // Use uploaded image file if provided, otherwise fallback to optional image URL
        $finalImage = $uploadResult['path'] ?: ($imageUrl ?: null);

        $stmt = $pdo->prepare("
            INSERT INTO products (seller_id, name, description, category, price, stock, image_url, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
        ");
        $stmt->execute([
            $user['id'],
            $name,
            $desc,
            $cat,
            $price,
            $stock,
            $finalImage
        ]);
        header('Location: ' . BASE_URL . '/dashboard.php?added=1');
        exit;
    }
}

$page_title = 'List New Product';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-8">
    <div class="form-panel">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
          <a href="<?= BASE_URL ?>/dashboard.php" class="text-secondary small text-decoration-none">
            <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
          </a>
          <h1 class="h3 fw-bold mb-0 mt-1">List a New Product</h1>
        </div>
      </div>
      <p class="text-secondary mb-4">
        All new listings are immediately submitted for administrator approval before appearing in the marketplace.
      </p>

      <?php if ($error): ?>
        <div class="alert alert-danger mb-4"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" enctype="multipart/form-data">
        <div class="mb-3">
          <label class="form-label fw-semibold">Product Name *</label>
          <input type="text" name="name" class="form-control" placeholder="e.g. Samsung 55-inch Crystal UHD 4K Smart TV" value="<?= e($_POST['name'] ?? '') ?>" required>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="form-label fw-semibold">Category *</label>
            <input type="text" name="category" list="categoryOptions" class="form-control" placeholder="e.g. Electronics, Fashion" value="<?= e($_POST['category'] ?? '') ?>" required>
            <datalist id="categoryOptions">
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
            <input type="number" step="0.01" min="0.01" name="price" class="form-control" placeholder="0.00" value="<?= e($_POST['price'] ?? '') ?>" required>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold">Available Stock *</label>
            <input type="number" min="0" name="stock" class="form-control" placeholder="10" value="<?= e($_POST['stock'] ?? '1') ?>" required>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">Product Description</label>
          <textarea name="description" class="form-control" rows="4" placeholder="Detail specifications, warranty terms, condition, and key features..."><?= e($_POST['description'] ?? '') ?></textarea>
        </div>

        <!-- Product Picture & Image URL Card -->
        <div class="card p-3 mb-4 bg-light border rounded-3">
          <label class="form-label fw-bold mb-1">
            <i class="bi bi-camera-fill text-primary me-1"></i>Product Picture
          </label>
          <p class="text-secondary small mb-3">Upload a quality photo of the product. High-resolution photos attract more buyers.</p>

          <div class="mb-3">
            <label class="form-label small fw-semibold">Upload Picture from Device (Recommended)</label>
            <input type="file" name="image_file" id="imageFileInput" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif" onchange="previewSelectedImage(this)">
            <div class="form-text">Supported formats: JPG, PNG, WEBP, GIF (up to 8MB).</div>
          </div>

          <!-- Live Image Preview -->
          <div id="imagePreviewContainer" class="mb-3 d-none">
            <div class="small fw-semibold text-secondary mb-1">Selected Picture Preview:</div>
            <div class="p-2 bg-white rounded border d-inline-block">
              <img id="imagePreview" src="" alt="Picture Preview" class="rounded" style="max-height: 180px; max-width: 100%; object-fit: contain;">
            </div>
          </div>

          <div class="d-flex align-items-center my-2">
            <hr class="flex-grow-1 my-0">
            <span class="px-3 text-secondary small fw-bold">OR</span>
            <hr class="flex-grow-1 my-0">
          </div>

          <div>
            <label class="form-label small fw-semibold">Product Image URL (Optional)</label>
            <input type="url" name="image_url" id="imageUrlInput" class="form-control" placeholder="https://example.com/images/product.jpg" value="<?= e($_POST['image_url'] ?? '') ?>">
            <div class="form-text">You can optionally paste an external image URL if you prefer not to upload a file directly.</div>
          </div>
        </div>

        <div class="d-flex gap-2">
          <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold">
            <i class="bi bi-cloud-upload me-1"></i>Submit for Review
          </button>
          <a href="<?= BASE_URL ?>/dashboard.php" class="btn btn-outline-secondary">Cancel</a>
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
