<?php
require_once __DIR__ . '/includes/config.php';
require_role(['seller', 'admin']);

$user = current_user();
$id = (int)($_GET['id'] ?? 0);

if ($id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->execute([$id]);
    $product = $stmt->fetch();

    if ($product) {
        if ($user['role'] === 'admin' || (int)$product['seller_id'] === (int)$user['id']) {
            $deleteStmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
            $deleteStmt->execute([$id]);
            header('Location: ' . BASE_URL . '/dashboard.php?deleted=1');
            exit;
        } else {
            http_response_code(403);
            exit('You do not have permission to delete this product.');
        }
    }
}

header('Location: ' . BASE_URL . '/dashboard.php');
exit;
