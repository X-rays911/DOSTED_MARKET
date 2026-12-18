<?php
require_once __DIR__ . '/includes/config.php';

if (logged_in()) {
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

$error = '';
$redirect = trim($_GET['redirect'] ?? $_POST['redirect'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'    => (int)$user['id'],
            'name'  => $user['full_name'],
            'email' => $user['email'],
            'role'  => $user['role']
        ];

        // Safe redirect (relative internal paths only)
        $cleanRedirect = ltrim($redirect, '/');
        if ($redirect !== '' && !preg_match('#^(?:https?:)?//#i', $redirect) && !str_contains($cleanRedirect, '..')) {
            header('Location: ' . BASE_URL . '/' . $cleanRedirect);
        } else {
            header('Location: ' . BASE_URL . '/dashboard.php');
        }
        exit;
    }

    $error = 'Incorrect email address or password.';
}

$page_title = 'Login';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-5 col-md-8">
    <div class="form-panel">
      <div class="text-center mb-4">
        <i class="bi bi-person-circle display-4 text-primary"></i>
        <h1 class="h3 fw-bold mt-2">Welcome Back</h1>
        <p class="text-secondary small">Log in to manage orders, track delivery, or access your seller store.</p>
      </div>

      <?php if (isset($_GET['registered'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
          <i class="bi bi-check-circle me-1"></i>Account created successfully! You can now log in.
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endif; ?>

      <?php if ($error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post">
        <?php if ($redirect !== ''): ?>
          <input type="hidden" name="redirect" value="<?= e($redirect) ?>">
        <?php endif; ?>

        <div class="mb-3">
          <label class="form-label fw-semibold">Email Address</label>
          <input type="email" name="email" id="emailInput" class="form-control" placeholder="name@example.com" value="<?= e($_POST['email'] ?? '') ?>" required>
        </div>

        <div class="mb-4">
          <div class="d-flex justify-content-between">
            <label class="form-label fw-semibold">Password</label>
          </div>
          <input type="password" name="password" id="passwordInput" class="form-control" placeholder="••••••••" required>
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
          <i class="bi bi-box-arrow-in-right me-1"></i>Log In
        </button>
      </form>

      <div class="text-center mt-3 pt-3 border-top">
        <p class="small text-secondary mb-0">Don't have an account? <a href="<?= BASE_URL ?>/register.php" class="fw-semibold text-primary">Create one here</a></p>
      </div>

      <!-- Demo Accounts Card -->
      <div class="mt-4 p-3 bg-light rounded-3 border">
        <div class="small fw-bold text-secondary text-uppercase mb-2"><i class="bi bi-key-fill text-warning me-1"></i>Demo Accounts (Quick Test)</div>
        <div class="d-flex flex-wrap gap-1 mb-2">
          <button type="button" class="btn btn-sm btn-outline-dark" onclick="fillDemo('admin@dosted.com','admin12345')">Admin</button>
          <button type="button" class="btn btn-sm btn-outline-primary" onclick="fillDemo('seller@dosted.com','seller12345')">Seller</button>
          <button type="button" class="btn btn-sm btn-outline-success" onclick="fillDemo('customer@dosted.com','customer12345')">Customer</button>
          <button type="button" class="btn btn-sm btn-outline-info" onclick="fillDemo('delivery@dosted.com','delivery12345')">Delivery</button>
        </div>
        <div class="small text-muted" style="font-size:0.75rem;">Click any role to autofill credentials for testing.</div>
      </div>
    </div>
  </div>
</div>

<script>
function fillDemo(email, pass) {
  document.getElementById('emailInput').value = email;
  document.getElementById('passwordInput').value = pass;
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
