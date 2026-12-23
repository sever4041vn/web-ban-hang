<?php
require_once '../config/db.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $sku = $_POST['sku'] ?? '';
    $name = $_POST['name'] ?? '';
    $id = $_POST['id'] ?? '';

    if ($sku == "" || $name == "" || $id == "") {
        echo json_encode(['status' => 'error', 'message' => "Vui lòng nhập đầy đủ trường thông tin"]);
        die;
    }

    $id = (int)$id;
    $pdo->beginTransaction();
    try {
        // Tìm sản phẩm mặc định (placeholder id = 1 / sku = '0') để giữ nguyên toàn vẹn khóa ngoại cho hóa đơn cũ
        $placeholderStmt = $pdo->query("SELECT id FROM products WHERE sku = '0' OR id = 1 ORDER BY id ASC LIMIT 1");
        $placeholderId = $placeholderStmt->fetchColumn();

        if ($placeholderId && (int)$placeholderId === $id) {
            $pdo->rollBack();
            echo json_encode(['status' => 'error', 'message' => "Không thể xóa sản phẩm mặc định của hệ thống"]);
            die;
        }

        if ($placeholderId) {
            $stmtUpdate = $pdo->prepare("UPDATE `order_items` SET `product_id` = ? WHERE `product_id` = ?");
            $stmtUpdate->execute([(int)$placeholderId, $id]);
        }

        $stmtDelete = $pdo->prepare("DELETE FROM `inventory_log` WHERE `product_id` = ?");
        $stmtDelete->execute([$id]);

        // Xóa sản phẩm
        $delete = $pdo->prepare("DELETE FROM products WHERE id = ?");
        $delete->execute([$id]);

        $pdo->commit();
        echo json_encode(['status' => 'success', 'message' => "Xóa thành công"]);
        die;
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}
?>