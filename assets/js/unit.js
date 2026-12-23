const addUnit = document.getElementById("add-product");
const responseMessage = document.getElementById("response-message");

//Thêm đơn vị tính
addUnit.addEventListener("submit", async (e)=>{
    e.preventDefault();
    const formData = new FormData(addUnit);

    try {
        const response = await fetch('actions/add_unit.php', {
            method: 'POST',
            body: formData
        });

        const result = await response.json(); // Đợi phản hồi JSON từ PHP

        if (result.status === 'success') {
            responseMessage.innerHTML = `<div class="alert alert-success">${escapeHtml(result.message)}</div>`;
        } else {
            responseMessage.innerHTML = `<div class="alert alert-danger">${escapeHtml(result.message)}</div>`;
        }
        getUnit()
    } catch (error) {
        console.log(error)
        responseMessage.innerHTML = `<div class="alert alert-danger">Lỗi kết nối hệ thống!</div>`;
    }
})

const unitsDiv = document.getElementById("units")

const getUnit = async () => {
    try {
        const response = await fetch('actions/get_unit.php');

        const result = await response.json(); // Đợi phản hồi JSON từ PHP

        if (result.status === 'success') {
            let units = ""
            const unitsJson= JSON.parse(result.message);
            if (unitsJson.length==0) {
                unitsDiv.innerHTML = `<tr><td colspan="3" class="text-center text-muted">Không tìm thấy đơn vị tính</td></tr>`;
            }else{

            unitsJson.map(unit=>{
                const safeId = escapeHtml(unit["id"]);
                units = units + `<tr id="${safeId}" data-id="${safeId}">
                <td>${safeId}</td>
                <td>${escapeHtml(unit["name"])}</td>
                <td>${escapeHtml(unit["description"] || "")}</td>
                </tr>`;
            })
            unitsDiv.innerHTML = units;

            }
        } else {
            unitsDiv.innerHTML = `<tr><td colspan="3"><div class="alert alert-danger mb-0">Lỗi kết nối hệ thống!</div></td></tr>`;
        }
    } catch (error) {
        console.log(error)
        responseMessage.innerHTML = `<div class="alert alert-danger">Lỗi kết nối hệ thống!</div>`;
    }
}

getUnit()