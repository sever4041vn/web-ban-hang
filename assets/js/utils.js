/**
 * utils.js - Các hàm dùng chung để tối ưu việc gọi API từ giao diện.
 *
 * Vấn đề trước đây: các ô tìm kiếm (sản phẩm, khách hàng, đơn hàng) gắn sự kiện
 * "input" và gọi fetch() ngay lập tức mỗi khi người dùng gõ 1 ký tự. Khi gõ nhanh,
 * hàng loạt request được bắn đi gần như cùng lúc, và vì mạng/DB có độ trễ khác nhau,
 * response của request CŨ có thể về SAU response của request MỚI, khiến kết quả
 * hiển thị sai + giao diện giật do render đi render lại liên tục.
 *
 * debounce(): chỉ thực sự gọi API sau khi người dùng ngừng gõ một khoảng ngắn.
 * abortableFetch(): tự hủy request trước đó (nếu còn đang chạy) khi có request mới,
 * tránh lãng phí băng thông/CPU và tránh hiện tượng dữ liệu bị ghi đè sai thứ tự.
 */

/**
 * Trả về 1 hàm mới, hàm này sẽ chỉ chạy `fn` sau khi không còn được gọi lại
 * trong vòng `delay` ms. Dùng cho các ô input tìm kiếm.
 */
function debounce(fn, delay = 300) {
    let timer = null;
    return function (...args) {
        clearTimeout(timer);
        timer = setTimeout(() => fn.apply(this, args), delay);
    };
}

/**
 * Quản lý 1 "khe" request theo key: mỗi khi gọi lại với cùng key,
 * request trước đó (nếu chưa xong) sẽ bị abort trước khi bắn request mới.
 * Giúp tránh trường hợp gõ nhanh -> nhiều request chạy song song -> UI giật/nhấp nháy.
 */
const __pendingRequests = {};
async function abortableFetch(key, url) {
    if (__pendingRequests[key]) {
        __pendingRequests[key].abort();
    }
    const controller = new AbortController();
    __pendingRequests[key] = controller;
    try {
        const response = await fetch(url, { signal: controller.signal });
        return response;
    } finally {
        if (__pendingRequests[key] === controller) {
            delete __pendingRequests[key];
        }
    }
}

/**
 * Escape ký tự HTML đặc biệt để tránh vỡ giao diện / XSS khi gán dữ liệu vào innerHTML
 * hoặc thuộc tính HTML (ví dụ tên sản phẩm có dấu nháy ", ', <, >).
 */
function escapeHtml(value) {
    if (value === null || value === undefined) return '';
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

/**
 * Chuẩn hóa chuỗi tiếng Việt về chữ thường không dấu (bao gồm đ/Đ -> d).
 */
function normalizeVietnamese(value) {
    if (value === null || value === undefined) return '';
    return String(value)
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/đ/g, 'd')
        .replace(/Đ/g, 'd')
        .toLowerCase();
}

/**
 * Tô sáng các từ khóa tìm kiếm trong văn bản (hỗ trợ không dấu, đ/Đ và nhiều từ khóa).
 * Kết quả trả về đã được escape HTML an toàn.
 */
function highlightMatches(text, query) {
    const raw = text === null || text === undefined ? '' : String(text);
    const q = (query || '').trim();
    if (!raw || !q) return escapeHtml(raw);

    const nfc = raw.normalize('NFC');
    let normText = '';
    const indexMap = [];
    for (let i = 0; i < nfc.length; i++) {
        const mapped = normalizeVietnamese(nfc[i]);
        for (let k = 0; k < mapped.length; k++) {
            normText += mapped[k];
            indexMap.push(i);
        }
    }

    const qNorm = normalizeVietnamese(q).replace(/\s+/g, ' ').trim();
    if (!qNorm) return escapeHtml(raw);

    let tokens = qNorm.split(' ').filter(Boolean);
    const hasAllDirect = tokens.every(t => normText.includes(t));
    if (!hasAllDirect) {
        const splitQ = qNorm
            .replace(/([a-z])(\d)/g, '$1 $2')
            .replace(/(\d)([a-z])/g, '$1 $2');
        tokens = splitQ.split(' ').filter(Boolean);
    }

    const ranges = [];
    tokens.forEach(tok => {
        if (!tok) return;
        let start = 0;
        while (start < normText.length) {
            const idx = normText.indexOf(tok, start);
            if (idx === -1) break;
            const origStart = indexMap[idx];
            const origEnd = indexMap[idx + tok.length - 1] + 1;
            ranges.push([origStart, origEnd]);
            start = idx + tok.length;
        }
    });

    if (ranges.length === 0) return escapeHtml(raw);

    ranges.sort((a, b) => a[0] - b[0]);
    const merged = [ranges[0]];
    for (let i = 1; i < ranges.length; i++) {
        const last = merged[merged.length - 1];
        if (ranges[i][0] <= last[1]) {
            last[1] = Math.max(last[1], ranges[i][1]);
        } else {
            merged.push(ranges[i]);
        }
    }

    let html = '';
    let cursor = 0;
    merged.forEach(([s, e]) => {
        if (s > cursor) html += escapeHtml(nfc.slice(cursor, s));
        html += `<mark class="search-hl">${escapeHtml(nfc.slice(s, e))}</mark>`;
        cursor = e;
    });
    if (cursor < nfc.length) html += escapeHtml(nfc.slice(cursor));
    return html;
}

/**
 * Hiển thị dropdown gợi ý sản phẩm nâng cấp:
 * - Tô sáng từ khóa (kể cả tiếng Việt không dấu)
 * - Hiển thị SKU, ĐVT, Giá bán 1/2 và trạng thái Tồn kho
 * - Hỗ trợ điều hướng bàn phím: ↑ / ↓ / Enter / Esc
 */
function renderProductDropdown(searchBox, products, query, onSelect, options = {}) {
    const showPrices = options.showPrices !== false;
    const showStock = options.showStock !== undefined ? Boolean(options.showStock) : !showPrices;
    searchBox.classList.add('product-dropdown');
    searchBox.innerHTML = '';
    searchBox._products = products || [];
    searchBox._onSelect = onSelect;
    searchBox._activeIndex = -1;

    if (!products || products.length === 0) {
        const empty = document.createElement('div');
        empty.className = 'p-2 text-muted small text-center';
        empty.textContent = 'Không tìm thấy sản phẩm phù hợp';
        searchBox.appendChild(empty);
        return;
    }

    const setActive = (idx) => {
        const btns = searchBox.querySelectorAll('.product-option');
        if (btns.length === 0) return;
        const clamped = ((idx % btns.length) + btns.length) % btns.length;
        btns.forEach((b, i) => b.classList.toggle('active', i === clamped));
        searchBox._activeIndex = clamped;
        btns[clamped].scrollIntoView({ block: 'nearest' });
    };
    searchBox._setActive = setActive;

    const fragment = document.createDocumentFragment();
    products.forEach((product, idx) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'product-option';

        let stockHtml = '';
        if (showStock) {
            const stock = parseFloat(product.stock_quantity) || 0;
            let stockClass = 'stock-ok';
            let stockLabel = `Tồn: ${stock}`;
            if (stock <= 0) {
                stockClass = 'stock-empty';
                stockLabel = stock === 0 ? 'Hết hàng' : `Tồn: ${stock}`;
            } else if (stock <= 5) {
                stockClass = 'stock-low';
                stockLabel = `Sắp hết: ${stock}`;
            }
            stockHtml = `<span class="product-option-stock ${stockClass}">${escapeHtml(stockLabel)}</span>`;
        }

        const price1 = Number(product.selling_price_1) || 0;
        const price2 = Number(product.selling_price_2) || 0;
        let priceHtml = '';
        if (showPrices) {
            const p1Html = `<span class="product-option-price1 text-primary">${price1.toLocaleString('vi-VN')}</span>`;
            const p2Html = (price2 > 0 && price2 !== price1)
                ? `<span class="product-option-sep">/</span><span class="product-option-price2">${price2.toLocaleString('vi-VN')}</span>`
                : '';
            priceHtml = `<span class="product-option-sep">|</span>${p1Html}${p2Html}`;
        }

        btn.innerHTML = `
            <div class="product-option-title">
                <span>${highlightMatches(product.name, query)}</span>
            </div>
            <div class="product-option-meta">
                <span class="product-option-unit">ĐVT: ${highlightMatches(product.unit || '', query)}</span>
                ${priceHtml}
                ${stockHtml}
            </div>
        `;

        btn.addEventListener('mouseenter', () => setActive(idx));
        btn.addEventListener('mousedown', (ev) => {
            ev.preventDefault();
            onSelect(product);
        });
        fragment.appendChild(btn);
    });

    const hint = document.createElement('div');
    hint.className = 'product-dropdown-hint';
    hint.innerHTML = `<span>${products.length} gợi ý</span><span>↑↓ chọn · Enter xác nhận · Esc đóng</span>`;
    fragment.appendChild(hint);

    searchBox.appendChild(fragment);
    setActive(0);
}

/**
 * Xử lý phím ↑ / ↓ / Enter / Esc cho ô input có dropdown gợi ý sản phẩm.
 * Trả về true nếu sự kiện đã được dropdown xử lý.
 */
function handleProductSearchKeydown(e, searchBox) {
    if (!searchBox || searchBox.style.display === 'none') return false;
    const products = searchBox._products || [];
    if (e.key === 'Escape') {
        e.preventDefault();
        searchBox.style.display = 'none';
        return true;
    }
    if (products.length === 0) return false;

    if (e.key === 'ArrowDown') {
        e.preventDefault();
        const next = (typeof searchBox._activeIndex === 'number' ? searchBox._activeIndex : -1) + 1;
        if (searchBox._setActive) searchBox._setActive(next);
        return true;
    }
    if (e.key === 'ArrowUp') {
        e.preventDefault();
        const prev = (typeof searchBox._activeIndex === 'number' ? searchBox._activeIndex : 0) - 1;
        if (searchBox._setActive) searchBox._setActive(prev);
        return true;
    }
    if (e.key === 'Enter') {
        const idx = typeof searchBox._activeIndex === 'number' && searchBox._activeIndex >= 0 ? searchBox._activeIndex : 0;
        if (products[idx] && typeof searchBox._onSelect === 'function') {
            e.preventDefault();
            e.stopPropagation();
            searchBox._onSelect(products[idx]);
            return true;
        }
    }
    return false;
}
