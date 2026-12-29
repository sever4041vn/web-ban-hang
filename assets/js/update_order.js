const responseMessage = document.getElementById("response-message");
const parsedUrl = new URL(window.location.href);
const params = new URLSearchParams(parsedUrl.search);
const invoice_no = params.get("invoice_no");
let rowCounter = 0;
let isSubmittingInvoice = false;

// Khi nhấn Enter bên trong bảng sản phẩm: nếu dòng cuối đang trống thì chuyển nhanh sang dòng trống đó, ngược lại thêm dòng mới
document.addEventListener("keydown", (e) => {
    if (e.key === "Enter" && e.target.closest("#invoiceItems") && !e.target.closest("button")) {
        const currentRow = e.target.closest("tr");
        const searchBox = currentRow?.querySelector(".search-box");
        if (e.target.classList.contains("name") && searchBox && searchBox.style.display !== "none" && (searchBox._products?.length || 0) > 0) {
            return;
        }
        e.preventDefault();
        const rows = document.querySelectorAll("#invoiceItems tr");
        const lastRow = rows[rows.length - 1];
        if (lastRow && lastRow !== currentRow && lastRow.querySelector(".name")?.value.trim() === "") {
            lastRow.querySelector(".name").focus();
        } else {
            addToTable();
        }
    }
});

document.querySelector(".name").addEventListener("focusin", (e) => toggleShowSearchBox(e.target, "show"));
document.querySelector(".name").addEventListener("focusout", (e) => toggleShowSearchBox(e.target, "hide"));

const fetchCustomers = async (inputEl) => {
    const wrapper = inputEl.parentNode;
    const searchBox = wrapper.querySelector(".search-box");
    const search = inputEl.value;
    let customers = [];
    try {
        const response = await abortableFetch("update-order-customers", `actions/get_customer.php?search=${encodeURIComponent(search)}`);
        const result = await response.json();
        if (result.status === 'success') {
            customers = JSON.parse(result.message);
        }
    } catch (error) {
        if (error.name === 'AbortError') return;
        customers = [];
    }

    searchBox.innerHTML = "";
    if (customers.length === 0) {
        searchBox.innerHTML = `<p class="mb-0 p-2 text-muted">Không tìm thấy khách hàng</p>`;
        if (document.activeElement === inputEl) searchBox.style.display = "block";
        return;
    }

    const fragment = document.createDocumentFragment();
    customers.forEach((customer) => {
        const btn = document.createElement("button");
        btn.type = "button";
        btn.className = "btn border btn-primary text-start";
        btn.textContent = `${customer.id} - ${customer.name}`;
        btn.addEventListener("mousedown", (ev) => {
            ev.preventDefault();
            wrapper.querySelector(".id").value = customer.id;
            wrapper.querySelector(".name").value = customer.name;
            const addrInput = document.getElementById("address");
            if (addrInput && !addrInput.value.trim() && customer.address) {
                addrInput.value = customer.address;
            }
            searchBox.style.display = "none";
        });
        fragment.appendChild(btn);
    });
    searchBox.appendChild(fragment);
    if (document.activeElement === inputEl) searchBox.style.display = "block";
};

// debounce: chỉ gọi API sau khi ngừng gõ ~250ms
const debouncedFetchCustomers = debounce(fetchCustomers, 250);

const searchCustomers = (e) => {
    const inputEl = e.target;
    const idInput = inputEl.parentNode.querySelector(".id");
    idInput.value = inputEl.value.trim() !== "" ? 1 : "";
    debouncedFetchCustomers(inputEl);
};

const addToTable = (data) => {
    const cost_price = 0;
    const selling_price = 0;

    if (data === undefined) {
        const rowId = ++rowCounter;
        const tr = document.createElement("tr");
        tr.innerHTML = `
                                <td class="d-none">
                                    <input class="id form-control" type="number">
                                    <input class="isChanged" type="checkbox">
                                </td>
                                <td class="position-relative">
                                    <input oninput="searchProducts(event)" class="name form-control" type="text" placeholder="Nhập tên hoặc mã SP..." autocomplete="off">
                                    <div class="search-box product-dropdown position-absolute"></div>
                                </td>
                                <td>
                                    <input class="unit form-control" type="text">
                                </td>
                                <td>
                                    <input type="number" step="any" class="form-control qty-input" value="1" min="0" oninput="calculateRow(this)" onchange="calculateRow(this)">
                                </td>
                                <td class="selling-price-cotainer">
                                    <input type="text" class="form-control selling-price-input" value="${Number(selling_price).toLocaleString('vi-VN')}" oninput="formatCurrency(this);calculateRow(this)">
                                    <input type="hidden" class="form-control selling-price" value="${selling_price}">
                                </td>
                                <td class="selling-price-cotainer position-relative">
                                    <input type="text" class="form-control selling-price-input" value="${Number(selling_price).toLocaleString('vi-VN')}" oninput="formatCurrency(this);calculateRow(this)">
                                    <input type="hidden" class="form-control selling-price" value="${selling_price}">
                                </td>
                                <td class="subtotal fw-bold">
                                    <div class="form-check m-0">
                                        <input style="cursor: pointer;" class="form-check-input price-radio" type="radio" name="price_choice_${rowId}" id="price_1_${rowId}" data-choice="1" value="0" onchange="updateSubTotal(event);" checked>
                                        <label class="form-check-label text-primary" for="price_1_${rowId}">
                                            <p class="subtotal_choice mb-0">${Number(0).toLocaleString('vi-VN')} ₫</p>
                                        </label>
                                    </div>
                                    <div class="form-check m-0">
                                        <input style="cursor: pointer;" class="form-check-input price-radio" type="radio" name="price_choice_${rowId}" id="price_2_${rowId}" data-choice="2" value="0" onchange="updateSubTotal(event);">
                                        <label class="form-check-label text-success" for="price_2_${rowId}">
                                            <p class="subtotal_choice mb-0">${Number(0).toLocaleString('vi-VN')} ₫</p>
                                        </label>
                                    </div>
                                </td>
                                <td>                 
                                    <p class="mb-0 form-control cost-price-input-p" data-price="0" data-show="true">* ₫</p>
                                    <input type="hidden" class="form-control cost-price" value="${cost_price}" onchange="calculateRow(this)">
                                    <button type="button" class="btn btn-sm btn-outline-warning" onclick="showCostPrice(this)">Hiện giá nhập</button>    
                                </td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)">Xóa</button>
                                </td>
                        `;
        document.getElementById('invoiceItems').appendChild(tr);
        const nameInput = tr.querySelector(".name");
        const productSearchBox = tr.querySelector(".search-box");
        nameInput.addEventListener("focusin", (e) => toggleShowSearchBox(e.target, "show"));
        nameInput.addEventListener("focusout", (e) => toggleShowSearchBox(e.target, "hide"));
        nameInput.addEventListener("keydown", (e) => handleProductSearchKeydown(e, productSearchBox));
        nameInput.focus();
    } else {
        data.forEach(item => {
            const rowId = ++rowCounter;
            const tr = document.createElement("tr");
            const safeName = escapeHtml(item["name"]);
            const safeUnit = escapeHtml(item["unit"]);
            const p1 = Number(item["selling_price_1"]) || 0;
            const p2 = Number(item["selling_price_2"]) || 0;
            const qty = Number(item["quantity"]) || 0;
            const isChoice2 = Number(item["choice"]) === 2;

            tr.innerHTML = `
                                    <td class="d-none">
                                        <input class="id form-control" type="number" value="${escapeHtml(item["product_id"])}">
                                        <input class="isChanged" type="checkbox" checked>
                                    </td>
                                    <td class="position-relative">
                                        <input oninput="searchProducts(event)" class="name form-control" type="text" value="${safeName}" placeholder="Nhập tên hoặc mã SP..." autocomplete="off">
                                        <div class="search-box product-dropdown position-absolute"></div>
                                    </td>
                                    <td>
                                        <input class="unit form-control" type="text" value="${safeUnit}">
                                    </td>
                                    <td>
                                        <input type="number" step="any" value="${qty}" class="form-control qty-input" oninput="calculateRow(this)" onchange="calculateRow(this)">
                                    </td>
                                    <td class="selling-price-cotainer">
                                        <input type="text" class="form-control selling-price-input" value="${p1.toLocaleString('vi-VN')}" oninput="formatCurrency(this);calculateRow(this)">
                                        <input type="hidden" class="form-control selling-price" value="${item["selling_price_1"]}">
                                    </td>
                                    <td class="selling-price-cotainer position-relative">
                                        <input type="text" class="form-control selling-price-input" value="${p2.toLocaleString('vi-VN')}" oninput="formatCurrency(this);calculateRow(this)">
                                        <input type="hidden" class="form-control selling-price" value="${item["selling_price_2"]}">
                                    </td>
                                    <td class="subtotal fw-bold">
                                        <div class="form-check m-0">
                                            <input style="cursor: pointer;" class="form-check-input price-radio" type="radio" name="price_choice_${rowId}" id="price_1_${rowId}" data-choice="1" value="${p1 * qty}" onchange="updateSubTotal(event);" ${!isChoice2 ? "checked" : ""}>
                                            <label class="form-check-label text-primary" for="price_1_${rowId}">
                                                <p class="subtotal_choice mb-0">${(p1 * qty).toLocaleString('vi-VN')} ₫</p>
                                            </label>
                                        </div>
                                        <div class="form-check m-0">
                                            <input style="cursor: pointer;" class="form-check-input price-radio" type="radio" name="price_choice_${rowId}" id="price_2_${rowId}" data-choice="2" value="${p2 * qty}" onchange="updateSubTotal(event);" ${isChoice2 ? "checked" : ""}>
                                            <label class="form-check-label text-success" for="price_2_${rowId}">
                                                <p class="subtotal_choice mb-0">${(p2 * qty).toLocaleString('vi-VN')} ₫</p>
                                            </label>
                                        </div>
                                    </td>
                                    <td>                 
                                        <p class="mb-0 form-control cost-price-input-p" data-price="${escapeHtml(item["cost_price"])}" data-show="true">* ₫</p>
                                        <input type="hidden" class="form-control cost-price" value="${escapeHtml(item["cost_price"])}" onchange="calculateRow(this)">
                                        <button type="button" class="btn btn-sm btn-outline-warning" onclick="showCostPrice(this)">Hiện giá nhập</button>    
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)">Xóa</button>
                                    </td>
                            `;

            document.getElementById('invoiceItems').appendChild(tr);
            const nameInput = tr.querySelector(".name");
            const productSearchBox = tr.querySelector(".search-box");
            nameInput.addEventListener("focusin", (e) => toggleShowSearchBox(e.target, "show"));
            nameInput.addEventListener("focusout", (e) => toggleShowSearchBox(e.target, "hide"));
            nameInput.addEventListener("keydown", (e) => handleProductSearchKeydown(e, productSearchBox));
        });
    }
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
        }, 120);
    }
};

const fetchProducts = async (inputEl) => {
    const row = inputEl.closest("tr");
    const searchBox = inputEl.parentNode.querySelector(".search-box");
    const search = inputEl.value.trim();
    if (search === "") {
        searchBox.innerHTML = "";
        searchBox._products = [];
        searchBox.style.display = "none";
        return;
    }
    let products = [];
    try {
        const response = await abortableFetch("update-order-products", `actions/get_product.php?mode=autocomplete&search=${encodeURIComponent(search)}`);
        const result = await response.json();
        if (result.status === 'success') {
            products = JSON.parse(result.message);
        }
    } catch (error) {
        if (error.name === 'AbortError') return;
        products = [];
    }

    renderProductDropdown(searchBox, products, search, (product) => addToRow(row, product), { showPrices: true, showStock: false });
    if (document.activeElement === inputEl) {
        searchBox.style.display = "block";
    }
};

// debounce: chỉ gọi API sau khi ngừng gõ ~250ms
const debouncedFetchProducts = debounce(fetchProducts, 250);

const searchProducts = (e) => {
    const inputEl = e.target;
    const row = inputEl.closest("tr");
    const id = row.querySelector(".id");
    const cost_price_p = row.querySelector(".cost-price-input-p");
    const cost_price = row.querySelector(".cost-price");
    const selling_price_cotainers = row.querySelectorAll(".selling-price-cotainer");

    id.value = 1;
    cost_price_p.textContent = "* ₫";
    cost_price_p.setAttribute("data-show", "true");
    cost_price_p.setAttribute("data-price", 0);
    cost_price.value = 0;

    // Reset cả Đơn giá 1 và Đơn giá 2 (bắt đầu từ 0)
    for (let i = 0; i < selling_price_cotainers.length; i++) {
        selling_price_cotainers[i].innerHTML = `
            <input type="text" class="form-control selling-price-input" value="0" oninput="formatCurrency(this);calculateRow(this)">
            <input type="hidden" class="form-control selling-price" value="0">
        `;
    }
    calculateRow(inputEl);
    debouncedFetchProducts(inputEl);
};

const addToRow = (row, product) => {
    const id = row.querySelector(".id");
    const isChanged = row.querySelector(".isChanged");
    const name = row.querySelector(".name");
    const unit = row.querySelector(".unit");
    const cost_price_p = row.querySelector(".cost-price-input-p");
    const cost_price = row.querySelector(".cost-price");
    const selling_price_cotainers = row.querySelectorAll(".selling-price-cotainer");
    const searchBox = name.parentNode.querySelector(".search-box");

    id.value = product.id;
    if (searchBox) {
        searchBox.style.display = "none";
        searchBox._products = [];
    }
    name.value = String(product.name || "").replace(/\r?\n/g, " ");
    unit.value = product.unit || "";
    cost_price_p.textContent = "* ₫";
    cost_price_p.setAttribute("data-show", "true");
    cost_price_p.setAttribute("data-price", product.cost_price);
    cost_price.value = product.cost_price;

    const prices = [product.selling_price_1, product.selling_price_2];
    for (let i = 0; i < selling_price_cotainers.length; i++) {
        const priceVal = prices[i] ?? 0;
        selling_price_cotainers[i].innerHTML = `
            <input type="text" class="form-control selling-price-input" value="${Number(priceVal).toLocaleString('vi-VN')}" oninput="formatCurrency(this);calculateRow(this)">
            <input type="hidden" class="form-control selling-price" value="${priceVal}">
        `;
    }

    calculateRow(name);
    if (!isChanged.checked) {
        addToTable();
        isChanged.checked = true;
    }
    row.querySelector(".qty-input").focus();
    row.querySelector(".qty-input").select();
};

const updateSubTotal = (e) => {
    calculateRow(e.target);
};

function removeRow(btn) {
    btn.closest('tr').remove();
    updateTotal();
}

function showCostPrice(btn) {
    const cost_price_input_p = btn.parentNode.parentNode.querySelector(".cost-price-input-p");
    if (cost_price_input_p.getAttribute("data-show") == "true") {
        cost_price_input_p.innerText = `${Intl.NumberFormat('vi-VN').format(cost_price_input_p.getAttribute("data-price"))} ₫`;
        cost_price_input_p.setAttribute("data-show", "false");
    } else {
        cost_price_input_p.innerText = `* ₫`;
        cost_price_input_p.setAttribute("data-show", "true");
    }
}

function calculateRow(input) {
    const row = input.closest('tr');
    if (!row) return;
    const qty = Number(row.querySelector('.qty-input').value) || 0;
    const selling_prices = row.querySelectorAll('.selling-price');
    const subtotal_choices = row.querySelector('.subtotal').querySelectorAll("div");
    for (let i = 0; i < subtotal_choices.length; i++) {
        const price = Number(selling_prices[i]?.value) || 0;
        const subtotal = price * qty;
        subtotal_choices[i].querySelector("input").value = subtotal;
        subtotal_choices[i].querySelector("p").innerText = subtotal.toLocaleString('vi-VN') + " ₫";
    }
    updateTotal();
}

function updateTotal(recalcAmount2 = true) {
    let total = 0;
    const totalDisplay = document.getElementById('totalDisplay');
    const amount1 = document.getElementById('amount_1');
    const amount2 = document.getElementById('amount_2');
    const paid = document.getElementById('paid');
    document.querySelectorAll('#invoiceItems tr').forEach(row => {
        const qty = Number(row.querySelector('.qty-input').value) || 0;
        const selling_prices = row.querySelectorAll('.selling-price');
        const price_radio_checked = row.querySelector('.price-radio:checked');
        if (!price_radio_checked || price_radio_checked.dataset.choice == "1") {
            total += qty * (Number(selling_prices[0]?.value) || 0);
        } else {
            total += qty * (Number(selling_prices[1]?.value) || 0);
        }
    });
    totalDisplay.innerText = (total).toLocaleString('vi-VN') + " ₫";
    if (recalcAmount2) {
        amount2.parentNode.querySelector(".amount").value = Intl.NumberFormat('vi-VN').format(total + (Number(amount1.value) || 0) - (Number(paid.value) || 0));
        formatCurrency(amount2.parentNode.querySelector(".amount"));
    }
}

const updateTable = async () => {
    try {
        const response = await fetch(`actions/get_order.php?invoice_no=${encodeURIComponent(invoice_no || '')}`);

        const result = await response.json();
        if (result.status === 'success') {
            const orderJson = JSON.parse(result.message);
            const itemsJson = JSON.parse(result.items);

            if (orderJson && orderJson.id) {
                responseMessage.innerHTML = ``;
                addToTable(itemsJson);
                document.getElementById("customer_name").value = orderJson["customer_name"] || "";
                document.getElementById("id").value = orderJson["customer_id"] || "";
                document.getElementById("address").value = orderJson["address"] || "";
                document.getElementById('label_1').value = orderJson["extra_label_1"] || "Tổng công nợ trước:";
                document.getElementById('label_2').value = orderJson["extra_label_2"] || "Tổng cộng thanh toán: ";
                document.getElementById('label_3').value = orderJson["extra_label_3"] || "Đã thanh toán:";

                const amount1 = document.getElementById('amount_1');
                amount1.parentNode.querySelector(".amount").value = Math.trunc(orderJson["extra_value_1"] || 0);
                const paid = document.getElementById('paid');
                paid.parentNode.querySelector(".amount").value = Math.trunc(orderJson["paid_amount"] || 0);
                const amount2 = document.getElementById('amount_2');
                amount2.parentNode.querySelector(".amount").value = Math.trunc(orderJson["debt_amount"] || 0);

                formatCurrency(amount1.parentNode.querySelector(".amount"));
                formatCurrency(paid.parentNode.querySelector(".amount"));
                formatCurrency(amount2.parentNode.querySelector(".amount"));
                // Chỉ tính lại hiển thị tổng toa hàng, giữ nguyên debt_amount đã lưu từ DB
                updateTotal(false);
            } else {
                responseMessage.innerHTML = `<div class="alert alert-danger">Không tìm thấy đơn hàng!</div>`;
            }
        } else {
            responseMessage.innerHTML = `<div class="alert alert-danger">Lỗi kết nối hệ thống!</div>`;
        }
    } catch (error) {
        console.log(error);
        responseMessage.innerHTML = `<div class="alert alert-danger">Lỗi kết nối hệ thống!</div>`;
    }
};

async function submitInvoice() {
    if (isSubmittingInvoice) return;
    if (document.getElementById("customer_name").value.trim() == "" && document.getElementById("id").value == "") {
        responseMessage.innerHTML = `<div class="alert alert-danger">Vui lòng nhập tên khách hàng</div>`;
        return;
    }
    let fail = false;
    const customer = {
        customer_id: document.getElementById("id").value || 1,
        customer_name: document.getElementById("customer_name").value,
        address: document.getElementById("address").value,
    };
    const items = [];
    document.querySelectorAll('#invoiceItems tr').forEach(row => {
        if (row.querySelector('.name').value == "" || row.querySelector('.unit').value == "" || row.querySelector('.qty-input').value == "" || row.querySelector('.selling-price').value == "") {
            fail = true;
            return;
        }
        items.push({
            product_id: row.querySelector('.id').value || 1,
            name: row.querySelector('.name').value,
            unit: row.querySelector('.unit').value,
            quantity: row.querySelector('.qty-input').value,
            cost_price: row.querySelector('.cost-price').value,
            selling_prices: [
                row.querySelectorAll('.selling-price')[0].value,
                row.querySelectorAll('.selling-price')[1].value
            ],
            choice: row.querySelector('.price-radio:checked')?.dataset.choice || "1",
        });
    });

    if (fail) {
        responseMessage.innerHTML = `<div class="alert alert-danger">Vui lòng nhập hết thông tin các dòng hoặc xóa dòng đó</div>`;
        return;
    }
    const order = {
        extra_label_1: document.getElementById("label_1").value,
        extra_value_1: document.getElementById("amount_1").value || 0,
        extra_label_2: document.getElementById("label_2").value,
        debt_amount: document.getElementById("amount_2").value || 0,
        extra_label_3: document.getElementById("label_3").value,
        paid_amount: document.getElementById("paid").value || 0
    };
    const formData = new FormData();
    formData.append("invoice_no", invoice_no);
    formData.append("customer", JSON.stringify(customer));
    formData.append("items", JSON.stringify(items));
    formData.append("order", JSON.stringify(order));

    const submitBtn = document.getElementById("submitInvoiceBtn");
    isSubmittingInvoice = true;
    if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.dataset.originalHtml = submitBtn.innerHTML;
        submitBtn.textContent = "Đang cập nhật...";
    }

    try {
        const response = await fetch('actions/update_order.php', {
            method: 'POST',
            body: formData
        });

        const result = await response.json();
        if (result.status === 'success') {
            responseMessage.innerHTML = `<div class="alert alert-success">Cập nhật hóa đơn thành công!</div>`;
            window.location.replace(`print_invoice.php?invoice_no=${encodeURIComponent(result.invoice_no)}`);
        } else {
            isSubmittingInvoice = false;
            if (submitBtn) {
                submitBtn.disabled = false;
                if (submitBtn.dataset.originalHtml) submitBtn.innerHTML = submitBtn.dataset.originalHtml;
            }
            responseMessage.innerHTML = `<div class="alert alert-danger">${escapeHtml(result.message)}</div>`;
        }
    } catch (error) {
        isSubmittingInvoice = false;
        if (submitBtn) {
            submitBtn.disabled = false;
            if (submitBtn.dataset.originalHtml) submitBtn.innerHTML = submitBtn.dataset.originalHtml;
        }
        responseMessage.innerHTML = `<div class="alert alert-danger">${escapeHtml(error.message || error)}</div>`;
    }
}

function formatCurrency(input) {
    const val = input.value;
    const isNeg = val.startsWith('-');
    
    // 1. Loại bỏ dấu trừ và các dấu chấm phân cách cũ
    let clean = val.replace(/^-/, '').replace(/\./g, '');
    let [intStr, decStr] = clean.split(',');

    // 2. Lọc sạch ký tự không phải số
    intStr = intStr ? intStr.replace(/\D/g, '') : '';
    decStr = decStr !== undefined ? decStr.replace(/\D/g, '') : null;

    // 3. Định dạng hiển thị (vi-VN)
    const formattedInt = intStr ? Number(intStr).toLocaleString('vi-VN') : '';
    const display = formattedInt + (decStr !== null ? ',' + decStr : '');
    input.value = (isNeg && (intStr || decStr !== null || val === '-')) ? '-' + display : display;

    // 4. Lưu giá trị float thực tế (dấu chấm thập phân) vào input ẩn
    const raw = intStr + (decStr ? '.' + decStr : '');
    const hiddenInput = input.parentNode.querySelectorAll("input")[1];
    if (hiddenInput) {
        hiddenInput.value = (isNeg && raw) ? '-' + raw : raw;
    }
}