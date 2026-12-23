<?php //include 'db.php'; ?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Sản phẩm</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <?php require("header.html"); ?>
<div class="container mt-4">
    <h2 class="mb-3">📦 Sản Phẩm</h2>
    <div class="card card-body mb-3 shadow-sm">
        <div class="row g-2 align-items-center">
            <div class="col-md-5">
                <div class="input-group">
                    <input id="search" type="text" name="sku" class="form-control" placeholder="Tìm tên (có/không dấu), SKU, nhiều từ khóa (VD: ong 21, day dien)...">
                    <button id="clearSearchBtn" type="button" class="btn btn-outline-secondary search-clear-btn" style="display: none;" title="Xóa từ khóa">&times;</button>
                </div>
            </div>
            <div class="col-md-2">
                <select id="categoryFilter" class="form-select" title="Lọc theo danh mục">
                    <option value="">Tất cả danh mục</option>
                </select>
            </div>
            <div class="col-md-2">
                <select id="stockFilter" class="form-select" title="Lọc theo tồn kho">
                    <option value="">Tất cả tồn kho</option>
                    <option value="in_stock">Còn hàng (&gt; 0)</option>
                    <option value="low_stock">Sắp hết (1 - 5)</option>
                    <option value="out_of_stock">Hết / Âm kho (&le; 0)</option>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <select id="sortFilter" class="form-select" title="Sắp xếp">
                    <option value="">Mặc định (Phù hợp nhất)</option>
                    <option value="newest">Mới nhất</option>
                    <option value="name_asc">Tên A &rarr; Z</option>
                    <option value="name_desc">Tên Z &rarr; A</option>
                    <option value="stock_asc">Tồn kho thấp &rarr; cao</option>
                    <option value="stock_desc">Tồn kho cao &rarr; thấp</option>
                    <option value="price_asc">Giá bán 1 thấp &rarr; cao</option>
                    <option value="price_desc">Giá bán 1 cao &rarr; thấp</option>
                </select>
                <button id="resetFiltersBtn" type="button" class="btn btn-outline-secondary text-nowrap" style="display: none;" title="Đặt lại bộ lọc">Đặt lại</button>
            </div>
            <div class="col-12" id="response-message"></div>
        </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
        <div id="productSummary" class="text-muted small">Đang tải...</div>
        <div class="d-flex align-items-center gap-1">
            <button id="prevPageBtn" onclick="toPage('prev')" class="btn btn-sm btn-outline-secondary">&lt;</button>
            <input onchange="toPage('go')" id="gotopage" type="number" min="1" class="form-control form-control-sm text-center" style="width: 75px">
            <span id="totalPagesLabel" class="small text-muted px-1">/ 1</span>
            <button id="nextPageBtn" onclick="toPage('next')" class="btn btn-sm btn-outline-secondary">&gt;</button>
        </div>
    </div>

    <table class="table table-hover bg-white shadow-sm align-middle">
        <thead class="table-dark">
            <tr>
                <th>SKU</th>
                <th>Tên Sản Phẩm</th>
                <th>Số Lượng Tồn Kho</th>
                <th>Đơn Vị Tính</th>
                <th>Giá Nhập</th>
                <th>Giá Bán 1</th>
                <th>Giá Bán 2</th>
                <th>Thao tác</th>
            </tr>
        </thead>
        <tbody id="products">
           
        </tbody>
    </table>
</div>
<script src="/assets/js/products.js"></script>
<script src="/assets/js/delete_product.js"></script>
</body>
</html>
