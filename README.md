<<<<<<< HEAD
# PeopleDesk — quản lý nhân sự và chi phí

Ứng dụng PHP MVC thuần, PDO/MySQL/MariaDB, giao diện responsive và đăng nhập bằng session. Front controller hiện dùng `public/front-controller.php`, được rewrite qua `.htaccess`.

## Môi trường và khởi chạy

- Windows, XAMPP, Apache bật `mod_rewrite`, PHP 8.2+, `pdo_mysql`, `mbstring`, MySQL 8+ hoặc MariaDB.
- Cấu hình trong `.env`; dùng đúng `DB_PORT` theo dịch vụ MySQL tại máy.
- Website local của workspace hiện chạy ở `http://localhost/QLNV(2)/`.

```powershell
Copy-Item .env.example .env
# Chỉnh APP_URL, DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS
```

Tạo database rỗng, sau đó import `database/schema.sql` bằng phpMyAdmin hoặc:

```powershell
cmd /c 'C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 --protocol=tcp -h 127.0.0.1 -P 3307 -u root --database=qlnv < "C:\xampp\htdocs\QLNV\database\schema.sql"'
php scripts\create-admin.php
```

Thay host, port, user, tên database và đường dẫn theo `.env`. File SQL tạo cấu trúc HRM/chi phí cùng role, permission và danh mục mặc định; không chứa người dùng, mật khẩu hoặc dữ liệu nhân sự. Mật khẩu admin được nhập tương tác, phải đạt yêu cầu và đổi ở lần đăng nhập đầu. Không đưa `.env` thật vào ZIP.

## Module chi phí nhân sự

Với database HRM đã tồn tại, migration bổ sung là `database/migrations/2026_12_03_employee_expenses.sql`. Import migration vào database đang dùng (giá trị `DB_NAME` trong `.env`) bằng phpMyAdmin hoặc:

```powershell
cmd /c 'C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 --protocol=tcp -h 127.0.0.1 -P 3307 -u root --database=qlnv < "C:\xampp\htdocs\QLNV\database\migrations\2026_12_03_employee_expenses.sql"'
```

Thay host, port, user, tên database và đường dẫn theo `.env` của máy. Migration dùng câu lệnh tạo bảng an toàn và upsert danh mục/quyền; không xóa dữ liệu HRM hiện có. Tạo bản sao lưu trước khi áp dụng migration trong môi trường khác. Bản cài mới có thể import `database/schema.sql` một lần vì file này đã bao gồm migration chi phí.

Các màn hình:

- `/expenses`: KPI truy vấn MySQL, so sánh tháng trước, biểu đồ xu hướng 6 tháng, cơ cấu khoản chi, chi phí/phòng ban, bảng theo nhân viên, lọc giao dịch và xuất CSV.
- `/expenses/form`: tạo đề xuất; chỉ có thể chọn hồ sơ nhân viên đã tồn tại và nằm trong phạm vi quyền.
- `/approvals`: hàng đợi theo quyền và phòng ban, ghi lịch sử duyệt/từ chối.
- `/budgets`: ngân sách tháng/năm cấp công ty/phòng ban, thực chi và cảnh báo 80%/90%/100%.
- `/expenses/history?id=...`: lịch sử xử lý của giao dịch.

Đề xuất đi theo trạng thái trưởng phòng → kế toán → ban giám đốc nếu đạt hạn mức → đã duyệt → đã thanh toán. Mức mặc định chuyển cấp ban giám đốc là 50.000.000 VND, lấy từ `expense_settings`. Từ chối yêu cầu lý do; giao dịch đã duyệt mới được ghi nhận thanh toán. Đề xuất đang chờ có thể được người tạo thu hồi, vẫn lưu dấu vết để đối soát.

Migration tạo các role `Ban giám đốc`, `Kế toán`, `Trưởng phòng` cùng quyền chi phí. Gán role cho user trong `user_roles`; liên kết tài khoản manager với hồ sơ nhân viên qua `employees.user_id`, rồi gán `departments.manager_employee_id` để giới hạn hàng đợi duyệt theo phòng ban. Quyền xem lương tách riêng (`expenses.payroll_view`); nhân viên chỉ xem giao dịch của chính mình. HR Staff không được cấp xem lương hoặc ngân sách công ty trong migration.

## AI HR Assistant

Chatbox cố định ở góc dưới màn hình. API `POST /assistant/ask` dùng CSRF và session đăng nhập; backend chỉ chạy các truy vấn phân tích định sẵn với prepared statements, không nhận SQL do mô hình/người dùng tạo và không gửi dữ liệu nhân sự tới dịch vụ AI bên ngoài. Bộ hiểu câu hỏi tiếng Việt chạy cục bộ theo ý định/cụm từ và hỗ trợ ngữ cảnh “còn tháng trước?”. Câu hỏi về lương cần `salary.view` hoặc `expenses.payroll_view`; nhân viên chỉ thấy hồ sơ của mình và trưởng phòng bị giới hạn phòng ban. Truy vấn lương được ghi nhật ký, không ghi nội dung câu hỏi hay số liệu lương.

Có thể hỏi tổng quan/số nhân viên, phòng ban đông nhất, nhân viên mới nhất/thâm niên cao nhất, hợp đồng sắp hết hạn, nghỉ phép (có lương/không lương/ốm), vắng không phép, xu hướng tuyển mới, hoặc phân tích lương khi có quyền. Kết quả dạng bảng và biểu đồ thanh được dựng trong chat. Dữ liệu KPI và lịch lễ chưa có trong schema; trợ lý sẽ báo không khả dụng thay vì suy đoán. Số ngày nghỉ theo đơn tính ngày lịch bao gồm ngày đầu/cuối; tỷ lệ phòng ban là nhân viên có ghi nhận nghỉ trên số nhân viên hiện thuộc phòng ban, không phải tỷ lệ theo công ngày. Biến động ròng chưa tính được vì schema không lưu ngày nghỉ việc. Trợ lý hiện không xuất Excel/PDF và không dùng LLM bên ngoài.

## Bảo mật và giới hạn hiện tại

- PDO prepared statements, CSRF, escape HTML, kiểm tra quyền backend, luồng phê duyệt có transaction và history/audit.
- Dữ liệu lương bị ẩn với role không có `expenses.payroll_view`; trưởng phòng chỉ nhận phạm vi phòng ban của mình.
- Xuất dữ liệu hiện hỗ trợ CSV UTF-8 mở bằng Excel; xuất PDF chưa triển khai.
- Bộ lọc dashboard hiện theo tháng (chưa có bộ lọc quý/năm trên báo cáo). Chưa có giao diện quản trị role/người dùng, cấu hình ngưỡng phê duyệt, upload hóa đơn hoặc luồng duyệt chứng từ đính kèm.
- Dashboard không tự tạo dữ liệu mẫu; khi chưa có nhân viên, kỳ lương, ngân sách hoặc giao dịch tương ứng, giao diện hiển thị trạng thái trống.
- `.env` local hiện trỏ `DB_PORT=3307`, `DB_NAME=qlnv(2)`; điều chỉnh theo môi trường của bạn.

## Kiểm tra

```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
```

Đã kiểm tra PHP syntax, import `database/schema.sql` vào database tạm, `php tests\assistant.php` (fixture transaction được rollback), phạm vi HR/manager/nhân viên và ẩn lương, dashboard/chat/API trên Apache local, trang `/expenses`, `/approvals`, `/budgets` cùng asset. Dữ liệu fixture được rollback; database cài mới không có tài khoản hoặc hồ sơ mẫu.

Sao lưu/khôi phục database bằng `mysqldump`/`mysql` với `DB_PORT` đúng cấu hình; lưu bản backup ngoài thư mục Apache.
