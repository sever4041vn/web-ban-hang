const unitSelect = document.getElementById("unit");

const getUnits = async () => {
    try {
        const response = await fetch(`actions/get_unit.php`);

        const result = await response.json(); // Đợi phản hồi JSON từ PHP
        if (result.status === 'success') {
            let units = "";
            JSON.parse(result.message).forEach(unit => {
                units = units + `<option value="${escapeHtml(unit["name"])}">${escapeHtml(unit["name"])}</option>`;
            });
            unitSelect.innerHTML = units;
        } else {
            unitSelect.innerHTML = `<option value="">Lỗi tải đơn vị tính</option>`;
        }
    } catch (error) {
        console.log(error);
        unitSelect.innerHTML = `<option value="">Lỗi kết nối hệ thống!</option>`;
    }
};

getUnits();