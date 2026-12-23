<?php
require_once '../config/db.php';
require_once './libs/SimpleXLSX.php';
header('Content-Type: application/json');

use Shuchkin\SimpleXLSX;
function parsePrice($value)
{
    if (is_numeric($value)) {
        return (float)$value;
    }

    $value = trim((string)$value);

    if ($value === '') {
        return 0.0;
    }

    $lastComma = strrpos($value, ',');
    $lastDot   = strrpos($value, '.');

    if ($lastComma !== false && $lastDot !== false) {
        // Dấu xuất hiện sau cùng được xem là dấu thập phân
        if ($lastComma > $lastDot) {
            // 18.000,3
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } else {
            // 18,000.3
            $value = str_replace(',', '', $value);
        }
    } elseif ($lastComma !== false) {
        // 18000,3
        $value = str_replace(',', '.', $value);
    } elseif (substr_count($value, '.') > 1) {
        // 18.000.000
        $value = str_replace('.', '', $value);
    }

    return (float)$value;
}


if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['file'])) {
    try {
        if (!isset($_FILES['file']['error']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('Tải file thất bại, vui lòng thử lại.');
        }

        $xlsx = SimpleXLSX::parse($_FILES['file']['tmp_name']);
        if (!$xlsx) {
            throw new Exception('Không đọc được file Excel (.xlsx): ' . SimpleXLSX::parseError());
        }

        $rows = $xlsx->rows();
        if (count($rows) < 2) {
            throw new Exception('File Excel không có dữ liệu sản phẩm.');
        }

        $pdo->beginTransaction();

        // OPTIMIZATION: Use "ON DUPLICATE KEY UPDATE"
        // This requires your 'sku' column to have a UNIQUE index in MySQL
        $sql = "INSERT INTO products (sku, name, stock_quantity, unit, cost_price, selling_price_1, selling_price_2) 
                        VALUES (:sku, :name, :qty, :unit, :cost, :selling_1, :selling_2)
                        ON DUPLICATE KEY UPDATE 
                        name = VALUES(name), 
                        stock_quantity = stock_quantity + VALUES(stock_quantity),
                        unit = VALUES(unit), 
                        cost_price = VALUES(cost_price), 
                        selling_price_1 = VALUES(selling_price_1),
                        selling_price_2 = VALUES(selling_price_2)";

        $stmt = $pdo->prepare($sql);
        $count = 0;

        for ($i = 1; $i < count($rows); $i++) {
            $cells = $rows[$i];
            $sku = trim((string)($cells[0] ?? ''));
            if ($sku === '') continue;

            $name = trim((string)($cells[1] ?? ''));
            $qty = parsePrice($cells[2] ?? 0);
            $unit = trim((string)($cells[3] ?? 'Cái')) ?: 'Cái';
            $cost_price = parsePrice($cells[4] ?? 0);
            $selling_price_1 = parsePrice($cells[5] ?? 0);
            $selling_price_2 = parsePrice($cells[6] ?? 0);

            $stmt->execute([
                ':sku'       => $sku,
                ':name'      => $name,
                ':qty'       => $qty,
                ':unit'      => $unit,
                ':cost'      => $cost_price,
                ':selling_1' => $selling_price_1,
                ':selling_2' => $selling_price_2,
            ]);
            $count++;
        }

        $pdo->commit();

        echo json_encode(['status' => 'success', 'message' => "Xử lý thành công $count sản phẩm."]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}