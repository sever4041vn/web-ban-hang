<?php
require_once '../config/db.php';
require_once './libs/SimpleXlsxWriter.php';
date_default_timezone_set('Asia/Ho_Chi_Minh');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die('Phương thức không hợp lệ.');
}

$rawIds = $_POST['order_ids'] ?? '[]';
$orderIds = json_decode($rawIds, true);
$format = strtolower(trim($_POST['format'] ?? 'xlsx'));
$fromDate = preg_replace('/[^0-9-]/', '', $_POST['from_date'] ?? '');
$toDate   = preg_replace('/[^0-9-]/', '', $_POST['to_date'] ?? '');

if (!is_array($orderIds) || empty($orderIds)) {
    http_response_code(400);
    die('Vui lòng chọn ít nhất 1 hóa đơn để xuất.');
}

$orderIds = array_values(array_unique(array_filter(array_map('intval', $orderIds), static fn($id) => $id > 0)));
if (empty($orderIds)) {
    http_response_code(400);
    die('Danh sách hóa đơn không hợp lệ.');
}

try {
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $sql = "SELECT o.*, c.name AS customer_name_real, c.phone AS customer_phone
            FROM orders o
            LEFT JOIN customers c ON o.customer_id = c.id
            WHERE o.id IN ($placeholders)
            ORDER BY o.created_at ASC, o.id ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($orderIds);
    $orders = $stmt->fetchAll();

    if (empty($orders)) {
        http_response_code(404);
        die('Không tìm thấy hóa đơn phù hợp để xuất.');
    }

    $foundIds = array_map(static fn($o) => (int)$o['id'], $orders);
    $itemPlaceholders = implode(',', array_fill(0, count($foundIds), '?'));
    $itemSql = "SELECT oi.*, p.sku
                FROM order_items oi
                LEFT JOIN products p ON oi.product_id = p.id
                WHERE oi.order_id IN ($itemPlaceholders)
                ORDER BY oi.order_id ASC, oi.id ASC";
    $itemStmt = $pdo->prepare($itemSql);
    $itemStmt->execute($foundIds);

    $itemsByOrder = [];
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

    $exportOrders = [];
    foreach ($orders as $o) {
        $oid = (int)$o['id'];
        $custName = ($o['customer_name'] !== null && $o['customer_name'] !== '')
            ? (string)$o['customer_name']
            : (string)($o['customer_name_real'] ?? '');
        $exportOrders[] = [
            'invoice_no'     => (string)$o['invoice_no'],
            'created_at'     => (string)$o['created_at'],
            'date_custom'    => (string)($o['date_custom'] ?? ''),
            'customer_name'  => $custName,
            'customer_phone' => (string)($o['customer_phone'] ?? ''),
            'address'        => (string)($o['address'] ?? ''),
            'total_amount'   => (float)$o['total_amount'],
            'discount'       => (float)($o['discount'] ?? 0),
            'final_amount'   => (float)$o['final_amount'],
            'profit_amount'  => (float)$o['profit_amount'],
            'extra_label_1'  => (string)($o['extra_label_1'] ?? ''),
            'extra_value_1'  => (float)($o['extra_value_1'] ?? 0),
            'extra_label_3'  => (string)($o['extra_label_3'] ?? ''),
            'paid_amount'    => (float)($o['paid_amount'] ?? 0),
            'extra_label_2'  => (string)($o['extra_label_2'] ?? ''),
            'debt_amount'    => (float)($o['debt_amount'] ?? 0),
            'items'          => $itemsByOrder[$oid] ?? [],
        ];
    }

    $rangeSuffix = ($fromDate !== '' && $toDate !== '')
        ? "{$fromDate}_den_{$toDate}"
        : date('Ymd_His');

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if ($format === 'json') {
        $payload = [
            'version'     => 1,
            'exported_at' => date('Y-m-d H:i:s'),
            'from_date'   => $fromDate,
            'to_date'     => $toDate,
            'order_count' => count($exportOrders),
            'orders'      => $exportOrders,
        ];
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $fileName = "HoaDon_{$rangeSuffix}.json";

        header('Content-Type: application/json; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Content-Length: ' . strlen($json));
        header('Cache-Control: max-age=0');
        echo $json;
        exit;
    }

    // Xuất Excel (.xlsx) gồm 2 sheet: HoaDon + ChiTietHoaDon (có thể đọc & nhập ngược lại hệ thống)
    $xlsx = new SimpleXlsxWriter('HoaDon', 'landscape');
    $xlsx->setColumnWidths([
        1  => 18, // Mã hóa đơn
        2  => 20, // Ngày tạo
        3  => 24, // Ngày in tùy chỉnh
        4  => 24, // Khách hàng
        5  => 15, // SĐT khách
        6  => 26, // Địa chỉ
        7  => 15, // Tổng tiền hàng
        8  => 13, // Chiết khấu
        9  => 15, // Tổng toa hàng
        10 => 15, // Lợi nhuận
        11 => 22, // Nhãn nợ trước
        12 => 15, // Tiền nợ trước
        13 => 18, // Nhãn đã trả
        14 => 15, // Đã thanh toán
        15 => 22, // Nhãn còn lại
        16 => 16, // Cần thanh toán
    ]);

    $orderHeaders = [
        'Mã hóa đơn', 'Ngày tạo', 'Ngày in tùy chỉnh', 'Khách hàng', 'SĐT khách', 'Địa chỉ',
        'Tổng tiền hàng', 'Chiết khấu', 'Tổng toa hàng', 'Lợi nhuận',
        'Nhãn nợ trước', 'Tiền nợ trước', 'Nhãn đã trả', 'Đã thanh toán',
        'Nhãn còn lại', 'Cần thanh toán',
    ];
    $xlsx->setRowHeight(1, 22);
    foreach ($orderHeaders as $idx => $label) {
        $xlsx->setCell(1, $idx + 1, $label, SimpleXlsxWriter::STYLE_TABLE_HEADER, 's');
    }

    $r = 1;
    foreach ($exportOrders as $o) {
        $r++;
        $xlsx->setCell($r, 1, $o['invoice_no'], SimpleXlsxWriter::STYLE_CELL_CENTER, 's');
        $xlsx->setCell($r, 2, $o['created_at'], SimpleXlsxWriter::STYLE_CELL_CENTER, 's');
        $xlsx->setCell($r, 3, $o['date_custom'], SimpleXlsxWriter::STYLE_CELL_LEFT, 's');
        $xlsx->setCell($r, 4, $o['customer_name'], SimpleXlsxWriter::STYLE_CELL_LEFT, 's');
        $xlsx->setCell($r, 5, $o['customer_phone'], SimpleXlsxWriter::STYLE_CELL_CENTER, 's');
        $xlsx->setCell($r, 6, $o['address'], SimpleXlsxWriter::STYLE_CELL_LEFT, 's');
        $xlsx->setCell($r, 7, $o['total_amount'], SimpleXlsxWriter::STYLE_CELL_MONEY, 'n');
        $xlsx->setCell($r, 8, $o['discount'], SimpleXlsxWriter::STYLE_CELL_MONEY, 'n');
        $xlsx->setCell($r, 9, $o['final_amount'], SimpleXlsxWriter::STYLE_CELL_MONEY, 'n');
        $xlsx->setCell($r, 10, $o['profit_amount'], SimpleXlsxWriter::STYLE_CELL_MONEY, 'n');
        $xlsx->setCell($r, 11, $o['extra_label_1'], SimpleXlsxWriter::STYLE_CELL_LEFT, 's');
        $xlsx->setCell($r, 12, $o['extra_value_1'], SimpleXlsxWriter::STYLE_CELL_MONEY, 'n');
        $xlsx->setCell($r, 13, $o['extra_label_3'], SimpleXlsxWriter::STYLE_CELL_LEFT, 's');
        $xlsx->setCell($r, 14, $o['paid_amount'], SimpleXlsxWriter::STYLE_CELL_MONEY, 'n');
        $xlsx->setCell($r, 15, $o['extra_label_2'], SimpleXlsxWriter::STYLE_CELL_LEFT, 's');
        $xlsx->setCell($r, 16, $o['debt_amount'], SimpleXlsxWriter::STYLE_CELL_MONEY, 'n');
    }

    // Sheet 2: Chi tiết các mặt hàng của từng hóa đơn
    $xlsx->addSheet('ChiTietHoaDon', 'landscape');
    $xlsx->setColumnWidths([
        1  => 18, // Mã hóa đơn
        2  => 18, // Mã SP (SKU)
        3  => 38, // Tên sản phẩm
        4  => 10, // ĐVT
        5  => 10, // Số lượng
        6  => 14, // Giá nhập
        7  => 14, // Đơn giá 1
        8  => 14, // Đơn giá 2
        9  => 13, // Mức giá chọn
        10 => 16, // Thành tiền
    ]);

    $itemHeaders = [
        'Mã hóa đơn', 'Mã SP (SKU)', 'Tên sản phẩm', 'ĐVT', 'Số lượng',
        'Giá nhập', 'Đơn giá 1', 'Đơn giá 2', 'Mức giá chọn', 'Thành tiền',
    ];
    $xlsx->setRowHeight(1, 22);
    foreach ($itemHeaders as $idx => $label) {
        $xlsx->setCell(1, $idx + 1, $label, SimpleXlsxWriter::STYLE_TABLE_HEADER, 's');
    }

    $ir = 1;
    foreach ($exportOrders as $o) {
        foreach ($o['items'] as $it) {
            $ir++;
            $qty = (float)$it['quantity'];
            $isWhole = abs($qty - round($qty)) < 1e-9;
            $qtyStyle = $isWhole ? SimpleXlsxWriter::STYLE_CELL_QTY : SimpleXlsxWriter::STYLE_CELL_QTY_DEC;

            $xlsx->setCell($ir, 1, $o['invoice_no'], SimpleXlsxWriter::STYLE_CELL_CENTER, 's');
            $xlsx->setCell($ir, 2, $it['sku'], SimpleXlsxWriter::STYLE_CELL_CENTER, 's');
            $xlsx->setCell($ir, 3, $it['name'], SimpleXlsxWriter::STYLE_CELL_LEFT, 's');
            $xlsx->setCell($ir, 4, $it['unit'], SimpleXlsxWriter::STYLE_CELL_CENTER, 's');
            $xlsx->setCell($ir, 5, $isWhole ? (int)round($qty) : $qty, $qtyStyle, 'n');
            $xlsx->setCell($ir, 6, $it['cost_price'], SimpleXlsxWriter::STYLE_CELL_MONEY, 'n');
            $xlsx->setCell($ir, 7, $it['selling_price_1'], SimpleXlsxWriter::STYLE_CELL_MONEY, 'n');
            $xlsx->setCell($ir, 8, $it['selling_price_2'], SimpleXlsxWriter::STYLE_CELL_MONEY, 'n');
            $xlsx->setCell($ir, 9, (int)$it['choice'], SimpleXlsxWriter::STYLE_CELL_CENTER, 'n');
            $xlsx->setCell($ir, 10, $it['subtotal'], SimpleXlsxWriter::STYLE_CELL_MONEY, 'n');
        }
    }

    $binary = $xlsx->toBinary();
    $fileName = "HoaDon_{$rangeSuffix}.xlsx";

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    header('Content-Length: ' . strlen($binary));
    header('Cache-Control: max-age=0');
    echo $binary;
    exit;
} catch (Exception $e) {
    http_response_code(500);
    die('Lỗi xuất hóa đơn: ' . $e->getMessage());
}
