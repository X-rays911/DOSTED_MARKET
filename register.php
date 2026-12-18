<?php
require_once __DIR__ . '/includes/config.php';

if (logged_in()) {
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

$error = '';
$selectedRole = (($_GET['role'] ?? '') === 'seller') ? 'seller' : 'customer';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $role = (($_POST['role'] ?? 'customer') === 'seller') ? 'seller' : 'customer';
    $password = $_POST['password'] ?? '';

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
        $error = 'Please enter your full name, a valid email address, and a secure password of at least 8 characters.';
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO users (full_name, email, phone, password_hash, role)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $name,
                $email,
                $phone ?: null,
                password_hash($password, PASSWORD_DEFAULT),
                $role
            ]);
            header('Location: ' . BASE_URL . '/login.php?registered=1');
            exit;
        } catch (PDOException $e) {
            if ($e->getCode() === '23000' || str_contains($e->getMessage(), 'Duplicate')) {
                $error = 'An account with that email address already exists. Please log in instead.';
            } else {
                $error = 'Registration failed. Please try again.';
            }
        }
    }
}

$page_title = 'Create an Account';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-6 col-md-8">
    <div class="form-panel">
      <div class="text-center mb-4">
        <i class="bi bi-person-plus-fill display-4 text-primary"></i>
        <h1 class="h3 fw-bold mt-2">Join DOSTED MARKET</h1>
        <p class="text-secondary small">Create an account to shop, track your deliveries, or start selling across Ghana.</p>
      </div>

      <?php if ($error): ?>
        <div class="alert alert-danger mb-4"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post">
        <div class="mb-3">
          <label class="form-label fw-semibold">Account Purpose *</label>
          <div class="row g-2">
            <div class="col-6">
              <input type="radio" class="btn-check" name="role" id="roleCustomer" value="customer" <?= ($selectedRole !== 'seller') ? 'checked' : '' ?>>
              <label class="btn btn-outline-primary w-100 py-2" for="roleCustomer">
                <i class="bi bi-cart me-1"></i>I want to Buy
              </label>
            </div>
            <div class="col-6">
              <input type="radio" class="btn-check" name="role" id="roleSeller" value="seller" <?= ($selectedRole === 'seller') ? 'checked' : '' ?>>
              <label class="btn btn-outline-primary w-100 py-2" for="roleSeller">
                <i class="bi bi-shop me-1"></i>I want to Sell
              </label>
            </div>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">Full Name / Business Name *</label>
          <input type="text" name="full_name" class="form-control" placeholder="e.g. Kwame Mensah or Accra Gadgets" value="<?= e($_POST['full_name'] ?? '') ?>" required>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">Email Address *</label>
          <input type="email" name="email" class="form-control" placeholder="name@example.com" value="<?= e($_POST['email'] ?? '') ?>" required>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">Phone Number</label>
          <input type="tel" name="phone" class="form-control" placeholder="+233 24 123 4567" value="<?= e($_POST['phone'] ?? '') ?>">
          <div class="form-text">Used for SMS order delivery coordination.</div>
        </div>

        <div class="mb-4">
          <label class="form-label fw-semibold">Password *</label>
          <input type="password" name="password" class="form-control" placeholder="Minimum 8 characters" minlength="8" required>
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
          <i class="bi bi-check-lg me-1"></i>Register Account
        </button>
      </form>

      <div class="text-center mt-3 pt-3 border-top">
        <p class="small text-secondary mb-0">Already registered? <a href="<?= BASE_URL ?>/login.php" class="fw-semibold text-primary">Log in here</a></p>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
