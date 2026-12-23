<?php
require_once '../config/db.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $product_id = $_POST['product_id'] ?? null;
    $quantity = $_POST['quantity'] ?? null;
    $note = $_POST['note'] ?? 'Điều chỉnh tồn kho';

    if (!$product_id || $quantity === null || $quantity === '' || !is_numeric($quantity) || (float)$quantity < 0) {
        echo json_encode(['status' => 'error', 'message' => 'Dữ liệu không hợp lệ!']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        // 1. Cập nhật số lượng trong bảng products
        $sqlUp = "UPDATE products SET stock_quantity = ? WHERE id = ?";
        $pdo->prepare($sqlUp)->execute([(float)$quantity, $product_id]);

        // 2. Ghi lịch sử điều chỉnh vào bảng inventory_log
        $sqlLog = "INSERT INTO inventory_log (product_id, type, quantity, note) VALUES (?, 'adjustment', ?, ?)";
        $pdo->prepare($sqlLog)->execute([$product_id, (float)$quantity, $note]);

        $pdo->commit();
        echo json_encode(['status' => 'success', 'message' => 'Cập nhật tồn kho thành công!']);

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['status' => 'error', 'message' => 'Lỗi: ' . $e->getMessage()]);
    }
}
?>