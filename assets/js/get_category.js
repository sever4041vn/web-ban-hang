const categorySelect = document.getElementById("category");

const getCategories = async () => {
    try {
        const response = await fetch(`actions/get_category.php`);

        const result = await response.json(); // Đợi phản hồi JSON từ PHP
        if (result.status === 'success') {
            let units = "";
            JSON.parse(result.message).forEach(unit => {
                units = units + `<option value="${escapeHtml(unit["id"])}">${escapeHtml(unit["name"])}</option>`;
            });
            categorySelect.innerHTML = units;
        } else {
            categorySelect.innerHTML = `<option value="">Lỗi tải danh mục</option>`;
        }
    } catch (error) {
        console.log(error);
        categorySelect.innerHTML = `<option value="">Lỗi kết nối hệ thống!</option>`;
    }
};

getCategories();