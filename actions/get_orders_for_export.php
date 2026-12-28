<?php
require_once '../config/db.php';
header('Content-Type: application/json');
date_default_timezone_set('Asia/Ho_Chi_Minh');

try {
    $fromDate = trim($_GET['from_date'] ?? date('Y-m-01'));
    $toDate   = trim($_GET['to_date'] ?? date('Y-m-d'));
    $search   = trim($_GET['search'] ?? '');

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
        $fromDate = date('Y-m-01');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
        $toDate = date('Y-m-d');
    }

    $from = $fromDate . ' 00:00:00';
    $to   = date('Y-m-d', strtotime($toDate . ' +1 day')) . ' 00:00:00';

    $conditions = ['o.created_at >= ?', 'o.created_at < ?'];
    $params = [$from, $to];

    if ($search !== '') {
        $like = '%' . $search . '%';
        $conditions[] = '(o.invoice_no LIKE ? OR o.customer_name LIKE ? OR c.name LIKE ? OR o.address LIKE ?)';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $whereSql = implode(' AND ', $conditions);
    $sql = "SELECT o.*, c.name AS customer_name_real, c.phone AS customer_phone
            FROM orders o
            LEFT JOIN customers c ON o.customer_id = c.id
            WHERE $whereSql
            ORDER BY o.created_at DESC, o.id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $orders = $stmt->fetchAll();

    // Lấy toàn bộ chi tiết hóa đơn trong 1 truy vấn duy nhất (tránh N+1)
    $itemsByOrder = [];
    if (!empty($orders)) {
        $orderIds = array_map(static fn($o) => (int)$o['id'], $orders);
        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
        $itemSql = "SELECT oi.*, p.sku
                    FROM order_items oi
                    LEFT JOIN products p ON oi.product_id = p.id
                    WHERE oi.order_id IN ($placeholders)
                    ORDER BY oi.order_id ASC, oi.id ASC";
        $itemStmt = $pdo->prepare($itemSql);
        $itemStmt->execute($orderIds);
        foreach ($itemStmt->fetchAll() as $it) {
            $oid = (int)$it['order_id'];
            $itemsByOrder[$oid][] = [
                'product_id'      => (int)$it['product_id'],
                'sku'             => (string)($it['sku'] ?? ''),
                'name'            => (string)$it['name'],
                'unit'            => (string)($it['unit'] ?? ''),
                'quantity'        => (float)$it['quantity'],
                'cost_price'      => (float)$it['cost_price'],
                'selling_price_1' => (float)$it['selling_price_1'],
                'selling_price_2' => (float)$it['selling_price_2'],
                'choice'          => ((int)($it['choice'] ?? 1) === 2) ? 2 : 1,
                'subtotal'        => (float)$it['subtotal'],
            ];
        }
    }

    $result = [];
    foreach ($orders as $o) {
        $oid = (int)$o['id'];
        $custName = ($o['customer_name'] !== null && $o['customer_name'] !== '')
            ? (string)$o['customer_name']
            : (string)($o['customer_name_real'] ?? '');
        $result[] = [
            'id'             => $oid,
            'invoice_no'     => (string)$o['invoice_no'],
            'created_at'     => (string)$o['created_at'],
            'date_custom'    => (string)($o['date_custom'] ?? ''),
            'customer_id'    => $o['customer_id'] !== null ? (int)$o['customer_id'] : null,
            'customer_name'  => $custName,
            'customer_phone' => (string)($o['customer_phone'] ?? ''),
            'address'        => (string)($o['address'] ?? ''),
            'total_amount'   => (float)$o['total_amount'],
            'discount'       => (float)($o['discount'] ?? 0),
            'final_amount'   => (float)$o['final_amount'],
            'profit_amount'  => (float)$o['profit_amount'],
            'extra_label_1'  => (string)($o['extra_label_1'] ?? ''),
            'extra_value_1'  => (float)($o['extra_value_1'] ?? 0),
            'extra_label_2'  => (string)($o['extra_label_2'] ?? ''),
            'debt_amount'    => (float)($o['debt_amount'] ?? 0),
            'extra_label_3'  => (string)($o['extra_label_3'] ?? ''),
            'paid_amount'    => (float)($o['paid_amount'] ?? 0),
            'items'          => $itemsByOrder[$oid] ?? [],
        ];
    }

    echo json_encode([
        'status'    => 'success',
        'from_date' => $fromDate,
        'to_date'   => $toDate,
        'orders'    => $result,
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
