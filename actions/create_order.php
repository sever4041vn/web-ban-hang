<?php
require_once '../config/db.php';
header('Content-Type: application/json');
date_default_timezone_set('Asia/Ho_Chi_Minh');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $customer = json_decode($_POST["customer"] ?? '{}', true);
    $items = json_decode($_POST["items"] ?? '[]', true);
    $order = json_decode($_POST["order"] ?? '{}', true);

    if (empty($items)) {
        echo json_encode(['status' => 'error', 'message' => "Vui lòng nhập đủ trường thông tin"]);
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Sinh mã hóa đơn dựa trên số thứ tự lớn nhất trong ngày để tránh trùng khi xóa đơn hoặc tạo đồng thời
        $prefix = "HD-" . date("Ymd") . "-";
        $sqlLastInvoice = "SELECT invoice_no FROM orders WHERE invoice_no LIKE ? ORDER BY invoice_no DESC LIMIT 1 FOR UPDATE";
        $stmtLastInvoice = $pdo->prepare($sqlLastInvoice);
        $stmtLastInvoice->execute([$prefix . '%']);
        $lastInvoice = $stmtLastInvoice->fetchColumn();

        $nextSeq = 1;
        if ($lastInvoice) {
            $parts = explode('-', $lastInvoice);
            $nextSeq = ((int)end($parts)) + 1;
        }
        $invoice_no = $prefix . sprintf('%04d', $nextSeq);

        // Kiểm tra customer_id hợp lệ để tránh lỗi khóa ngoại nếu chưa có bản ghi mặc định
        $customer_id = !empty($customer["customer_id"]) ? (int)$customer["customer_id"] : null;
        if ($customer_id !== null) {
            $chkCust = $pdo->prepare("SELECT id FROM customers WHERE id = ?");
            $chkCust->execute([$customer_id]);
            if (!$chkCust->fetchColumn()) {
                $customer_id = null;
            }
        }

        $total_amount = 0.0;
        $cost_amount = 0.0;
        // Duyệt qua thông tin từng sản phẩm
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
        // Lưu đơn hàng (truyền date_custom = '' để tương thích MySQL Strict Mode)
        $sqlOrder = "INSERT INTO orders (invoice_no, customer_id, customer_name, address, total_amount, final_amount, profit_amount, extra_label_1, extra_value_1, extra_label_2, debt_amount, extra_label_3, paid_amount, date_custom) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '')";
        $stmtOrder = $pdo->prepare($sqlOrder);
        $stmtOrder->execute([
            $invoice_no, $customer_id, $customer["customer_name"], 
            $customer["address"], $total_amount, $final_amount, $profit_amount, 
            $order["extra_label_1"], $extra_value_1, $order["extra_label_2"], $debt_amount, $order["extra_label_3"], $paid_amount
        ]);
        $order_id = $pdo->lastInsertId();

        // Lưu thông tin sản phẩm trong hóa đơn
        $stmtItem = $pdo->prepare("INSERT INTO order_items (order_id, product_id, name, unit, quantity, cost_price, selling_price_1, selling_price_2, choice, subtotal) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        // Trừ trong kho
        $stmtStock = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?");
        // Ghi nhật ký trong kho
        $stmtLog = $pdo->prepare("INSERT INTO inventory_log (product_id, type, quantity, reference_id, note) VALUES (?, 'export', ?, ?, ?)");

        $note = "Xuất kho: $invoice_no";

        foreach ($items as $item) {
            $choice = ((int)($item["choice"] ?? 1) === 2) ? 2 : 1;
            $qty = (float)($item['quantity'] ?? 0);
            $cost = (float)($item['cost_price'] ?? 0);
            $p1 = (float)($item['selling_prices'][0] ?? 0);
            $p2 = (float)($item['selling_prices'][1] ?? 0);
            $subtotal = $qty * ($choice === 2 ? $p2 : $p1);
            
            $stmtItem->execute([$order_id, $item['product_id'], $item['name'], $item['unit'], $qty, $cost, $p1, $p2, $choice, $subtotal]);
            $stmtStock->execute([$qty, $item['product_id']]);
            $stmtLog->execute([$item['product_id'], $qty, $order_id, $note]);
        }

        $pdo->commit();
        echo json_encode(['status' => 'success', 'message' => 'Thành công!', 'invoice_no' => $invoice_no]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}