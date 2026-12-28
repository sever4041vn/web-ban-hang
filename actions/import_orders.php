<?php
require_once '../config/db.php';
header('Content-Type: application/json');
date_default_timezone_set('Asia/Ho_Chi_Minh');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Phương thức không hợp lệ.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$orders = json_decode($_POST['orders'] ?? '[]', true);
$duplicateMode = $_POST['duplicate_mode'] ?? 'skip'; // skip | overwrite | rename
if (!in_array($duplicateMode, ['skip', 'overwrite', 'rename'], true)) {
    $duplicateMode = 'skip';
}
$adjustStock = ($_POST['adjust_stock'] ?? '0') === '1';

if (!is_array($orders) || empty($orders)) {
    echo json_encode(['status' => 'error', 'message' => 'Không có hóa đơn nào để nhập.'], JSON_UNESCAPED_UNICODE);
    exit;
}

function generateUniqueInvoiceNo(PDO $pdo, string $createdAt): string
{
    $ts = strtotime($createdAt) ?: time();
    $prefix = 'HD-' . date('Ymd', $ts) . '-';
    $stmt = $pdo->prepare("SELECT invoice_no FROM orders WHERE invoice_no LIKE ? ORDER BY invoice_no DESC LIMIT 1 FOR UPDATE");
    $stmt->execute([$prefix . '%']);
    $last = $stmt->fetchColumn();
    $nextSeq = 1;
    if ($last) {
        $parts = explode('-', $last);
        $nextSeq = ((int)end($parts)) + 1;
    }
    return $prefix . sprintf('%04d', $nextSeq);
}

try {
    $pdo->beginTransaction();

    // Tìm sản phẩm mặc định (placeholder id = 1 / sku = '0') để giữ toàn vẹn khóa ngoại cho mặt hàng chưa có SKU
    $placeholderId = (int)($pdo->query("SELECT id FROM products WHERE sku = '0' OR id = 1 ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);

    $stmtFindOrder     = $pdo->prepare("SELECT id FROM orders WHERE invoice_no = ? FOR UPDATE");
    $stmtFindCustomer  = $pdo->prepare("SELECT id FROM customers WHERE name = ? ORDER BY id ASC LIMIT 1");
    $stmtFindProdSku   = $pdo->prepare("SELECT id FROM products WHERE sku = ? AND id <> ? LIMIT 1");
    $stmtFindProdName  = $pdo->prepare("SELECT id FROM products WHERE name = ? AND id <> ? LIMIT 1");

    $stmtInsertOrder = $pdo->prepare(
        "INSERT INTO orders (
            invoice_no, customer_id, customer_name, address,
            total_amount, discount, final_amount, profit_amount,
            extra_label_1, extra_value_1, extra_label_2, debt_amount,
            extra_label_3, paid_amount, date_custom, created_at
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stmtUpdateOrder = $pdo->prepare(
        "UPDATE orders SET
            customer_id = ?, customer_name = ?, address = ?,
            total_amount = ?, discount = ?, final_amount = ?, profit_amount = ?,
            extra_label_1 = ?, extra_value_1 = ?, extra_label_2 = ?, debt_amount = ?,
            extra_label_3 = ?, paid_amount = ?, date_custom = ?, created_at = ?
         WHERE id = ?"
    );

    $stmtOldItems     = $pdo->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
    $stmtDeleteItems  = $pdo->prepare("DELETE FROM order_items WHERE order_id = ?");
    $stmtInsertItem   = $pdo->prepare(
        "INSERT INTO order_items (
            order_id, product_id, name, unit, quantity,
            cost_price, selling_price_1, selling_price_2, choice, subtotal
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stmtRestoreStock = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?");
    $stmtReduceStock  = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?");
    $stmtLog          = $pdo->prepare("INSERT INTO inventory_log (product_id, type, quantity, reference_id, note) VALUES (?, 'export', ?, ?, ?)");

    $imported = 0;
    $updated  = 0;
    $skipped  = 0;
    $renamed  = [];

    foreach ($orders as $o) {
        if (!is_array($o)) continue;
        $invoiceNo = trim((string)($o['invoice_no'] ?? ''));
        $items = is_array($o['items'] ?? null) ? $o['items'] : [];
        if ($invoiceNo === '') {
            $skipped++;
            continue;
        }

        $createdAtRaw = trim((string)($o['created_at'] ?? ''));
        $createdAt = ($createdAtRaw !== '' && strtotime($createdAtRaw) !== false)
            ? date('Y-m-d H:i:s', strtotime($createdAtRaw))
            : date('Y-m-d H:i:s');
        $dateCustom = trim((string)($o['date_custom'] ?? ''));

        $customerName = trim((string)($o['customer_name'] ?? ''));
        $address      = trim((string)($o['address'] ?? ''));

        $customerId = null;
        if ($customerName !== '') {
            $stmtFindCustomer->execute([$customerName]);
            $foundCust = $stmtFindCustomer->fetchColumn();
            if ($foundCust) {
                $customerId = (int)$foundCust;
            }
        }

        $totalAmount  = (float)($o['total_amount'] ?? 0);
        $discount     = (float)($o['discount'] ?? 0);
        $finalAmount  = (float)($o['final_amount'] ?? $totalAmount);
        $profitAmount = (float)($o['profit_amount'] ?? 0);
        $extraLabel1  = (string)($o['extra_label_1'] ?? 'Tổng công nợ trước:');
        $extraValue1  = (float)($o['extra_value_1'] ?? 0);
        $extraLabel2  = (string)($o['extra_label_2'] ?? 'Tổng cộng thanh toán: ');
        $debtAmount   = (float)($o['debt_amount'] ?? 0);
        $extraLabel3  = (string)($o['extra_label_3'] ?? 'Đã thanh toán:');
        $paidAmount   = (float)($o['paid_amount'] ?? 0);

        $stmtFindOrder->execute([$invoiceNo]);
        $existingOrderId = $stmtFindOrder->fetchColumn();

        $targetOrderId = null;
        $finalInvoiceNo = $invoiceNo;
        $isOverwrite = false;

        if ($existingOrderId) {
            if ($duplicateMode === 'skip') {
                $skipped++;
                continue;
            } elseif ($duplicateMode === 'overwrite') {
                $isOverwrite = true;
                $targetOrderId = (int)$existingOrderId;

                if ($adjustStock) {
                    $stmtOldItems->execute([$targetOrderId]);
                    while ($oldIt = $stmtOldItems->fetch()) {
                        $oldPid = (int)$oldIt['product_id'];
                        if ($oldPid !== $placeholderId) {
                            $stmtRestoreStock->execute([(float)$oldIt['quantity'], $oldPid]);
                        }
                    }
                }
                $stmtDeleteItems->execute([$targetOrderId]);
                $stmtUpdateOrder->execute([
                    $customerId, $customerName, $address,
                    $totalAmount, $discount, $finalAmount, $profitAmount,
                    $extraLabel1, $extraValue1, $extraLabel2, $debtAmount,
                    $extraLabel3, $paidAmount, $dateCustom, $createdAt,
                    $targetOrderId,
                ]);
                $updated++;
            } else {
                // rename: tạo mã hóa đơn mới không trùng
                $finalInvoiceNo = generateUniqueInvoiceNo($pdo, $createdAt);
                $renamed[] = "$invoiceNo -> $finalInvoiceNo";
            }
        }

        if (!$isOverwrite) {
            $stmtInsertOrder->execute([
                $finalInvoiceNo, $customerId, $customerName, $address,
                $totalAmount, $discount, $finalAmount, $profitAmount,
                $extraLabel1, $extraValue1, $extraLabel2, $debtAmount,
                $extraLabel3, $paidAmount, $dateCustom, $createdAt,
            ]);
            $targetOrderId = (int)$pdo->lastInsertId();
            $imported++;
        }

        $logNote = ($isOverwrite ? 'Ghi đè từ nhập file: ' : 'Nhập hóa đơn từ file: ') . $finalInvoiceNo;

        foreach ($items as $it) {
            if (!is_array($it)) continue;
            $itemName = trim((string)($it['name'] ?? ''));
            if ($itemName === '') continue;

            $sku = trim((string)($it['sku'] ?? ''));
            $resolvedPid = $placeholderId;
            if ($sku !== '' && $sku !== '0') {
                $stmtFindProdSku->execute([$sku, $placeholderId]);
                $foundPid = $stmtFindProdSku->fetchColumn();
                if ($foundPid) {
                    $resolvedPid = (int)$foundPid;
                }
            }
            if ($resolvedPid === $placeholderId) {
                $stmtFindProdName->execute([$itemName, $placeholderId]);
                $foundPid = $stmtFindProdName->fetchColumn();
                if ($foundPid) {
                    $resolvedPid = (int)$foundPid;
                }
            }

            $unit   = trim((string)($it['unit'] ?? 'Cái')) ?: 'Cái';
            $qty    = (float)($it['quantity'] ?? 0);
            $cost   = (float)($it['cost_price'] ?? 0);
            $p1     = (float)($it['selling_price_1'] ?? 0);
            $p2     = (float)($it['selling_price_2'] ?? 0);
            $choice = ((int)($it['choice'] ?? 1) === 2) ? 2 : 1;
            $sub    = isset($it['subtotal']) ? (float)$it['subtotal'] : ($qty * ($choice === 2 ? $p2 : $p1));

            $stmtInsertItem->execute([
                $targetOrderId, $resolvedPid, $itemName, $unit, $qty,
                $cost, $p1, $p2, $choice, $sub,
            ]);

            if ($adjustStock && $resolvedPid !== $placeholderId && $qty != 0.0) {
                $stmtReduceStock->execute([$qty, $resolvedPid]);
                $stmtLog->execute([$resolvedPid, $qty, $targetOrderId, $logNote]);
            }
        }
    }

    $pdo->commit();

    $parts = [];
    if ($imported > 0) $parts[] = "nhập mới $imported đơn";
    if ($updated > 0)  $parts[] = "cập nhật $updated đơn";
    if ($skipped > 0)  $parts[] = "bỏ qua $skipped đơn";
    $summary = empty($parts) ? 'Không có hóa đơn nào được xử lý.' : ('Hoàn tất: ' . implode(', ', $parts) . '.');

    echo json_encode([
        'status'   => 'success',
        'message'  => $summary,
        'imported' => $imported,
        'updated'  => $updated,
        'skipped'  => $skipped,
        'renamed'  => $renamed,
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['status' => 'error', 'message' => 'Lỗi nhập hóa đơn: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
