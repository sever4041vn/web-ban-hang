<?php
require_once '../config/db.php';
require_once './libs/SimpleXlsxWriter.php';
date_default_timezone_set('Asia/Ho_Chi_Minh');

$invoice_no = trim($_GET['invoice_no'] ?? '');
if ($invoice_no === '') {
    http_response_code(400);
    die('Thiếu mã hóa đơn!');
}

$stmt = $pdo->prepare(
    "SELECT o.*, c.id AS customer_id, c.name AS customer_name_real, c.phone AS customer_phone
     FROM orders o
     LEFT JOIN customers c ON o.customer_id = c.id
     WHERE o.invoice_no = ?"
);
$stmt->execute([$invoice_no]);
$order = $stmt->fetch();

if (!$order) {
    http_response_code(404);
    die('Không tìm thấy hóa đơn!');
}

$itemStmt = $pdo->prepare(
    "SELECT oi.*, p.sku
     FROM order_items oi
     LEFT JOIN products p ON oi.product_id = p.id
     WHERE oi.order_id = ?
     ORDER BY oi.id ASC"
);
$itemStmt->execute([$order['id']]);
$items = $itemStmt->fetchAll();

// Tùy chọn ẩn/hiện đồng bộ với màn hình print_invoice.php
$showDebt   = isset($_GET['show_debt'])   ? ($_GET['show_debt'] === '1')   : ((float)$order['extra_value_1'] != 0);
$showPaid   = isset($_GET['show_paid'])   ? ($_GET['show_paid'] === '1')   : ((float)$order['paid_amount'] != 0);
$showProfit = isset($_GET['show_profit']) ? ($_GET['show_profit'] === '1') : false;
$showNeedPay = $showDebt || $showPaid;

$customerDisplay = ($order['customer_name'] !== null && $order['customer_name'] !== '')
    ? $order['customer_name']
    : ($order['customer_name_real'] ?? '');

$timestamp = strtotime($order['created_at']);
$displayDate = !empty($order['date_custom'])
    ? $order['date_custom']
    : sprintf('Ngày %s tháng %s năm %s', date('d', $timestamp), date('m', $timestamp), date('Y', $timestamp));

$xlsx = new SimpleXlsxWriter('PhieuBanHang');
$xlsx->setColumnWidths([
    1 => 7,   // STT
    2 => 42,  // Tên hàng
    3 => 10,  // ĐVT
    4 => 10,  // SL
    5 => 16,  // Đơn giá
    6 => 18,  // Thành tiền
]);

// Phần đầu phiếu bán hàng
$row = 1;
$xlsx->setRowHeight($row, 22);
$xlsx->setCell($row, 1, 'CÔNG TY TNHH MTV VÀ DV KHÁNH HỒNG', SimpleXlsxWriter::STYLE_COMPANY_TITLE);
$xlsx->mergeCells($row, 1, $row, 6);

$row++;
$xlsx->setRowHeight($row, 19);
$xlsx->setCell($row, 1, 'Chuyên: Cung cấp thiết bị điện nước', SimpleXlsxWriter::STYLE_SUBTITLE);
$xlsx->mergeCells($row, 1, $row, 6);

$row++;
$xlsx->setRowHeight($row, 17);
$xlsx->setCell($row, 1, 'Địa chỉ: 323 Nguyễn Trãi - TP Quảng Ngãi', SimpleXlsxWriter::STYLE_INFO_LEFT);
$xlsx->mergeCells($row, 1, $row, 4);
$xlsx->setCell($row, 5, 'CTY TNHH MTV TM VA DV KHANH HONG', SimpleXlsxWriter::STYLE_INFO_RIGHT);
$xlsx->mergeCells($row, 5, $row, 6);

$row++;
$xlsx->setRowHeight($row, 17);
$xlsx->setCell($row, 1, 'ĐT: 0915 254 385(Hường) - 0989 048 997(Vương)', SimpleXlsxWriter::STYLE_INFO_LEFT);
$xlsx->mergeCells($row, 1, $row, 4);
$xlsx->setCell($row, 5, 'Số TK: 1123456368368, MB BANK', SimpleXlsxWriter::STYLE_INFO_RIGHT);
$xlsx->mergeCells($row, 5, $row, 6);

$row++; // Dòng trống ngăn cách

$row++;
$xlsx->setRowHeight($row, 23);
$xlsx->setCell($row, 1, 'PHIẾU BÁN HÀNG', SimpleXlsxWriter::STYLE_DOC_TITLE);
$xlsx->mergeCells($row, 1, $row, 6);

$row++;
$xlsx->setRowHeight($row, 16);
$xlsx->setCell($row, 1, 'Số hóa đơn: ' . $order['invoice_no'], SimpleXlsxWriter::STYLE_META_CENTER);
$xlsx->mergeCells($row, 1, $row, 6);

$row++;
$xlsx->setRowHeight($row, 20);
$xlsx->setCell($row, 1, 'Khách hàng: ' . $customerDisplay, SimpleXlsxWriter::STYLE_CUSTOMER_INFO);
$xlsx->mergeCells($row, 1, $row, 3);
$xlsx->setCell($row, 4, 'ĐC: ' . ($order['address'] ?? ''), SimpleXlsxWriter::STYLE_CUSTOMER_INFO);
$xlsx->mergeCells($row, 4, $row, 6);

// Tiêu đề bảng hàng hóa
$row++;
$xlsx->setRowHeight($row, 22);
$headers = ['STT', 'Tên hàng', 'ĐVT', 'SL', 'Đơn giá', 'Thành tiền'];
foreach ($headers as $idx => $label) {
    $xlsx->setCell($row, $idx + 1, $label, SimpleXlsxWriter::STYLE_TABLE_HEADER);
}

// Danh sách mặt hàng
$stt = 0;
foreach ($items as $item) {
    $row++;
    $stt++;
    $priceCol = ((int)($item['choice'] ?? 1) === 2) ? 'selling_price_2' : 'selling_price_1';
    $unitPrice = (float)($item[$priceCol] ?? 0);
    $qty = (float)($item['quantity'] ?? 0);
    $subtotal = (float)($item['subtotal'] ?? 0);

    $xlsx->setCell($row, 1, $stt, SimpleXlsxWriter::STYLE_CELL_CENTER, 'n');
    $xlsx->setCell($row, 2, (string)($item['name'] ?? ''), SimpleXlsxWriter::STYLE_CELL_LEFT, 's');
    $xlsx->setCell($row, 3, (string)($item['unit'] ?? ''), SimpleXlsxWriter::STYLE_CELL_CENTER, 's');
    $xlsx->setCell($row, 4, $qty, SimpleXlsxWriter::STYLE_CELL_QTY, 'n');
    $xlsx->setCell($row, 5, $unitPrice, SimpleXlsxWriter::STYLE_CELL_MONEY, 'n');
    $xlsx->setCell($row, 6, $subtotal, SimpleXlsxWriter::STYLE_CELL_MONEY, 'n');
}

// Dòng tổng hợp (giữ nguyên hiển thị final_amount theo đúng print_invoice.php)
$row++;
$xlsx->setRowHeight($row, 20);
$xlsx->setCell($row, 1, 'Tổng toa hàng:', SimpleXlsxWriter::STYLE_SUMMARY_LABEL);
$xlsx->mergeCells($row, 1, $row, 5, SimpleXlsxWriter::STYLE_SUMMARY_LABEL);
$xlsx->setCell($row, 6, (float)$order['final_amount'], SimpleXlsxWriter::STYLE_SUMMARY_MONEY, 'n');

if ($showDebt) {
    $row++;
    $xlsx->setRowHeight($row, 20);
    $label1 = !empty($order['extra_label_1']) ? $order['extra_label_1'] : 'Tổng công nợ trước:';
    $xlsx->setCell($row, 1, $label1, SimpleXlsxWriter::STYLE_SUMMARY_LABEL);
    $xlsx->mergeCells($row, 1, $row, 5, SimpleXlsxWriter::STYLE_SUMMARY_LABEL);
    $xlsx->setCell($row, 6, (float)$order['extra_value_1'], SimpleXlsxWriter::STYLE_SUMMARY_MONEY, 'n');
}

if ($showPaid) {
    $row++;
    $xlsx->setRowHeight($row, 20);
    $label3 = !empty($order['extra_label_3']) ? $order['extra_label_3'] : 'Đã thanh toán:';
    $xlsx->setCell($row, 1, $label3, SimpleXlsxWriter::STYLE_SUMMARY_LABEL);
    $xlsx->mergeCells($row, 1, $row, 5, SimpleXlsxWriter::STYLE_SUMMARY_LABEL);
    $xlsx->setCell($row, 6, (float)$order['paid_amount'], SimpleXlsxWriter::STYLE_SUMMARY_MONEY, 'n');
}

if ($showNeedPay) {
    $row++;
    $xlsx->setRowHeight($row, 20);
    $xlsx->setCell($row, 1, 'Tổng cộng cần thanh toán:', SimpleXlsxWriter::STYLE_SUMMARY_LABEL);
    $xlsx->mergeCells($row, 1, $row, 5, SimpleXlsxWriter::STYLE_SUMMARY_LABEL);
    $xlsx->setCell($row, 6, (float)$order['debt_amount'], SimpleXlsxWriter::STYLE_SUMMARY_MONEY, 'n');
}

if ($showProfit) {
    $row++;
    $xlsx->setRowHeight($row, 20);
    $xlsx->setCell($row, 1, 'Lợi nhuận:', SimpleXlsxWriter::STYLE_SUMMARY_LABEL);
    $xlsx->mergeCells($row, 1, $row, 5, SimpleXlsxWriter::STYLE_SUMMARY_LABEL);
    $xlsx->setCell($row, 6, (float)$order['profit_amount'], SimpleXlsxWriter::STYLE_SUMMARY_MONEY, 'n');
}

// Ngày in hóa đơn
$row++;
$xlsx->setRowHeight($row, 20);
$xlsx->setCell($row, 1, $displayDate, SimpleXlsxWriter::STYLE_DATE_RIGHT);
$xlsx->mergeCells($row, 1, $row, 6);

// Chữ ký
$row += 2;
$xlsx->setRowHeight($row, 20);
$xlsx->setCell($row, 1, 'Người mua hàng', SimpleXlsxWriter::STYLE_SIGN_CENTER);
$xlsx->mergeCells($row, 1, $row, 3);
$xlsx->setCell($row, 4, 'Người lập hóa đơn', SimpleXlsxWriter::STYLE_SIGN_CENTER);
$xlsx->mergeCells($row, 4, $row, 6);

$binary = $xlsx->toBinary();
$safeFileName = 'HoaDon_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $order['invoice_no']) . '.xlsx';

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $safeFileName . '"');
header('Content-Length: ' . strlen($binary));
header('Cache-Control: max-age=0');
echo $binary;
exit;
