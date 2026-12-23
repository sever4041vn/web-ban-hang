const responseMessage = document.getElementById("response-message");

const deleteProduct = async (sku, name, id) => {
    const sure = confirm(`Xóa sản phẩm có SKU "${sku}" - "${name}"?`);
    if (!sure) {
        return;
    }
    try {
        const formData = new FormData();
        formData.append("sku", sku);
        formData.append("name", name);
        formData.append("id", id);
        const response = await fetch('actions/delete_product.php', {
            method: 'POST',
            body: formData
        });

        const result = await response.json(); // Đợi phản hồi JSON từ PHP
        if (result.status === 'success') {
            showAlertMessage("success", result.message || "Xóa thành công");
        } else {
            showAlertMessage("danger", result.message || "Xóa không thành công!");
        }
    } catch (error) {
        console.log(error);
        showAlertMessage("danger", "Lỗi kết nối hệ thống!");
    }
    getProducts(searchValue, page);
};