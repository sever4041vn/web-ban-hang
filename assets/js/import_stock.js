const importForm = document.getElementById("importForm");
const responseMessage = document.getElementById("response-message");
const historyTableBody = document.getElementById("historyTableBody");
const productNameInput = document.querySelector("#importForm .name");
const productSearchBox = document.querySelector("#importForm .search-box");

productNameInput.addEventListener("focusin", (e) => toggleShowSearchBox(e.target, "show"));
productNameInput.addEventListener("focusout", (e) => toggleShowSearchBox(e.target, "hide"));
productNameInput.addEventListener("keydown", (e) => handleProductSearchKeydown(e, productSearchBox));

const selectImportProduct = (wrapper, product) => {
    wrapper.querySelector(".id").value = product.id;
    wrapper.querySelector(".name").value = `${product.sku} - ${product.name}`;
    const searchBox = wrapper.querySelector(".search-box");
    if (searchBox) {
        searchBox.style.display = "none";
        searchBox._products = [];
    }
    const qtyInput = importForm.querySelector('input[name="quantity"]');
    if (qtyInput) {
        qtyInput.focus();
        qtyInput.select();
    }
};

const fetchImportProducts = async (inputEl) => {
    const wrapper = inputEl.parentNode;
    const searchBox = wrapper.querySelector(".search-box");
    const search = inputEl.value.trim();
    if (search === "") {
        searchBox.innerHTML = "";
        searchBox._products = [];
        searchBox.style.display = "none";
        return;
    }

    let products = [];
    try {
        const response = await abortableFetch("import-products", `actions/get_product.php?mode=autocomplete&search=${encodeURIComponent(search)}`);
        const result = await response.json();
        if (result.status === 'success') {
            products = JSON.parse(result.message);
        }
    } catch (error) {
        if (error.name === 'AbortError') return;
        products = [];
    }

    renderProductDropdown(searchBox, products, search, (product) => selectImportProduct(wrapper, product), { showPrices: false, showStock: true });
    if (document.activeElement === inputEl) {
        searchBox.style.display = "block";
    }
};

const debouncedFetchImportProducts = debounce(fetchImportProducts, 250);

const searchProducts = (e) => {
    const inputEl = e.target;
    inputEl.parentNode.querySelector(".id").value = "";
    debouncedFetchImportProducts(inputEl);
};

const toggleShowSearchBox = (target, action) => {
    const searchBox = target.parentNode.querySelector(".search-box");
    if (!searchBox) return;
    if (action == "show") {
        if (searchBox.children.length > 0) {
            searchBox.style.display = "block";
        }
    } else if (action == "hide") {
        setTimeout(() => {
            searchBox.style.display = "none";
        }, 150);
    }
};

importForm.addEventListener("submit", async (e) => {
    e.preventDefault();
    const formData = new FormData(importForm);

    try {
        const response = await fetch('actions/import_stock.php', {
            method: 'POST',
            body: formData
        });

        const result = await response.json();

        if (result.status === 'success') {
            responseMessage.innerHTML = `<div class="alert alert-success">${escapeHtml(result.message)}</div>`;
        } else {
            responseMessage.innerHTML = `<div class="alert alert-danger">${escapeHtml(result.message)}</div>`;
        }
        loadHistory();
        importForm.reset();
    } catch (error) {
        console.log(error);
        responseMessage.innerHTML = `<div class="alert alert-danger">Lỗi kết nối hệ thống!</div>`;
    }
});

const loadHistory = async () => {
    try {
        const response = await fetch(`actions/get_stock_history.php`);

        const result = await response.json();
        if (result.status === 'success') {
            let logs = "";
            JSON.parse(result.message).forEach(log => {
                logs = logs + `<tr><td><small>${escapeHtml(log.created_at)}</small></td><td class="fw-bold">${escapeHtml(log.product_name)}</td><td><span class="text-success">+${escapeHtml(log.quantity)}</span></td><td>${escapeHtml(log.note || "")}</td></tr>`;
            });
            historyTableBody.innerHTML = logs;
        } else {
            historyTableBody.innerHTML = `<tr><td colspan="4"><div class="alert alert-danger mb-0">Lỗi kết nối hệ thống!</div></td></tr>`;
        }
    } catch (error) {
        console.log(error);
        historyTableBody.innerHTML = `<tr><td colspan="4"><div class="alert alert-danger mb-0">Lỗi kết nối hệ thống!</div></td></tr>`;
    }
};

loadHistory();