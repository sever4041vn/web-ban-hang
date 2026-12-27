<?php
require_once '../config/db.php';
header('Content-Type: application/json');
date_default_timezone_set('Asia/Ho_Chi_Minh');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $invoice_no = $_POST["invoice_no"] ?? '';
    $customer = json_decode($_POST["customer"] ?? '{}', true);
    $items = json_decode($_POST["items"] ?? '[]', true);
    $order = json_decode($_POST["order"] ?? '{}', true);

    if (empty($items)) {
        echo json_encode(['status' => 'error', 'message' => "Vui lòng nhập đủ trường thông tin"]);
        exit;
    }

    try {
        $pdo->beginTransaction();

        // 1. Lấy ID và khóa dòng đơn hàng (FOR UPDATE) tránh 2 request sửa chạy chồng nhau
        $stmtOrder = $pdo->prepare("SELECT id FROM orders WHERE invoice_no = ? FOR UPDATE");
        $stmtOrder->execute([$invoice_no]);
        $orderRow = $stmtOrder->fetch(PDO::FETCH_ASSOC);
        
        if (!$orderRow) {
            throw new Exception("Không tìm thấy hóa đơn");
        }
        $order_id = $orderRow["id"];

        // Kiểm tra customer_id hợp lệ để tránh lỗi khóa ngoại
        $customer_id = !empty($customer["customer_id"]) ? (int)$customer["customer_id"] : null;
        if ($customer_id !== null) {
            $chkCust = $pdo->prepare("SELECT id FROM customers WHERE id = ?");
            $chkCust->execute([$customer_id]);
            if (!$chkCust->fetchColumn()) {
                $customer_id = null;
            }
        }

        // 2. 
        // 2.1 Trả về kho
        $stmtRestoreStock = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?");
        // 2.2 Lấy từ kho
        $stmtReduceStock  = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?");
        // 2.3 Thêm từng sản phẩm vào đơn hàng
        $stmtInsertItem   = $pdo->prepare("INSERT INTO order_items (order_id, product_id, name, unit, quantity, cost_price, selling_price_1, selling_price_2, choice, subtotal) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        // 2.4 Nhật ký kho
        $stmtLog          = $pdo->prepare("INSERT INTO inventory_log (product_id, type, quantity, reference_id, note) VALUES (?, 'export', ?, ?, ?)");

        // 3. Trả kho từ các sản phẩm cũ
        $stmtOldItems = $pdo->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
        $stmtOldItems->execute([$order_id]);
        while ($item = $stmtOldItems->fetch(PDO::FETCH_ASSOC)) {
            $stmtRestoreStock->execute([$item['quantity'], $item['product_id']]);
        }

        // 4. Bỏ các sản phẩm cũ
        $pdo->prepare("DELETE FROM order_items WHERE order_id = ?")->execute([$order_id]);

        // 5. Tính tiền hóa đơn (giữ nguyên logic final_amount như hiện tại, ép kiểu float tránh lỗi PHP 8.2 khi ô trống)
        $total_amount = 0.0;
        $cost_amount = 0.0;
        foreach ($items as $item) {
            $choiceIndex = ((int)($item["choice"] ?? 1) === 2) ? 1 : 0;
            $qty = (float)($item['quantity'] ?? 0);
            $price = (float)($item['selling_prices'][$choiceIndex] ?? 0);
            $cost = (float)($item['cost_price'] ?? 0);
            $total_amount += $qty * $price;
            $cost_amount += $qty * $cost;
        }
        $paid_amount = (float)($order["paid_amount"] ?? 0);
        $extra_value_1 = (float)($order["extra_value_1"] ?? 0);
        $debt_amount = (float)($order["debt_amount"] ?? 0);
        $final_amount = $total_amount - $paid_amount;
        $profit_amount = $total_amount - $cost_amount;

        $sqlUpdateOrder = "UPDATE orders SET customer_id = ?, customer_name = ?, address = ?, total_amount = ?, final_amount = ?, profit_amount = ?, extra_label_1 = ?, extra_value_1 = ?, extra_label_2 = ?, debt_amount = ?, extra_label_3 = ?, paid_amount = ? WHERE id = ?";
        $pdo->prepare($sqlUpdateOrder)->execute([
            $customer_id, $customer["customer_name"], $customer["address"], 
            $total_amount, $total_amount, $profit_amount, 
            $order["extra_label_1"], $extra_value_1, $order["extra_label_2"], 
            $debt_amount, 
            $order["extra_label_3"], $paid_amount, $order_id
        ]);

        // 6. Thêm sản phẩm vào đơn hàng
        $note = "Cập nhật hóa đơn: $invoice_no";
        foreach ($items as $item) {
            $choice = ((int)($item["choice"] ?? 1) === 2) ? 2 : 1;
            $qty = (float)($item['quantity'] ?? 0);
            $cost = (float)($item['cost_price'] ?? 0);
            $p1 = (float)($item['selling_prices'][0] ?? 0);
            $p2 = (float)($item['selling_prices'][1] ?? 0);
            $subtotal = $qty * ($choice === 2 ? $p2 : $p1);

            // Insert Item
            $stmtInsertItem->execute([$order_id, $item['product_id'], $item['name'], $item['unit'], $qty, $cost, $p1, $p2, $choice, $subtotal]);

            // Reduce Stock
            $stmtReduceStock->execute([$qty, $item['product_id']]);

            // Log change
            $stmtLog->execute([$item['product_id'], $qty, $order_id, $note]);
        }

        $pdo->commit();
        echo json_encode(['status' => 'success', 'message' => 'Cập nhật hóa đơn thành công!', 'invoice_no' => $invoice_no]);

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}