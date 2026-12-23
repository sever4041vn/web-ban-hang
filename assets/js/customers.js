const customersDiv = document.getElementById("customers");
const search = document.getElementById("search");
let searchValue = search.value;
// debounce 300ms tránh gọi API liên tục khi gõ nhanh
const debouncedGetCustomers = debounce(() => getCustomers(searchValue), 300);
search.addEventListener("input", () => {
    searchValue = search.value;
    debouncedGetCustomers();
});
// Lấy khách hàng
const getCustomers = async (searchQuery) => {
    try {
        let response;
        // hủy request cũ nếu người dùng gõ tiếp, tránh kết quả cũ về trễ ghi đè kết quả mới
        if (searchQuery != "") {
            response = await abortableFetch("customers", `actions/get_customer.php?search=${encodeURIComponent(searchQuery)}`);
        } else {
            response = await abortableFetch("customers", `actions/get_customer.php`);
        }

        const result = await response.json(); // Đợi phản hồi JSON từ PHP
        if (result.status === 'success') {
            let customers = "";
            const customersJson = JSON.parse(result.message);
            if (customersJson.length == 0) {
                customersDiv.innerHTML = `<tr><td colspan="4" class="text-center text-muted">Không tìm thấy khách hàng</td></tr>`;
            } else {
                customersJson.map(customer => {
                    customers = customers + `<tr>
                    <td>${escapeHtml(customer["id"])}</td>
                    <td>${escapeHtml(customer["name"])}</td>
                    <td>${customer["phone"] ? escapeHtml(customer["phone"]) : "Không có"}</td>
                    <td>${customer["address"] ? escapeHtml(customer["address"]) : "Không có"}</td>
                    </tr>`;
                });
                customersDiv.innerHTML = customers;
            }
        } else {
            customersDiv.innerHTML = `<tr><td colspan="4"><div class="alert alert-danger mb-0">Lỗi kết nối hệ thống!</div></td></tr>`;
        }
    } catch (error) {
        if (error.name === 'AbortError') return;
        console.log(error);
        customersDiv.innerHTML = `<tr><td colspan="4"><div class="alert alert-danger mb-0">Lỗi kết nối hệ thống!</div></td></tr>`;
    }
};
getCustomers("");