<?php
date_default_timezone_set('Asia/Ho_Chi_Minh');
$defaultFrom = date('Y-m-01');
$defaultTo   = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Xuất / Nhập Hóa Đơn</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <?php require("header.html"); ?>

    <div class="container mt-4 mb-5">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <h2 class="mb-0">Xuất &amp; Nhập Hóa Đơn</h2>
            <div class="btn-group" role="tablist">
                <button id="tabExportBtn" type="button" class="btn btn-primary" onclick="switchTransferTab('export')">
                    📤 Xuất hóa đơn
                </button>
                <button id="tabImportBtn" type="button" class="btn btn-outline-primary" onclick="switchTransferTab('import')">
                    📥 Nhập hóa đơn
                </button>
            </div>
        </div>

        <!-- ==================== TAB 1: XUẤT HÓA ĐƠN ==================== -->
        <section id="exportPanel">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-primary text-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h5 class="mb-0">📤 Xuất hóa đơn theo khoảng thời gian</h5>
                    <div class="d-flex flex-wrap gap-1">
                        <button type="button" class="btn btn-sm btn-light" onclick="setExportRangePreset('today')">Hôm nay</button>
                        <button type="button" class="btn btn-sm btn-light" onclick="setExportRangePreset('yesterday')">Hôm qua</button>
                        <button type="button" class="btn btn-sm btn-light" onclick="setExportRangePreset('last7')">7 ngày qua</button>
                        <button type="button" class="btn btn-sm btn-light" onclick="setExportRangePreset('thisMonth')">Tháng này</button>
                        <button type="button" class="btn btn-sm btn-light" onclick="setExportRangePreset('lastMonth')">Tháng trước</button>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label fw-bold mb-1">Từ ngày</label>
                            <input type="date" id="expFromDate" class="form-control" value="<?= $defaultFrom ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-bold mb-1">Đến ngày</label>
                            <input type="date" id="expToDate" class="form-control" value="<?= $defaultTo ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold mb-1">Lọc tên khách / mã hóa đơn</label>
                            <input type="text" id="expSearch" class="form-control" placeholder="Để trống để lấy tất cả...">
                        </div>
                        <div class="col-md-2">
                            <button type="button" class="btn btn-primary w-100" onclick="loadExportPreview()">
                                Xem trước
                            </button>
                        </div>
                    </div>
                    <div id="exportMessage" class="mt-2"></div>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div id="exportSummary" class="fw-semibold text-dark">Đang tải danh sách...</div>
                        <div class="d-flex flex-wrap gap-2">
                            <button id="expRestoreBtn" type="button" class="btn btn-outline-secondary" style="display: none;" onclick="restoreExportList()">
                                Khôi phục đơn đã bỏ
                            </button>
                            <button id="expXlsxBtn" type="button" class="btn btn-success" onclick="exportSelectedOrders('xlsx')" disabled>
                                Xuất Excel (.xlsx)
                            </button>
                            <button id="expJsonBtn" type="button" class="btn btn-outline-primary" onclick="exportSelectedOrders('json')" disabled>
                                Xuất JSON (.json)
                            </button>
                        </div>
                    </div>

                    <div class="small text-muted mb-2">
                        Mẹo: Bạn có thể bỏ tick hoặc bấm <strong>Xóa</strong> để loại các đơn không muốn xuất. Thao tác này chỉ xóa khỏi danh sách xuất tạm thời, <strong>không</strong> xóa hóa đơn trong cơ sở dữ liệu.
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover table-bordered align-middle bg-white mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th class="text-center" style="width: 44px;">
                                        <input type="checkbox" id="expSelectAll" class="form-check-input" checked onchange="toggleAllExport(this.checked)">
                                    </th>
                                    <th>Mã hóa đơn</th>
                                    <th>Ngày tạo</th>
                                    <th>Khách hàng</th>
                                    <th class="text-center">SL món</th>
                                    <th class="text-end">Tổng tiền hàng</th>
                                    <th class="text-end">Đã thanh toán</th>
                                    <th class="text-end">Cần thanh toán</th>
                                    <th class="text-center" style="width: 150px;">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody id="exportTableBody">
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-4">Đang tải dữ liệu...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>

        <!-- ==================== TAB 2: NHẬP HÓA ĐƠN ==================== -->
        <section id="importPanel" style="display: none;">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0">📥 Nhập hóa đơn từ file (.xlsx hoặc .json)</h5>
                </div>
                <div class="card-body">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-9">
                            <label class="form-label fw-bold mb-1">Chọn file hóa đơn đã xuất từ hệ thống</label>
                            <input type="file" id="importFileInput" class="form-control" accept=".xlsx,.json">
                        </div>
                        <div class="col-md-3">
                            <button id="previewImportBtn" type="button" class="btn btn-success w-100" onclick="uploadAndPreviewImport()">
                                Đọc &amp; Xem trước
                            </button>
                        </div>
                    </div>
                    <div class="small text-muted mt-2">
                        Hỗ trợ file <strong>Excel (.xlsx)</strong> 2 sheet hoặc <strong>JSON (.json)</strong> xuất từ mục Xuất hóa đơn. Hóa đơn chỉ được lưu vào hệ thống sau khi bạn kiểm tra và bấm <strong>Xác nhận nhập</strong>.
                    </div>
                    <div id="importMessage" class="mt-2"></div>
                </div>
            </div>

            <div id="importPreviewCard" class="card shadow-sm" style="display: none;">
                <div class="card-body">
                    <!-- Bộ lọc trên dữ liệu xem trước trước khi nhập -->
                    <div class="row g-2 align-items-end mb-3 pb-3 border-bottom">
                        <div class="col-md-2">
                            <label class="form-label fw-bold mb-1 small">Lọc từ ngày</label>
                            <input type="date" id="impFromDate" class="form-control form-control-sm" onchange="renderImportTable()">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-bold mb-1 small">Đến ngày</label>
                            <input type="date" id="impToDate" class="form-control form-control-sm" onchange="renderImportTable()">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-bold mb-1 small">Trạng thái</label>
                            <select id="impStatusFilter" class="form-select form-select-sm" onchange="renderImportTable()">
                                <option value="">Tất cả</option>
                                <option value="new">Chỉ đơn mới</option>
                                <option value="duplicate">Chỉ đơn trùng mã</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-bold mb-1 small">Tìm khách / mã HĐ</label>
                            <input type="text" id="impSearch" class="form-control form-control-sm" placeholder="Nhập tên hoặc mã..." oninput="renderImportTable()">
                        </div>
                        <div class="col-md-3 d-flex flex-wrap gap-1 justify-content-end">
                            <button type="button" class="btn btn-sm btn-outline-warning text-dark" onclick="removeDuplicateImportOrders()">
                                Xóa hết đơn trùng
                            </button>
                            <button id="impRestoreBtn" type="button" class="btn btn-sm btn-outline-secondary" style="display: none;" onclick="restoreImportList()">
                                Khôi phục file
                            </button>
                        </div>
                    </div>

                    <!-- Tóm tắt & cấu hình nhập -->
                    <div class="row g-3 align-items-center mb-3 p-3 bg-light rounded border">
                        <div class="col-lg-5">
                            <div id="importSummary" class="fw-semibold text-dark"></div>
                        </div>
                        <div class="col-lg-4">
                            <label class="form-label fw-bold small mb-1">Nếu có đơn trùng mã hóa đơn:</label>
                            <select id="duplicateMode" class="form-select form-select-sm mb-2">
                                <option value="skip">Bỏ qua đơn trùng mã (Khuyên dùng)</option>
                                <option value="overwrite">Ghi đè (cập nhật lại đơn đã có)</option>
                                <option value="rename">Tự sinh mã hóa đơn mới (giữ cả 2)</option>
                            </select>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="adjustStockCheck">
                                <label class="form-check-label small" for="adjustStockCheck">
                                    Trừ tồn kho sản phẩm tương ứng khi nhập
                                </label>
                            </div>
                        </div>
                        <div class="col-lg-3 text-lg-end">
                            <button id="confirmImportBtn" type="button" class="btn btn-success btn-lg w-100" onclick="confirmImportOrders()" disabled>
                                Xác nhận nhập
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover table-bordered align-middle bg-white mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th class="text-center" style="width: 44px;">
                                        <input type="checkbox" id="impSelectAll" class="form-check-input" checked onchange="toggleAllImport(this.checked)">
                                    </th>
                                    <th>Trạng thái</th>
                                    <th>Mã hóa đơn</th>
                                    <th>Ngày tạo</th>
                                    <th>Khách hàng</th>
                                    <th class="text-center">SL món</th>
                                    <th class="text-end">Tổng tiền hàng</th>
                                    <th class="text-end">Đã thanh toán</th>
                                    <th class="text-end">Cần thanh toán</th>
                                    <th class="text-center" style="width: 150px;">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody id="importTableBody">
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <!-- Modal xem chi tiết từng hóa đơn (dùng native <dialog>, không cần Bootstrap JS) -->
    <dialog id="orderDetailDialog" class="order-detail-dialog">
        <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3">
            <h5 id="detailDialogTitle" class="mb-0 fw-bold">Chi tiết hóa đơn</h5>
            <button type="button" class="btn-close" aria-label="Đóng" onclick="closeOrderDetail()"></button>
        </div>
        <div id="detailDialogMeta" class="mb-3 small"></div>
        <div class="table-responsive mb-3">
            <table class="table table-sm table-bordered align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width: 48px;">STT</th>
                        <th>SKU</th>
                        <th>Tên hàng</th>
                        <th class="text-center">ĐVT</th>
                        <th class="text-center">SL</th>
                        <th class="text-end">Đơn giá</th>
                        <th class="text-end">Thành tiền</th>
                    </tr>
                </thead>
                <tbody id="detailDialogItems"></tbody>
            </table>
        </div>
        <div id="detailDialogTotals" class="text-end mb-3"></div>
        <div class="d-flex justify-content-between align-items-center pt-2 border-top">
            <button id="detailRemoveBtn" type="button" class="btn btn-outline-danger">
                Xóa đơn này khỏi danh sách
            </button>
            <button type="button" class="btn btn-secondary" onclick="closeOrderDetail()">Đóng</button>
        </div>
    </dialog>

    <script src="/assets/js/order_transfer.js"></script>
</body>
</html>
