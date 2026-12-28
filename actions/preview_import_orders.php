<?php
require_once '../config/db.php';
require_once './libs/SimpleXLSX.php';
header('Content-Type: application/json');
date_default_timezone_set('Asia/Ho_Chi_Minh');

use Shuchkin\SimpleXLSX;

function parseNumber($val): float
{
    if (is_numeric($val)) {
        return (float)$val;
    }
    $s = trim((string)$val);
    if ($s === '') {
        return 0.0;
    }
    $lastComma = strrpos($s, ',');
    $lastDot   = strrpos($s, '.');
    if ($lastComma !== false && $lastDot !== false) {
        if ($lastComma > $lastDot) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } else {
            $s = str_replace(',', '', $s);
        }
    } elseif ($lastComma !== false) {
        $s = str_replace(',', '.', $s);
    } elseif (substr_count($s, '.') > 1) {
        $s = str_replace('.', '', $s);
    }
    $s = preg_replace('/[^0-9.\-]/', '', $s);
    return is_numeric($s) ? (float)$s : 0.0;
}

function normalizeDateTimeString($val): string
{
    $s = trim((string)$val);
    if ($s === '') {
        return date('Y-m-d H:i:s');
    }
    $ts = strtotime($s);
    if ($ts !== false) {
        return date('Y-m-d H:i:s', $ts);
    }
    return date('Y-m-d H:i:s');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_FILES['file'])) {
    echo json_encode(['status' => 'error', 'message' => 'Vui lòng chọn file hóa đơn (.xlsx hoặc .json).'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if (!isset($_FILES['file']['error']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('Tải file thất bại, vui lòng thử lại.');
    }

    $tmpPath = $_FILES['file']['tmp_name'];
    $origName = (string)($_FILES['file']['name'] ?? '');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

    $parsedOrders = [];
    $warnings = [];
    $fileType = $ext;

    if ($ext === 'json') {
        $raw = file_get_contents($tmpPath);
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new Exception('File JSON không hợp lệ hoặc bị hỏng.');
        }
        $list = isset($decoded['orders']) && is_array($decoded['orders']) ? $decoded['orders'] : $decoded;
        if (!is_array($list) || empty($list)) {
            throw new Exception('File JSON không có dữ liệu hóa đơn.');
        }

        foreach ($list as $idx => $row) {
            if (!is_array($row)) continue;
            $invoiceNo = trim((string)($row['invoice_no'] ?? ''));
            if ($invoiceNo === '') {
                $warnings[] = 'Bỏ qua 1 dòng không có mã hóa đơn (vị trí #' . ($idx + 1) . ').';
                continue;
            }
            $items = [];
            foreach (($row['items'] ?? []) as $it) {
                if (!is_array($it)) continue;
                $name = trim((string)($it['name'] ?? ''));
                if ($name === '') continue;
                $qty = parseNumber($it['quantity'] ?? 0);
                $p1  = parseNumber($it['selling_price_1'] ?? 0);
                $p2  = parseNumber($it['selling_price_2'] ?? 0);
                $choice = ((int)($it['choice'] ?? 1) === 2) ? 2 : 1;
                $sub = isset($it['subtotal']) ? parseNumber($it['subtotal']) : ($qty * ($choice === 2 ? $p2 : $p1));
                $items[] = [
                    'sku'             => trim((string)($it['sku'] ?? '')),
                    'name'            => $name,
                    'unit'            => trim((string)($it['unit'] ?? 'Cái')) ?: 'Cái',
                    'quantity'        => $qty,
                    'cost_price'      => parseNumber($it['cost_price'] ?? 0),
                    'selling_price_1' => $p1,
                    'selling_price_2' => $p2,
                    'choice'          => $choice,
                    'subtotal'        => $sub,
                ];
            }

            $totalAmt = isset($row['total_amount']) ? parseNumber($row['total_amount']) : array_sum(array_column($items, 'subtotal'));
            $paidAmt  = parseNumber($row['paid_amount'] ?? 0);
            $finalAmt = isset($row['final_amount']) ? parseNumber($row['final_amount']) : $totalAmt;
            $profitAmt = isset($row['profit_amount']) ? parseNumber($row['profit_amount']) : (
                $totalAmt - array_sum(array_map(static fn($i) => $i['quantity'] * $i['cost_price'], $items))
            );

            $parsedOrders[] = [
                'invoice_no'     => $invoiceNo,
                'created_at'     => normalizeDateTimeString($row['created_at'] ?? ''),
                'date_custom'    => trim((string)($row['date_custom'] ?? '')),
                'customer_name'  => trim((string)($row['customer_name'] ?? '')),
                'customer_phone' => trim((string)($row['customer_phone'] ?? '')),
                'address'        => trim((string)($row['address'] ?? '')),
                'total_amount'   => $totalAmt,
                'discount'       => parseNumber($row['discount'] ?? 0),
                'final_amount'   => $finalAmt,
                'profit_amount'  => $profitAmt,
                'extra_label_1'  => (string)($row['extra_label_1'] ?? 'Tổng công nợ trước:'),
                'extra_value_1'  => parseNumber($row['extra_value_1'] ?? 0),
                'extra_label_3'  => (string)($row['extra_label_3'] ?? 'Đã thanh toán:'),
                'paid_amount'    => $paidAmt,
                'extra_label_2'  => (string)($row['extra_label_2'] ?? 'Tổng cộng thanh toán: '),
                'debt_amount'    => parseNumber($row['debt_amount'] ?? 0),
                'items'          => $items,
            ];
        }
    } elseif ($ext === 'xlsx') {
        $xlsx = SimpleXLSX::parse($tmpPath);
        if (!$xlsx) {
            throw new Exception('Không đọc được file Excel (.xlsx): ' . SimpleXLSX::parseError());
        }
        $sheetCount = $xlsx->sheetsCount();
        if ($sheetCount < 1) {
            throw new Exception('File Excel không có dữ liệu.');
        }

        $orderRows = $xlsx->rows(0);
        if (count($orderRows) < 2) {
            throw new Exception('Sheet HoaDon trong file Excel không có hóa đơn nào.');
        }

        // Đọc Sheet 2 (ChiTietHoaDon) nếu có
        $itemsByInvoice = [];
        if ($sheetCount >= 2) {
            $itemRows = $xlsx->rows(1);
            for ($i = 1; $i < count($itemRows); $i++) {
                $c = $itemRows[$i];
                $inv = trim((string)($c[0] ?? ''));
                $name = trim((string)($c[2] ?? ''));
                if ($inv === '' || $name === '') continue;

                $qty = parseNumber($c[4] ?? 0);
                $cost = parseNumber($c[5] ?? 0);
                $p1 = parseNumber($c[6] ?? 0);
                $p2 = parseNumber($c[7] ?? 0);
                $choice = ((int)($c[8] ?? 1) === 2) ? 2 : 1;
                $sub = isset($c[9]) && trim((string)$c[9]) !== '' ? parseNumber($c[9]) : ($qty * ($choice === 2 ? $p2 : $p1));

                $itemsByInvoice[$inv][] = [
                    'sku'             => trim((string)($c[1] ?? '')),
                    'name'            => $name,
                    'unit'            => trim((string)($c[3] ?? 'Cái')) ?: 'Cái',
                    'quantity'        => $qty,
                    'cost_price'      => $cost,
                    'selling_price_1' => $p1,
                    'selling_price_2' => $p2,
                    'choice'          => $choice,
                    'subtotal'        => $sub,
                ];
            }
        } else {
            $warnings[] = 'File Excel chỉ có 1 sheet (không có sheet ChiTietHoaDon). Các hóa đơn sẽ không có dòng mặt hàng.';
        }

        for ($i = 1; $i < count($orderRows); $i++) {
            $c = $orderRows[$i];
            $invoiceNo = trim((string)($c[0] ?? ''));
            if ($invoiceNo === '' || mb_strtoupper($invoiceNo, 'UTF-8') === 'TỔNG CỘNG') {
                continue;
            }
            $items = $itemsByInvoice[$invoiceNo] ?? [];
            $totalAmt = isset($c[6]) && trim((string)$c[6]) !== '' ? parseNumber($c[6]) : array_sum(array_column($items, 'subtotal'));
            $finalAmt = isset($c[8]) && trim((string)$c[8]) !== '' ? parseNumber($c[8]) : $totalAmt;
            $profitAmt = isset($c[9]) && trim((string)$c[9]) !== '' ? parseNumber($c[9]) : (
                $totalAmt - array_sum(array_map(static fn($it) => $it['quantity'] * $it['cost_price'], $items))
            );

            $parsedOrders[] = [
                'invoice_no'     => $invoiceNo,
                'created_at'     => normalizeDateTimeString($c[1] ?? ''),
                'date_custom'    => trim((string)($c[2] ?? '')),
                'customer_name'  => trim((string)($c[3] ?? '')),
                'customer_phone' => trim((string)($c[4] ?? '')),
                'address'        => trim((string)($c[5] ?? '')),
                'total_amount'   => $totalAmt,
                'discount'       => parseNumber($c[7] ?? 0),
                'final_amount'   => $finalAmt,
                'profit_amount'  => $profitAmt,
                'extra_label_1'  => (string)($c[10] ?? 'Tổng công nợ trước:'),
                'extra_value_1'  => parseNumber($c[11] ?? 0),
                'extra_label_3'  => (string)($c[12] ?? 'Đã thanh toán:'),
                'paid_amount'    => parseNumber($c[13] ?? 0),
                'extra_label_2'  => (string)($c[14] ?? 'Tổng cộng thanh toán: '),
                'debt_amount'    => parseNumber($c[15] ?? 0),
                'items'          => $items,
            ];
        }
    } else {
        throw new Exception('Định dạng file không được hỗ trợ. Vui lòng chọn file .xlsx hoặc .json.');
    }

    if (empty($parsedOrders)) {
        throw new Exception('Không tìm thấy hóa đơn hợp lệ nào trong file.');
    }

    // Kiểm tra trùng mã hóa đơn với DB hiện tại (chỉ đọc)
    $existingMap = [];
    $invoiceNos = array_values(array_unique(array_column($parsedOrders, 'invoice_no')));
    if (!empty($invoiceNos)) {
        $ph = implode(',', array_fill(0, count($invoiceNos), '?'));
        $existStmt = $pdo->prepare("SELECT id, invoice_no, created_at, customer_name, total_amount, debt_amount FROM orders WHERE invoice_no IN ($ph)");
        $existStmt->execute($invoiceNos);
        foreach ($existStmt->fetchAll() as $ex) {
            $existingMap[$ex['invoice_no']] = $ex;
        }
    }

    // Kiểm tra SKU sản phẩm nào đang tồn tại trong kho máy hiện tại (chỉ đọc)
    $allSkus = [];
    foreach ($parsedOrders as $po) {
        foreach ($po['items'] as $it) {
            if ($it['sku'] !== '' && $it['sku'] !== '0') {
                $allSkus[$it['sku']] = true;
            }
        }
    }
    $skuSet = [];
    if (!empty($allSkus)) {
        $skuList = array_keys($allSkus);
        $ph = implode(',', array_fill(0, count($skuList), '?'));
        $skuStmt = $pdo->prepare("SELECT sku FROM products WHERE sku IN ($ph)");
        $skuStmt->execute($skuList);
        foreach ($skuStmt->fetchAll(PDO::FETCH_COLUMN) as $s) {
            $skuSet[$s] = true;
        }
    }

    // Gắn thông tin đối chiếu cho từng đơn & kiểm tra trùng nội bộ trong file
    $seenInFile = [];
    foreach ($parsedOrders as &$po) {
        $inv = $po['invoice_no'];
        $po['exists_in_db'] = isset($existingMap[$inv]);
        $po['existing_order'] = $existingMap[$inv] ?? null;
        $po['duplicate_in_file'] = isset($seenInFile[$inv]);
        $seenInFile[$inv] = true;

        foreach ($po['items'] as &$it) {
            $it['sku_matched'] = ($it['sku'] !== '' && isset($skuSet[$it['sku']]));
        }
        unset($it);
    }
    unset($po);

    echo json_encode([
        'status'    => 'success',
        'file_name' => $origName,
        'file_type' => $fileType,
        'orders'    => $parsedOrders,
        'warnings'  => $warnings,
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
