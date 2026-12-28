// ==================== TRẠNG THÁI CHUNG ====================
let exportOriginalOrders = [];
let exportOrders = [];
const exportSelectedIds = new Set();

let importOriginalOrders = [];
let importOrders = [];
const importSelectedKeys = new Set();
let isImportingOrders = false;

const formatVnd = (n) => `${Math.round(Number(n) || 0).toLocaleString('vi-VN')} ₫`;

const formatDateTimeVi = (str) => {
    if (!str) return '';
    const d = new Date(String(str).replace(' ', 'T'));
    if (isNaN(d.getTime())) return escapeHtml(str);
    return d.toLocaleString('vi-VN');
};

const toIsoDate = (dateObj) => {
    const y = dateObj.getFullYear();
    const m = String(dateObj.getMonth() + 1).padStart(2, '0');
    const d = String(dateObj.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
};

const extractIsoDate = (str) => {
    const m = String(str || '').match(/^(\d{4}-\d{2}-\d{2})/);
    return m ? m[1] : '';
};

const showBoxMessage = (containerId, type, htmlContent) => {
    const el = document.getElementById(containerId);
    if (!el) return;
    if (!htmlContent) {
        el.innerHTML = '';
        return;
    }
    el.innerHTML = `<div class="alert alert-${type} mb-0 py-2">${htmlContent}</div>`;
};

// ==================== CHUYỂN TAB ====================
function switchTransferTab(tab) {
    const exportPanel = document.getElementById('exportPanel');
    const importPanel = document.getElementById('importPanel');
    const tabExportBtn = document.getElementById('tabExportBtn');
    const tabImportBtn = document.getElementById('tabImportBtn');

    if (tab === 'import') {
        exportPanel.style.display = 'none';
        importPanel.style.display = '';
        tabExportBtn.className = 'btn btn-outline-primary';
        tabImportBtn.className = 'btn btn-primary';
    } else {
        exportPanel.style.display = '';
        importPanel.style.display = 'none';
        tabExportBtn.className = 'btn btn-primary';
        tabImportBtn.className = 'btn btn-outline-primary';
    }
}

// ==================== TAB 1: XUẤT HÓA ĐƠN ====================
function setExportRangePreset(preset) {
    const now = new Date();
    let from = new Date(now);
    let to = new Date(now);

    if (preset === 'yesterday') {
        from.setDate(now.getDate() - 1);
        to = new Date(from);
    } else if (preset === 'last7') {
        from.setDate(now.getDate() - 6);
    } else if (preset === 'thisMonth') {
        from = new Date(now.getFullYear(), now.getMonth(), 1);
    } else if (preset === 'lastMonth') {
        from = new Date(now.getFullYear(), now.getMonth() - 1, 1);
        to = new Date(now.getFullYear(), now.getMonth(), 0);
    }

    document.getElementById('expFromDate').value = toIsoDate(from);
    document.getElementById('expToDate').value = toIsoDate(to);
    loadExportPreview();
}

async function loadExportPreview() {
    const fromDate = document.getElementById('expFromDate').value;
    const toDate = document.getElementById('expToDate').value;
    const search = document.getElementById('expSearch').value.trim();
    const tbody = document.getElementById('exportTableBody');

    showBoxMessage('exportMessage', '', '');
    tbody.innerHTML = `<tr><td colspan="9" class="text-center text-muted py-4">Đang tải danh sách hóa đơn...</td></tr>`;

    try {
        const params = new URLSearchParams({ from_date: fromDate, to_date: toDate });
        if (search) params.set('search', search);

        const response = await abortableFetch('export-preview', `actions/get_orders_for_export.php?${params.toString()}`);
        const result = await response.json();

        if (result.status !== 'success') {
            showBoxMessage('exportMessage', 'danger', escapeHtml(result.message || 'Không tải được danh sách hóa đơn.'));
            tbody.innerHTML = `<tr><td colspan="9" class="text-center text-danger py-4">Lỗi tải dữ liệu</td></tr>`;
            return;
        }

        exportOriginalOrders = result.orders || [];
        exportOrders = exportOriginalOrders.slice();
        exportSelectedIds.clear();
        exportOrders.forEach(o => exportSelectedIds.add(o.id));
        renderExportTable();
    } catch (error) {
        if (error.name === 'AbortError') return;
        console.error(error);
        showBoxMessage('exportMessage', 'danger', 'Lỗi kết nối máy chủ!');
        tbody.innerHTML = `<tr><td colspan="9" class="text-center text-danger py-4">Lỗi kết nối hệ thống</td></tr>`;
    }
}

function renderExportTable() {
    const tbody = document.getElementById('exportTableBody');
    const summaryEl = document.getElementById('exportSummary');
    const restoreBtn = document.getElementById('expRestoreBtn');
    const selectAllEl = document.getElementById('expSelectAll');
    const xlsxBtn = document.getElementById('expXlsxBtn');
    const jsonBtn = document.getElementById('expJsonBtn');

    const removedCount = exportOriginalOrders.length - exportOrders.length;
    restoreBtn.style.display = removedCount > 0 ? '' : 'none';
    if (removedCount > 0) {
        restoreBtn.textContent = `Khôi phục ${removedCount} đơn đã bỏ`;
    }

    if (exportOrders.length === 0) {
        tbody.innerHTML = `<tr><td colspan="9" class="text-center text-muted py-4">Không có hóa đơn nào trong danh sách xuất.</td></tr>`;
        summaryEl.textContent = '0 đơn được chọn để xuất';
        selectAllEl.checked = false;
        xlsxBtn.disabled = true;
        jsonBtn.disabled = true;
        return;
    }

    let selectedCount = 0;
    let totalGoods = 0;
    let totalDebt = 0;

    const rowsHtml = exportOrders.map(o => {
        const checked = exportSelectedIds.has(o.id);
        if (checked) {
            selectedCount++;
            totalGoods += Number(o.total_amount) || 0;
            totalDebt += Number(o.debt_amount) || 0;
        }
        const addrLine = o.address ? `<div class="small text-muted">${escapeHtml(o.address)}</div>` : '';
        return `
            <tr class="${checked ? '' : 'table-secondary opacity-75'}">
                <td class="text-center">
                    <input type="checkbox" class="form-check-input" ${checked ? 'checked' : ''} onchange="toggleExportOrder(${o.id}, this.checked)">
                </td>
                <td class="fw-bold text-primary">${escapeHtml(o.invoice_no)}</td>
                <td><small>${formatDateTimeVi(o.created_at)}</small></td>
                <td>
                    <div class="fw-semibold">${escapeHtml(o.customer_name || '(Khách lẻ)')}</div>
                    ${addrLine}
                </td>
                <td class="text-center"><span class="badge bg-secondary">${(o.items || []).length}</span></td>
                <td class="text-end fw-semibold text-success">${formatVnd(o.total_amount)}</td>
                <td class="text-end">${formatVnd(o.paid_amount)}</td>
                <td class="text-end fw-semibold ${Number(o.debt_amount) === 0 ? 'text-success' : 'text-danger'}">${formatVnd(o.debt_amount)}</td>
                <td class="text-center text-nowrap">
                    <button type="button" class="btn btn-sm btn-outline-primary me-1" onclick="openExportDetail(${o.id})">Xem</button>
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeExportOrder(${o.id})">Xóa</button>
                </td>
            </tr>
        `;
    }).join('');

    tbody.innerHTML = rowsHtml;
    selectAllEl.checked = selectedCount === exportOrders.length && exportOrders.length > 0;
    xlsxBtn.disabled = selectedCount === 0;
    jsonBtn.disabled = selectedCount === 0;

    summaryEl.innerHTML = `Đã chọn <strong>${selectedCount}</strong> / ${exportOrders.length} đơn &nbsp;|&nbsp; Tổng tiền hàng: <strong class="text-success">${formatVnd(totalGoods)}</strong> &nbsp;|&nbsp; Tổng cần thanh toán: <strong class="text-danger">${formatVnd(totalDebt)}</strong>`;
}

function toggleExportOrder(orderId, checked) {
    if (checked) {
        exportSelectedIds.add(orderId);
    } else {
        exportSelectedIds.delete(orderId);
    }
    renderExportTable();
}

function toggleAllExport(checked) {
    exportSelectedIds.clear();
    if (checked) {
        exportOrders.forEach(o => exportSelectedIds.add(o.id));
    }
    renderExportTable();
}

function removeExportOrder(orderId) {
    exportOrders = exportOrders.filter(o => o.id !== orderId);
    exportSelectedIds.delete(orderId);
    renderExportTable();
}

function restoreExportList() {
    exportOrders = exportOriginalOrders.slice();
    exportSelectedIds.clear();
    exportOrders.forEach(o => exportSelectedIds.add(o.id));
    renderExportTable();
}

function openExportDetail(orderId) {
    const order = exportOrders.find(o => o.id === orderId);
    if (!order) return;
    openOrderDetail(order, 'export', () => {
        removeExportOrder(orderId);
        closeOrderDetail();
    });
}

function exportSelectedOrders(format) {
    const ids = exportOrders.filter(o => exportSelectedIds.has(o.id)).map(o => o.id);
    if (ids.length === 0) {
        showBoxMessage('exportMessage', 'warning', 'Vui lòng chọn ít nhất 1 hóa đơn để xuất.');
        return;
    }

    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'actions/export_orders.php';
    form.style.display = 'none';

    const fields = {
        order_ids: JSON.stringify(ids),
        format: format,
        from_date: document.getElementById('expFromDate').value,
        to_date: document.getElementById('expToDate').value,
    };

    Object.entries(fields).forEach(([k, v]) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = k;
        input.value = v;
        form.appendChild(input);
    });

    document.body.appendChild(form);
    form.submit();
    form.remove();
}

// ==================== TAB 2: NHẬP HÓA ĐƠN ====================
const importFileInput = document.getElementById('importFileInput');
if (importFileInput) {
    importFileInput.addEventListener('change', () => {
        if (importFileInput.files && importFileInput.files.length > 0) {
            uploadAndPreviewImport();
        }
    });
}

async function uploadAndPreviewImport() {
    const fileInput = document.getElementById('importFileInput');
    if (!fileInput.files || fileInput.files.length === 0) {
        showBoxMessage('importMessage', 'warning', 'Vui lòng chọn file .xlsx hoặc .json trước.');
        return;
    }

    const btn = document.getElementById('previewImportBtn');
    btn.disabled = true;
    btn.textContent = 'Đang đọc file...';
    showBoxMessage('importMessage', 'info', 'Đang phân tích file và đối chiếu trùng lặp...');

    try {
        const formData = new FormData();
        formData.append('file', fileInput.files[0]);

        const response = await fetch('actions/preview_import_orders.php', {
            method: 'POST',
            body: formData,
        });
        const result = await response.json();

        if (result.status !== 'success') {
            showBoxMessage('importMessage', 'danger', escapeHtml(result.message || 'Không đọc được file.'));
            document.getElementById('importPreviewCard').style.display = 'none';
            return;
        }

        // Gắn khóa định danh duy nhất cho từng dòng xem trước
        importOriginalOrders = (result.orders || []).map((o, idx) => ({
            ...o,
            _key: `imp_${idx}_${o.invoice_no}`,
        }));
        importOrders = importOriginalOrders.slice();
        importSelectedKeys.clear();
        importOrders.forEach(o => importSelectedKeys.add(o._key));

        // Reset bộ lọc xem trước
        document.getElementById('impFromDate').value = '';
        document.getElementById('impToDate').value = '';
        document.getElementById('impStatusFilter').value = '';
        document.getElementById('impSearch').value = '';

        const warnHtml = (result.warnings || []).length > 0
            ? `<div class="mt-1 small">Lưu ý: ${result.warnings.map(w => escapeHtml(w)).join(' · ')}</div>`
            : '';
        showBoxMessage(
            'importMessage',
            'success',
            `Đã đọc thành công <strong>${importOrders.length}</strong> hóa đơn từ file <strong>${escapeHtml(result.file_name)}</strong>. Hãy xem trước và xóa các đơn không cần nhập bên dưới.${warnHtml}`
        );

        document.getElementById('importPreviewCard').style.display = '';
        renderImportTable();
    } catch (error) {
        console.error(error);
        showBoxMessage('importMessage', 'danger', 'Lỗi kết nối máy chủ khi đọc file.');
    } finally {
        btn.disabled = false;
        btn.textContent = 'Đọc & Xem trước';
    }
}

function getFilteredImportOrders() {
    const fromDate = document.getElementById('impFromDate').value;
    const toDate = document.getElementById('impToDate').value;
    const statusFilter = document.getElementById('impStatusFilter').value;
    const search = normalizeVietnamese(document.getElementById('impSearch').value.trim());

    return importOrders.filter(o => {
        const orderDate = extractIsoDate(o.created_at);
        if (fromDate && orderDate && orderDate < fromDate) return false;
        if (toDate && orderDate && orderDate > toDate) return false;
        if (statusFilter === 'new' && (o.exists_in_db || o.duplicate_in_file)) return false;
        if (statusFilter === 'duplicate' && !o.exists_in_db && !o.duplicate_in_file) return false;
        if (search) {
            const hay = normalizeVietnamese(`${o.invoice_no} ${o.customer_name} ${o.address}`);
            if (!hay.includes(search)) return false;
        }
        return true;
    });
}

function renderImportTable() {
    const tbody = document.getElementById('importTableBody');
    const summaryEl = document.getElementById('importSummary');
    const restoreBtn = document.getElementById('impRestoreBtn');
    const selectAllEl = document.getElementById('impSelectAll');
    const confirmBtn = document.getElementById('confirmImportBtn');

    const removedCount = importOriginalOrders.length - importOrders.length;
    restoreBtn.style.display = removedCount > 0 ? '' : 'none';
    if (removedCount > 0) {
        restoreBtn.textContent = `Khôi phục (${removedCount} đã xóa)`;
    }

    const visibleList = getFilteredImportOrders();

    // Tính tổng theo các đơn đang được tick chọn TRONG danh sách hiển thị hiện tại
    let selectedVisible = 0;
    let selectedNew = 0;
    let selectedDup = 0;
    let selectedTotal = 0;

    if (visibleList.length === 0) {
        tbody.innerHTML = `<tr><td colspan="10" class="text-center text-muted py-4">Không có hóa đơn nào phù hợp bộ lọc.</td></tr>`;
    } else {
        tbody.innerHTML = visibleList.map(o => {
            const checked = importSelectedKeys.has(o._key);
            const isDup = Boolean(o.exists_in_db || o.duplicate_in_file);
            if (checked) {
                selectedVisible++;
                if (isDup) selectedDup++; else selectedNew++;
                selectedTotal += Number(o.total_amount) || 0;
            }

            let statusBadge = `<span class="badge bg-success">Mới</span>`;
            if (o.exists_in_db) {
                statusBadge = `<span class="badge bg-warning text-dark" title="Mã hóa đơn này đã tồn tại trong hệ thống">Trùng DB</span>`;
            } else if (o.duplicate_in_file) {
                statusBadge = `<span class="badge bg-warning text-dark" title="Trùng mã hóa đơn ngay trong file tải lên">Trùng file</span>`;
            }

            const addrLine = o.address ? `<div class="small text-muted">${escapeHtml(o.address)}</div>` : '';
            const safeKeyAttr = escapeHtml(o._key);
            return `
                <tr class="${checked ? (isDup ? 'table-warning' : '') : 'table-secondary opacity-75'}">
                    <td class="text-center">
                        <input type="checkbox" class="form-check-input" ${checked ? 'checked' : ''} data-key="${safeKeyAttr}" onchange="toggleImportOrder(this.dataset.key, this.checked)">
                    </td>
                    <td>${statusBadge}</td>
                    <td class="fw-bold text-primary">${escapeHtml(o.invoice_no)}</td>
                    <td><small>${formatDateTimeVi(o.created_at)}</small></td>
                    <td>
                        <div class="fw-semibold">${escapeHtml(o.customer_name || '(Khách lẻ)')}</div>
                        ${addrLine}
                    </td>
                    <td class="text-center"><span class="badge bg-secondary">${(o.items || []).length}</span></td>
                    <td class="text-end fw-semibold text-success">${formatVnd(o.total_amount)}</td>
                    <td class="text-end">${formatVnd(o.paid_amount)}</td>
                    <td class="text-end fw-semibold ${Number(o.debt_amount) === 0 ? 'text-success' : 'text-danger'}">${formatVnd(o.debt_amount)}</td>
                    <td class="text-center text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-primary me-1" data-key="${safeKeyAttr}" onclick="openImportDetail(this.dataset.key)">Xem</button>
                        <button type="button" class="btn btn-sm btn-outline-danger" data-key="${safeKeyAttr}" onclick="removeImportOrder(this.dataset.key)">Xóa</button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    selectAllEl.checked = visibleList.length > 0 && selectedVisible === visibleList.length;
    confirmBtn.disabled = selectedVisible === 0 || isImportingOrders;
    confirmBtn.textContent = selectedVisible > 0 ? `Xác nhận nhập (${selectedVisible} đơn)` : 'Xác nhận nhập';

    summaryEl.innerHTML = `
        <div>Đang chọn nhập: <strong>${selectedVisible}</strong> / ${visibleList.length} đơn đang hiển thị (tổng giữ lại: ${importOrders.length} đơn)</div>
        <div class="small text-muted mt-1">
            Đơn mới: <strong class="text-success">${selectedNew}</strong> &nbsp;|&nbsp;
            Đơn trùng mã: <strong class="text-warning text-dark">${selectedDup}</strong> &nbsp;|&nbsp;
            Tổng tiền hàng: <strong class="text-success">${formatVnd(selectedTotal)}</strong>
        </div>
    `;
}

function toggleImportOrder(key, checked) {
    if (checked) {
        importSelectedKeys.add(key);
    } else {
        importSelectedKeys.delete(key);
    }
    renderImportTable();
}

function toggleAllImport(checked) {
    const visibleList = getFilteredImportOrders();
    visibleList.forEach(o => {
        if (checked) {
            importSelectedKeys.add(o._key);
        } else {
            importSelectedKeys.delete(o._key);
        }
    });
    renderImportTable();
}

function removeImportOrder(key) {
    importOrders = importOrders.filter(o => o._key !== key);
    importSelectedKeys.delete(key);
    renderImportTable();
}

function removeDuplicateImportOrders() {
    const before = importOrders.length;
    importOrders = importOrders.filter(o => !o.exists_in_db && !o.duplicate_in_file);
    const keepSet = new Set(importOrders.map(o => o._key));
    for (const k of Array.from(importSelectedKeys)) {
        if (!keepSet.has(k)) importSelectedKeys.delete(k);
    }
    const removed = before - importOrders.length;
    if (removed > 0) {
        showBoxMessage('importMessage', 'info', `Đã xóa ${removed} đơn trùng mã khỏi danh sách xem trước.`);
    }
    renderImportTable();
}

function restoreImportList() {
    importOrders = importOriginalOrders.slice();
    importSelectedKeys.clear();
    importOrders.forEach(o => importSelectedKeys.add(o._key));
    renderImportTable();
}

function openImportDetail(key) {
    const order = importOrders.find(o => o._key === key);
    if (!order) return;
    openOrderDetail(order, 'import', () => {
        removeImportOrder(key);
        closeOrderDetail();
    });
}

async function confirmImportOrders() {
    if (isImportingOrders) return;
    const toImport = getFilteredImportOrders().filter(o => importSelectedKeys.has(o._key));
    if (toImport.length === 0) {
        showBoxMessage('importMessage', 'warning', 'Không có hóa đơn nào được chọn để nhập.');
        return;
    }

    const dupMode = document.getElementById('duplicateMode').value;
    const adjustStock = document.getElementById('adjustStockCheck').checked;
    const dupModeLabel = {
        skip: 'Bỏ qua đơn trùng',
        overwrite: 'Ghi đè đơn trùng',
        rename: 'Tự sinh mã mới cho đơn trùng',
    }[dupMode];

    const confirmed = confirm(
        `Xác nhận nhập ${toImport.length} hóa đơn vào hệ thống?\n` +
        `- Xử lý trùng mã: ${dupModeLabel}\n` +
        `- Trừ tồn kho: ${adjustStock ? 'CÓ trừ tồn kho' : 'KHÔNG trừ tồn kho'}`
    );
    if (!confirmed) return;

    const btn = document.getElementById('confirmImportBtn');
    isImportingOrders = true;
    btn.disabled = true;
    btn.textContent = 'Đang nhập dữ liệu...';

    try {
        // Bỏ trường nội bộ trước khi gửi lên server
        const cleanPayload = toImport.map(({ _key, exists_in_db, existing_order, duplicate_in_file, ...rest }) => rest);

        const formData = new FormData();
        formData.append('orders', JSON.stringify(cleanPayload));
        formData.append('duplicate_mode', dupMode);
        formData.append('adjust_stock', adjustStock ? '1' : '0');

        const response = await fetch('actions/import_orders.php', {
            method: 'POST',
            body: formData,
        });
        const result = await response.json();

        if (result.status === 'success') {
            let extra = '';
            if (result.renamed && result.renamed.length > 0) {
                extra = `<div class="small mt-1">Mã đổi mới: ${result.renamed.map(r => escapeHtml(r)).join(', ')}</div>`;
            }
            showBoxMessage(
                'importMessage',
                'success',
                `<strong>${escapeHtml(result.message)}</strong> <a href="orders.php" class="ms-2 fw-bold">Xem danh sách hóa đơn &rarr;</a>${extra}`
            );
            // Xóa các đơn vừa xử lý khỏi danh sách chờ nhập để tránh bấm nhập trùng 2 lần
            const processedKeys = new Set(toImport.map(o => o._key));
            importOrders = importOrders.filter(o => !processedKeys.has(o._key));
            processedKeys.forEach(k => importSelectedKeys.delete(k));
            renderImportTable();
            // Tải lại tab Xuất để phản ánh các hóa đơn mới vừa nhập
            loadExportPreview();
        } else {
            showBoxMessage('importMessage', 'danger', escapeHtml(result.message || 'Nhập hóa đơn thất bại.'));
        }
    } catch (error) {
        console.error(error);
        showBoxMessage('importMessage', 'danger', 'Lỗi kết nối máy chủ khi nhập hóa đơn.');
    } finally {
        isImportingOrders = false;
        renderImportTable();
    }
}

// ==================== MODAL XEM CHI TIẾT HÓA ĐƠN ====================
let currentDetailRemoveHandler = null;

function openOrderDetail(order, mode, onRemove) {
    const dialog = document.getElementById('orderDetailDialog');
    const titleEl = document.getElementById('detailDialogTitle');
    const metaEl = document.getElementById('detailDialogMeta');
    const itemsEl = document.getElementById('detailDialogItems');
    const totalsEl = document.getElementById('detailDialogTotals');
    const removeBtn = document.getElementById('detailRemoveBtn');

    titleEl.textContent = `Chi tiết hóa đơn ${order.invoice_no}`;

    let dupNote = '';
    if (mode === 'import' && order.exists_in_db && order.existing_order) {
        dupNote = `<div class="alert alert-warning py-1 px-2 mt-2 mb-0">
            Mã hóa đơn <strong>${escapeHtml(order.invoice_no)}</strong> đã tồn tại trong hệ thống (Khách: ${escapeHtml(order.existing_order.customer_name || '')}, Tổng: ${formatVnd(order.existing_order.total_amount)}).
        </div>`;
    }

    metaEl.innerHTML = `
        <div class="row g-2">
            <div class="col-md-6"><strong>Khách hàng:</strong> ${escapeHtml(order.customer_name || '(Khách lẻ)')}</div>
            <div class="col-md-6"><strong>Ngày tạo:</strong> ${formatDateTimeVi(order.created_at)}</div>
            <div class="col-md-6"><strong>Địa chỉ:</strong> ${escapeHtml(order.address || 'Không có')}</div>
            <div class="col-md-6"><strong>Ngày in tùy chỉnh:</strong> ${escapeHtml(order.date_custom || '(Mặc định)')}</div>
        </div>
        ${dupNote}
    `;

    const items = order.items || [];
    if (items.length === 0) {
        itemsEl.innerHTML = `<tr><td colspan="7" class="text-center text-muted py-3">Hóa đơn chưa có dòng sản phẩm nào.</td></tr>`;
    } else {
        itemsEl.innerHTML = items.map((it, idx) => {
            const unitPrice = Number(it.choice) === 2 ? Number(it.selling_price_2) : Number(it.selling_price_1);
            let skuHtml = escapeHtml(it.sku || '-');
            if (mode === 'import') {
                const badge = it.sku_matched
                    ? `<span class="badge bg-success ms-1" title="Khớp sản phẩm trong kho">Khớp</span>`
                    : `<span class="badge bg-secondary ms-1" title="Chưa có mã SKU trong kho máy này">Mặc định</span>`;
                skuHtml += badge;
            }
            return `
                <tr>
                    <td class="text-center">${idx + 1}</td>
                    <td>${skuHtml}</td>
                    <td>${escapeHtml(it.name)}</td>
                    <td class="text-center">${escapeHtml(it.unit)}</td>
                    <td class="text-center">${Number(it.quantity)}</td>
                    <td class="text-end">${formatVnd(unitPrice)}</td>
                    <td class="text-end fw-semibold">${formatVnd(it.subtotal)}</td>
                </tr>
            `;
        }).join('');
    }

    totalsEl.innerHTML = `
        <div><strong>Tổng tiền hàng:</strong> <span class="text-success fw-bold">${formatVnd(order.total_amount)}</span></div>
        ${Number(order.extra_value_1) !== 0 ? `<div><strong>${escapeHtml(order.extra_label_1 || 'Nợ trước:')}</strong> ${formatVnd(order.extra_value_1)}</div>` : ''}
        ${Number(order.paid_amount) !== 0 ? `<div><strong>${escapeHtml(order.extra_label_3 || 'Đã thanh toán:')}</strong> ${formatVnd(order.paid_amount)}</div>` : ''}
        <div><strong>${escapeHtml(order.extra_label_2 || 'Cần thanh toán:')}</strong> <span class="text-danger fw-bold">${formatVnd(order.debt_amount)}</span></div>
    `;

    removeBtn.textContent = mode === 'export' ? 'Bỏ đơn này khỏi danh sách xuất' : 'Xóa đơn này khỏi danh sách nhập';
    currentDetailRemoveHandler = onRemove;
    removeBtn.onclick = () => {
        if (typeof currentDetailRemoveHandler === 'function') {
            currentDetailRemoveHandler();
        }
    };

    if (typeof dialog.showModal === 'function') {
        dialog.showModal();
    } else {
        dialog.setAttribute('open', 'open');
    }
}

function closeOrderDetail() {
    const dialog = document.getElementById('orderDetailDialog');
    if (typeof dialog.close === 'function' && dialog.open) {
        dialog.close();
    } else {
        dialog.removeAttribute('open');
    }
}

// Đóng modal khi bấm ra vùng nền tối bên ngoài dialog
document.getElementById('orderDetailDialog')?.addEventListener('click', (e) => {
    if (e.target === e.currentTarget) {
        closeOrderDetail();
    }
});

// Nhấn Enter trong ô tìm kiếm tab Xuất để tải ngay
document.getElementById('expSearch')?.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
        e.preventDefault();
        loadExportPreview();
    }
});

// Tải mặc định danh sách xuất theo tháng hiện tại khi mở trang
document.addEventListener('DOMContentLoaded', () => {
    loadExportPreview();
});
