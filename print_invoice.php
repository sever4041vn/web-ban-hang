<?php
require_once 'config/db.php';
date_default_timezone_set('Asia/Ho_Chi_Minh');

function h($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// 1. Lấy invoice_no hóa đơn từ URL
$invoice_no = $_GET["invoice_no"] ?? 0;

$orderStmt = $pdo->prepare("SELECT id FROM `orders` WHERE invoice_no = ?");
$orderStmt->execute([$invoice_no]);
$orderId = $orderStmt->fetch();

if ($orderId) {
    $order_id = $orderId["id"];
} else {
    $order_id = "";
}
// 2. Truy vấn thông tin chung của hóa đơn
$stmt = $pdo->prepare("SELECT o.*, c.id as customer_id, c.name as customer_name_real, c.phone as customer_phone 
                       FROM orders o 
                       LEFT JOIN customers c ON o.customer_id = c.id 
                       WHERE o.id = ?");
$stmt->execute([$order_id]);
$order = $stmt->fetch();

if (!$order) {
    die("Không tìm thấy hóa đơn!");
}

// 3. Truy vấn chi tiết các mặt hàng trong hóa đơn (dùng LEFT JOIN để không mất mặt hàng nếu sản phẩm đã bị xóa)
$itemStmt = $pdo->prepare("SELECT oi.*, p.sku
                           FROM order_items oi 
                           LEFT JOIN products p ON oi.product_id = p.id 
                           WHERE oi.order_id = ?
                           ORDER BY oi.id ASC");
$itemStmt->execute([$order_id]);
$items = $itemStmt->fetchAll();

$timestamp = strtotime($order['created_at']);
$displayDate = !empty($order['date_custom'])
    ? $order['date_custom']
    : sprintf("Ngày %s tháng %s năm %s", date('d', $timestamp), date('m', $timestamp), date('Y', $timestamp));

$customerDisplay = ($order['customer_name'] != "") ? $order['customer_name'] : ($order['customer_name_real'] ?? '');
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <title>In Hóa Đơn - <?= h($order['invoice_no']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/print.css">
</head>

<body onload="window.print()">
    <div class="invoice-wrapper container my-5">
        <div class="text-end no-print mb-4">
            <button onclick="window.print()" class="btn btn-primary">In lại</button>
            <button onclick="exportInvoiceExcel()" class="btn btn-outline-success">Xuất Excel (.xlsx)</button>
            <a href="sales.php" class="btn btn-secondary">Tạo hóa đơn</a>
            <a href="order.php?invoice_no=<?= urlencode($order['invoice_no']) ?>" class="btn btn-success">Sửa hóa đơn</a>
        </div>

        <div style="font-size: smaller;" class="invoice-box p-1 border shadow-sm bg-white">
            <div class="row">
                <h3 class="fw-bold text-uppercase text-center mb-0">CÔNG TY TNHH MTV VÀ DV KHÁNH HỒNG</h3>
                <h4 class="fw-bold text-center d-flex justify-content-center">
                    <p class="fw-bold fst-italic mb-0">Chuyên:</p>
                    <p class="mb-0">Cung cấp thiết bị điện nước</p>
                </h4>
            </div>
            <div class="row">
                <div class="col-7 fw-bold">
                    <p style="font-size: smaller !important" class="mb-0 fs-6">Địa chỉ: 323 Nguyễn Trãi - TP Quảng Ngãi</p>
                    <p style="font-size: smaller !important" class="mb-0 fs-6">ĐT: 0915 254 385(Hường) - 0989 048 997(Vương) </p>
                </div>
                <div class="col-5 fw-bold text-end">
                    <p style="font-size: x-small !important" class="mb-0 fs-6">CTY TNHH MTV TM VA DV KHANH HONG</p>
                    <p style="font-size: smaller !important; text-align: center;" class="mb-0 fs-6">Số TK: 1123456368368, MB BANK</p>
                </div>
            </div>
            <hr class="mt-1 mb-1">
            <div class="row mb-0">
                <h3 class="fw-bold text-uppercase text-center mb-0">PHIẾU BÁN HÀNG</h3>
            </div>
            <hr class="mt-1 mb-1">
            <div class="row mb-1 d-flex justify-content-center text-center">
                <p class="mb-1 col-6 text-end">Khách hàng:
                    <strong>
                        <?= h($customerDisplay) ?>
                    </strong>
                </p>
                <p class="mb-1 col-6 text-start">ĐC: <?= h($order['address']) ?></p>
            </div>

            <table class="table table-bordered" style="border: 0.5px solid gray">
                <thead class="">
                    <tr class="text-center">
                        <th class="p-0">STT</th>
                        <th class="p-0">Tên hàng</th>
                        <th class="p-0">ĐVT</th>
                        <th class="p-0">SL</th>
                        <th class="p-0">Đơn giá</th>
                        <th class="p-0">Thành tiền</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $stt = 0;
                    foreach ($items as $item):
                        $stt++;
                        $priceCol = ((int)($item['choice'] ?? 1) === 2) ? 'selling_price_2' : 'selling_price_1';
                    ?>
                        <tr>
                            <td class="text-center p-0"><?= $stt ?></td>
                            <td class="p-0"><?= h($item['name']) ?><br></td>
                            <td class="text-center p-0"><?= h($item['unit']) ?></td>
                            <td class="text-center p-0"><?= (float)$item['quantity'] ?></td>
                            <td class="text-end p-0"><?= number_format((float)($item[$priceCol] ?? 0), 0, ',', '.') ?></td>
                            <td class="text-end p-0"><?= number_format((float)$item['subtotal'], 0, ',', '.') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tbody class="only-last-page">
                    <tr>
                        <td colspan="5" class="p-0 text-end fw-bold h10">Tổng toa hàng:</td>
                        <td class="p-0 text-end fw-bold h10"><?= number_format((float)$order['final_amount'], 0, ',', '.') ?></td>
                    </tr>
                    <tr id="label_1" style="display: <?= $order['extra_value_1'] != 0 ? "" : "none" ?>; text-align: right;">
                        <td colspan="5" class="p-0 text-end fw-bold h10"><?= h($order['extra_label_1']) ?></td>
                        <td class="p-0 text-end fw-bold h10"><?= number_format((float)$order['extra_value_1'], 0, ',', '.') ?></td>
                    </tr>
                    <tr id="label_3" style="display: <?= $order['paid_amount'] != 0 ? "" : "none" ?>; text-align: right;">
                        <td colspan="5" class="p-0 text-end fw-bold h10"><?= h($order['extra_label_3']) ?></td>
                        <td class="p-0 text-end fw-bold h10"><?= number_format((float)$order['paid_amount'], 0, ',', '.') ?></td>
                    </tr>
                    <tr id="need_pay_row" style="display: <?= ($order["extra_value_1"] != 0 || $order["paid_amount"] != 0) ? "" : "none" ?>; text-align: right;">
                        <td colspan="5" class="p-0 text-end fw-bold h10">Tổng cộng cần thanh toán:</td>
                        <td class="p-0 text-end fw-bold h10"><?= number_format((float)$order['debt_amount'], 0, ',', '.') ?></td>
                    </tr>
                    <tr class="no-print">
                        <td colspan="5" class="p-0 text-end fw-bold h10">
                            <button style="font-size: smaller !important;" onclick="showDebt()" class="btn">Ẩn/Hiện Tổng cộng nợ trước</button>
                            <button style="font-size: smaller !important;" onclick="showPaid()" class="btn">Ẩn/Hiện Đã thanh toán</button>
                            <button style="font-size: smaller !important;" onclick="showProfit()" class="btn">Ẩn/Hiện lợi nhuận</button>
                            Lợi nhuận:
                        </td>
                        <td id="profit-hide" class="p-0 text-end fw-bold h10">#</td>
                        <td id="profit-show" style="display: none;" class="p-0 text-end fw-bold h10"><?= number_format((float)$order['profit_amount'], 0, ',', '.') ?></td>
                    </tr>
                    <tr>
                        <td colspan="6" class="border-0 p-0 text-end fw-bold h10" ondblclick="changeDate(this)">
                            <?= h($displayDate) ?>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div id="response-message" class="no-print"></div>

            <div class="row mt-5 text-center">
                <div class="col-6">
                    <p class="fw-bold">Người mua hàng</p>
                </div>
                <div class="col-6">
                    <p class="fw-bold">Người lập hóa đơn</p>
                </div>
            </div>
        </div>
    </div>
    <script>
        const invoiceNo = <?= json_encode($order['invoice_no'], JSON_UNESCAPED_UNICODE) ?>;
        const orderId = <?= (int)$order_id ?>;
        let datePrint = <?= json_encode($displayDate, JSON_UNESCAPED_UNICODE) ?>;

        const updateNeedPayVisibility = () => {
            const label1Visible = document.getElementById("label_1").style.display !== "none";
            const label3Visible = document.getElementById("label_3").style.display !== "none";
            const needPayRow = document.getElementById("need_pay_row");
            if (needPayRow) {
                needPayRow.style.display = (label1Visible || label3Visible) ? "" : "none";
            }
        };

        const showDebt = () => {
            const label1 = document.getElementById("label_1");
            label1.style.display = (label1.style.display === "none") ? "" : "none";
            updateNeedPayVisibility();
        };

        const showPaid = () => {
            const label3 = document.getElementById("label_3");
            label3.style.display = (label3.style.display === "none") ? "" : "none";
            updateNeedPayVisibility();
        };

        const showProfit = () => {
            const profit_hide = document.getElementById("profit-hide");
            const profit_show = document.getElementById("profit-show");
            if (profit_hide.style.display === "none") {
                profit_hide.style.display = "";
                profit_show.style.display = "none";
            } else {
                profit_show.style.display = "";
                profit_hide.style.display = "none";
            }
        };

        const exportInvoiceExcel = () => {
            const showDebtFlag = document.getElementById("label_1").style.display !== "none" ? "1" : "0";
            const showPaidFlag = document.getElementById("label_3").style.display !== "none" ? "1" : "0";
            const showProfitFlag = document.getElementById("profit-show").style.display !== "none" ? "1" : "0";
            const url = `actions/export_invoice_excel.php?invoice_no=${encodeURIComponent(invoiceNo)}&show_debt=${showDebtFlag}&show_paid=${showPaidFlag}&show_profit=${showProfitFlag}`;
            window.location.href = url;
        };

        const changeDate = (target) => {
            if (target.querySelector("input")) return;
            target.innerHTML = "";
            const input = document.createElement("input");
            input.className = "form-control text-end fw-bold";
            input.value = datePrint;
            let handled = false;
            const commit = () => {
                if (handled) return;
                handled = true;
                saveDate(target, input.value);
            };
            input.addEventListener("focusout", commit);
            input.addEventListener("keydown", (e) => {
                if (e.key === "Enter") {
                    e.preventDefault();
                    commit();
                } else if (e.key === "Escape") {
                    handled = true;
                    target.textContent = datePrint;
                }
            });
            target.appendChild(input);
            input.focus();
        };

        const saveDate = async (dateDiv, value) => {
            dateDiv.textContent = value;
            datePrint = value;
            const formData = new FormData();
            formData.append("order_id", orderId);
            formData.append("date_custom", value);
            try {
                const response = await fetch('actions/post_date_custom_invoice.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();
                console.log(result.message);
            } catch (error) {
                console.log(error);
            }
        };
    </script>
</body>

</html>