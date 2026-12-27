<?php
    $invoice_no = $_GET["invoice_no"]?? 0;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sửa hóa đơn</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
</head>
<body onload="updateTable()">
    
    <?php require("header.html"); ?>
    <div class="container mt-4">
        <div class="row">
            <div class="col-md-12">
                <div class="card shadow-sm">
                    <div class="card-header bg-primary text-white">
                        <h5>🛒 Sửa Hóa Đơn <?= htmlspecialchars($invoice_no, ENT_QUOTES, 'UTF-8') ?></h5>
                    </div>
                    <div class="card-body">
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Khách hàng</label>
                                <div class="mb-3 position-relative">
                                    <input id="customer_name" oninput="searchCustomers(event)" class="name form-control" type="text" placeholder="Nhập tên khách hàng">
                                    <input id="id" style="display: none;" name="customer_id" oninput="searchCustomers(event)" class="id form-control" type="text">
                                    <div style="display: none;" class="z-3 l-0 w-100 search-box bg-white position-absolute row"></div>
                                </div>
                                <input id="address" type="text" name="address" class="form-control mt-10" placeholder="Nhập địa chỉ" required>
                            </div>
                        </div>
                    </div>
                    
                    <table class="table table-bordered align-middle">
                        <thead class="table-light">
                            <tr>
                                <th class="mw-50">Sản phẩm</th>
                                <th width="100">Đơn vị tính</th>
                                <th width="100">Số lượng</th>
                                <th width="150">Đơn giá 1</th>
                                <th width="150">Đơn giá 2</th>
                                <th width="150">Thành tiền</th>
                                <th width="100"></th>
                                <th width="50"></th>
                            </tr>
                        </thead>
                        <tbody id="invoiceItems">
                        </tbody>
                            <tfoot>
                                    <tr>
                                        <td colspan="3" class="text-end fw-bold">Tổng cộng toa hàng:</td>
                                        <td colspan="2" class="text-danger fw-bold h5" id="totalDisplay">0 ₫</td>
                                    </tr>
                                    <tr>
                                        <td colspan="3" class="text-end fw-bold">
                                            <input id="label_1" type="text" class="form-control" style="text-align: right" value="Tổng công nợ trước:">
                                        </td>
                                        <td colspan="2" class="text-success fw-bold h5" id="amount1Display">
                                            <input type="text" class="form-control amount" value="0" oninput="formatCurrency(this); updateTotal()">
                                            <input id="amount_1" type="hidden" class="form-control" value="0">
                                        </td>
                                    </tr>
                                    <tr>
                                        <td colspan="3" class="text-end fw-bold">
                                            <input id="label_3" type="text" class="form-control" style="text-align: right" value="Đã thanh toán:">
                                        </td>
                                        <td colspan="2" class="text-success fw-bold h5" id="paidDisplay">
                                            <input type="text" class="form-control amount" value="0" oninput="formatCurrency(this); updateTotal()">
                                            <input id="paid" type="hidden" class="form-control" value="0">
                                        </td>
                                    </tr>
                                    <tr>
                                        <td colspan="3" class="text-end fw-bold">
                                            <input id="label_2" type="text" class="form-control" style="text-align: right" value="Tổng cộng thanh toán: ">
                                        </td>
                                        <td colspan="2" class="text-success fw-bold h5" id="amount2Display">
                                            <input type="text" class="form-control amount" value="0" oninput="formatCurrency(this)">
                                            <input id="amount_2" type="hidden" class="form-control" value="0">
                                        </td>
                                    </tr>
                            </tfoot>
                        </table>
                        
                        <div class="text-end mt-3">
                            <div id="response-message"></div>
                            <button id="submitInvoiceBtn" type="button" onclick="submitInvoice()" class="btn btn-success btn-lg px-5">
                                <i class="bi bi-printer"></i> Lưu & In hóa đơn
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <script src="../assets/js/update_order.js"></script>
</body>
</html>