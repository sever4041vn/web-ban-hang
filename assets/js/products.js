const productsDiv = document.getElementById("products");
const search = document.getElementById("search");
const clearSearchBtn = document.getElementById("clearSearchBtn");
const categoryFilter = document.getElementById("categoryFilter");
const stockFilter = document.getElementById("stockFilter");
const sortFilter = document.getElementById("sortFilter");
const resetFiltersBtn = document.getElementById("resetFiltersBtn");
const productSummary = document.getElementById("productSummary");
const prevPageBtn = document.getElementById("prevPageBtn");
const nextPageBtn = document.getElementById("nextPageBtn");
const totalPagesLabel = document.getElementById("totalPagesLabel");

let searchValue = search.value;
let page = 1;
let totalPages = 1;

const updateFilterButtonsVisibility = () => {
    const hasSearch = search.value.trim() !== "";
    const hasAnyFilter = hasSearch || categoryFilter.value !== "" || stockFilter.value !== "" || sortFilter.value !== "";
    if (clearSearchBtn) clearSearchBtn.style.display = hasSearch ? "" : "none";
    if (resetFiltersBtn) resetFiltersBtn.style.display = hasAnyFilter ? "" : "none";
};

// debounce 250ms: chỉ gọi API sau khi người dùng ngừng gõ, tránh bắn request mỗi phím
const debouncedGetProducts = debounce(() => {
    page = 1;
    document.getElementById("gotopage").value = page;
    getProducts(searchValue, page);
}, 250);

search.addEventListener("input", () => {
    searchValue = search.value;
    updateFilterButtonsVisibility();
    debouncedGetProducts();
});

search.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && search.value !== "") {
        search.value = "";
        searchValue = "";
        page = 1;
        updateFilterButtonsVisibility();
        getProducts("", 1);
    }
});

// Phím tắt "/" để nhảy nhanh vào ô tìm kiếm khi không đang nhập liệu ở ô khác
document.addEventListener("keydown", (e) => {
    if (e.key === "/" && !e.ctrlKey && !e.metaKey && !e.altKey) {
        const tag = document.activeElement?.tagName;
        if (tag !== "INPUT" && tag !== "TEXTAREA" && tag !== "SELECT") {
            e.preventDefault();
            search.focus();
            search.select();
        }
    }
});

if (clearSearchBtn) {
    clearSearchBtn.addEventListener("click", () => {
        search.value = "";
        searchValue = "";
        page = 1;
        updateFilterButtonsVisibility();
        getProducts("", 1);
        search.focus();
    });
}

[categoryFilter, stockFilter, sortFilter].forEach((el) => {
    if (!el) return;
    el.addEventListener("change", () => {
        page = 1;
        document.getElementById("gotopage").value = page;
        updateFilterButtonsVisibility();
        getProducts(searchValue, page);
    });
});

if (resetFiltersBtn) {
    resetFiltersBtn.addEventListener("click", () => {
        search.value = "";
        searchValue = "";
        categoryFilter.value = "";
        stockFilter.value = "";
        sortFilter.value = "";
        page = 1;
        document.getElementById("gotopage").value = page;
        updateFilterButtonsVisibility();
        getProducts("", 1);
    });
}

// Tải danh mục vào bộ lọc
const loadCategoryFilter = async () => {
    if (!categoryFilter) return;
    try {
        const response = await fetch("actions/get_category.php");
        const result = await response.json();
        if (result.status === "success") {
            const categories = JSON.parse(result.message);
            let options = `<option value="">Tất cả danh mục</option>`;
            categories.forEach((c) => {
                options += `<option value="${escapeHtml(c.id)}">${escapeHtml(c.name)}</option>`;
            });
            options += `<option value="none">Chưa phân loại</option>`;
            categoryFilter.innerHTML = options;
        }
    } catch (error) {
        console.log(error);
    }
};
loadCategoryFilter();

// Lấy sản phẩm
const getProducts = async (searchQuery = searchValue, currentPage = page) => {
    try {
        const params = new URLSearchParams();
        if (searchQuery && searchQuery.trim() !== "") {
            params.set("search", searchQuery.trim());
        }
        params.set("page", currentPage);
        if (categoryFilter && categoryFilter.value !== "") {
            params.set("category_id", categoryFilter.value);
        }
        if (stockFilter && stockFilter.value !== "") {
            params.set("stock_filter", stockFilter.value);
        }
        if (sortFilter && sortFilter.value !== "") {
            params.set("sort", sortFilter.value);
        }

        // abortableFetch: nếu người dùng gõ tiếp trước khi request cũ trả lời xong,
        // request cũ sẽ bị hủy -> tránh kết quả cũ "về trễ" ghi đè kết quả mới
        const response = await abortableFetch("products", `actions/get_product.php?${params.toString()}`);
        const result = await response.json();

        if (result.status === 'success') {
            let products = "";
            const productsJson = JSON.parse(result.message);
            const total = Number(result.total ?? productsJson.length);
            const limit = Number(result.limit ?? 25);
            page = Number(result.page ?? currentPage) || 1;
            totalPages = Math.max(1, Number(result.total_pages ?? 1));

            const pageInput = document.getElementById("gotopage");
            if (pageInput) {
                pageInput.value = page;
                pageInput.max = totalPages;
            }
            if (totalPagesLabel) totalPagesLabel.textContent = `/ ${totalPages}`;
            if (prevPageBtn) prevPageBtn.disabled = page <= 1;
            if (nextPageBtn) nextPageBtn.disabled = page >= totalPages;

            if (productSummary) {
                if (total === 0) {
                    productSummary.textContent = "Không có sản phẩm nào phù hợp";
                } else {
                    const fromIdx = (page - 1) * limit + 1;
                    const toIdx = Math.min(page * limit, total);
                    productSummary.textContent = `Hiển thị ${fromIdx}–${toIdx} / ${total.toLocaleString('vi-VN')} sản phẩm`;
                }
            }

            if (productsJson.length == 0) {
                productsDiv.innerHTML = `<tr><td colspan="8" class="text-center text-muted py-4">Không tìm thấy sản phẩm phù hợp</td></tr>`;
            } else {
                const activeQuery = (searchQuery || "").trim();
                productsJson.map(product => {
                    const safeSku = escapeHtml(product["sku"]);
                    const safeName = escapeHtml(product["name"]);
                    const safeId = escapeHtml(product["id"]);
                    const stockVal = parseFloat(product["stock_quantity"]);
                    const stockClass = stockVal <= 0 ? "text-danger fw-bold" : (stockVal <= 5 ? "text-warning fw-bold" : "");

                    products = products + `<tr id="${safeId}" data-id="${safeId}">
                    <td>${highlightMatches(product["sku"], activeQuery)}</td>
                    <td ondblclick="changeNameFocus(this)" class="product_name" data-name="${safeName}">${highlightMatches(product["name"], activeQuery)}</td>
                    <td ondblclick="changeStockFocus(this)" class="stock_quantity ${stockClass}" data-stock="${stockVal}">${stockVal}</td>
                    <td>${highlightMatches(product["unit"], activeQuery)}</td>
                    <td ondblclick="changePriceFocus(this)" class="cost_price" data-price="${product["cost_price"]}" data-show="true">
                        * ₫
                    </td>
                    <td ondblclick="changePriceFocus(this)" class="selling_price_1" data-price="${product["selling_price_1"]}">
                        ${Intl.NumberFormat('vi-VN').format(product["selling_price_1"])} ₫
                    </td>
                    <td ondblclick="changePriceFocus(this)" class="selling_price_2" data-price="${product["selling_price_2"]}">
                        ${Intl.NumberFormat('vi-VN').format(product["selling_price_2"])} ₫
                    </td>
                    <td>
                        <button onclick="showHideProfit(${Number(product["id"])})" class="btn btn-sm btn-outline-secondary">Xem giá nhập</button>
                        <button data-sku="${safeSku}" data-name="${safeName}" data-id="${safeId}" onclick="deleteProduct(this.dataset.sku, this.dataset.name, this.dataset.id)" class="btn btn-sm btn-danger">Xóa</button>
                    </td>
                    </tr>`;
                });
                productsDiv.innerHTML = products;
            }
        } else {
            productsDiv.innerHTML = `<tr><td colspan="8"><div class="alert alert-danger mb-0">Lỗi kết nối hệ thống!</div></td></tr>`;
        }
    } catch (error) {
        if (error.name === 'AbortError') return;
        console.log(error);
        productsDiv.innerHTML = `<tr><td colspan="8"><div class="alert alert-danger mb-0">Lỗi kết nối hệ thống!</div></td></tr>`;
    }
};

const toPage = (action) => {
    if (action == "prev" || action == "add") {
        page = Math.max(1, page - 1);
    } else if (action == "next" || action == "minus") {
        page = Math.min(totalPages, page + 1);
    } else if (action == "go") {
        const parsed = parseInt(document.getElementById("gotopage").value, 10);
        page = isNaN(parsed) || parsed < 1 ? 1 : Math.min(totalPages, parsed);
    }
    document.getElementById("gotopage").value = page;
    getProducts(searchValue, page);
};
toPage("init");

// Xem giá nhập
const showHideProfit = (id) => {
    const div = document.getElementById(id).getElementsByClassName("cost_price")[0];

    if (div.getAttribute("data-show") == "true") {
        div.innerHTML = `${Intl.NumberFormat('vi-VN').format(div.getAttribute("data-price"))} ₫`;
        div.setAttribute("data-show", "false");
    } else {
        div.innerHTML = `* ₫`;
        div.setAttribute("data-show", "true");
    }
};

// Chỉnh sửa tồn kho
const changeStockFocus = (target) => {
    if (target.querySelector("input")) return;
    const product = target.parentElement;
    const product_id = product.getAttribute("data-id");
    target.innerHTML = "";
    const input = document.createElement("input");
    input.className = "form-control";
    input.style.width = "110px";
    input.value = target.getAttribute("data-stock");
    target.appendChild(input);
    input.focus();
    let handled = false;
    const commit = () => {
        if (handled) return;
        handled = true;
        changeStock(product_id, input.value);
    };
    input.addEventListener("focusout", commit);
    input.addEventListener("keydown", (e) => {
        if (e.key === "Enter") {
            e.preventDefault();
            commit();
        } else if (e.key === "Escape") {
            handled = true;
            getProducts(searchValue, page);
        }
    });
};

// Chỉnh sửa tên hàng
const changeNameFocus = (target) => {
    if (target.querySelector("input")) return;
    const product = target.parentElement;
    const product_id = product.getAttribute("data-id");
    target.innerHTML = "";
    const input = document.createElement("input");
    input.className = "form-control";
    input.style.minWidth = "180px";
    input.value = target.getAttribute("data-name");
    target.appendChild(input);
    input.focus();
    let handled = false;
    const commit = () => {
        if (handled) return;
        handled = true;
        changeName(product_id, input.value);
    };
    input.addEventListener("focusout", commit);
    input.addEventListener("keydown", (e) => {
        if (e.key === "Enter") {
            e.preventDefault();
            commit();
        } else if (e.key === "Escape") {
            handled = true;
            getProducts(searchValue, page);
        }
    });
};

// Chỉnh sửa giá
const changePriceFocus = (target) => {
    if (target.querySelector("input")) return;
    const product = target.parentElement;
    const product_id = product.getAttribute("data-id");
    const cost_price = product.getElementsByClassName("cost_price")[0].getAttribute("data-price");
    const selling_price_1 = product.getElementsByClassName("selling_price_1")[0].getAttribute("data-price");
    const selling_price_2 = product.getElementsByClassName("selling_price_2")[0].getAttribute("data-price");
    target.innerHTML = "";
    const input = document.createElement("input");
    input.className = "form-control";
    input.style.width = "110px";
    input.value = Number(target.getAttribute("data-price")).toLocaleString('vi-VN');
    input.addEventListener("input", () => formatCurrency(input));
    target.appendChild(input);
    input.focus();

    const input2 = document.createElement("input");
    input2.className = "form-control";
    input2.style.width = "110px";
    input2.value = target.getAttribute("data-price");
    input2.hidden = true;
    input2.type = "number";
    target.appendChild(input2);

    let handled = false;
    const commit = () => {
        if (handled) return;
        handled = true;
        if (target.className == "cost_price") {
            changePrice(product_id, input2.value, selling_price_1, selling_price_2);
        } else if (target.className == "selling_price_1") {
            changePrice(product_id, cost_price, input2.value, selling_price_2);
        } else {
            changePrice(product_id, cost_price, selling_price_1, input2.value);
        }
    };
    input.addEventListener("focusout", commit);
    input.addEventListener("keydown", (e) => {
        if (e.key === "Enter") {
            e.preventDefault();
            commit();
        } else if (e.key === "Escape") {
            handled = true;
            getProducts(searchValue, page);
        }
    });
};

const showAlertMessage = (type, text) => {
    const div = document.createElement("div");
    div.className = `alert alert-${type}`;
    div.textContent = text;
    responseMessage.appendChild(div);
    setTimeout(() => {
        div.remove();
    }, 3000);
};

const changePrice = async (product_id, cost_price, selling_price_1, selling_price_2) => {
    try {
        const formData = new FormData();
        formData.append("product_id", product_id);
        formData.append("cost_price", cost_price);
        formData.append("selling_price_1", selling_price_1);
        formData.append("selling_price_2", selling_price_2);
        const response = await fetch(`actions/change_price.php`, {
            method: "POST",
            body: formData
        });

        const result = await response.json();
        if (result.status === 'success') {
            showAlertMessage("success", result.message);
        } else {
            showAlertMessage("danger", result.message);
        }
    } catch (error) {
        console.log(error);
        showAlertMessage("danger", "Lỗi kết nối máy chủ");
    }
    getProducts(searchValue, page);
};

// Thay đổi tồn kho
const changeStock = async (product_id, stock_quantity) => {
    try {
        const formData = new FormData();
        formData.append("product_id", product_id);
        formData.append("quantity", stock_quantity);

        const response = await fetch(`actions/post_stock.php`, {
            method: "POST",
            body: formData
        });

        const result = await response.json();
        if (result.status === 'success') {
            showAlertMessage("success", result.message);
        } else {
            showAlertMessage("danger", result.message);
        }
    } catch (error) {
        console.log(error);
        showAlertMessage("danger", "Lỗi kết nối máy chủ");
    }
    getProducts(searchValue, page);
};

// Thay đổi tên
const changeName = async (product_id, product_name) => {
    try {
        const formData = new FormData();
        formData.append("product_id", product_id);
        formData.append("product_name", product_name);

        const response = await fetch(`actions/update_name.php`, {
            method: "POST",
            body: formData
        });

        const result = await response.json();
        if (result.status === 'success') {
            showAlertMessage("success", result.message);
        } else {
            showAlertMessage("danger", result.message);
        }
    } catch (error) {
        console.log(error);
        showAlertMessage("danger", "Lỗi kết nối máy chủ");
    }
    getProducts(searchValue, page);
};

function formatCurrency(input) {
    let value = input.value;

    // 1. Kiểm tra xem có dấu trừ ở đầu không
    const isNegative = value.startsWith('-');

    // 2. Lấy giá trị số (loại bỏ tất cả ký tự không phải số)
    let digits = value.replace(/\D/g, "");

    // 3. Định dạng phần số với dấu chấm hàng nghìn
    let formatted = digits !== "" ? Number(digits).toLocaleString('vi-VN') : 0;

    // 4. Ghép dấu trừ lại nếu có
    input.value = (isNegative && (digits !== "" || value === "-")) ? "-" + formatted : formatted;

    // 5. Lưu giá trị thực (số nguyên) vào ô ẩn để gửi lên PHP
    input.parentNode.querySelectorAll("input")[1].value = isNegative ? "-" + digits : digits;
}
