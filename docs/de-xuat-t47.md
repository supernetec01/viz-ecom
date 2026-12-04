# T47 — tổng quan nhà tuyển dụng, chờ chốt ba điểm

Nhánh `codex/t47-employer-dashboard`, từ commit T46 `8c0722c`. Người dùng yêu cầu hoàn thiện website. T47 là task kế tiếp; không gộp T48 hoặc task bổ sung vào cùng PR. Tài liệu này là đề xuất, chưa thay quyết định của người dùng.

## Phần có thể kiểm tra độc lập

Gate `viewEmployerDashboard` dùng ApplicationPolicy::viewAny để kiểm DB fresh role employer/status active, rồi ApplicationRestriction::accountBlocked cho cờ vi phạm T43. Không mở quyền mới vào hồ sơ. Test403 cho guest/admin/staff, cached employer đổi vai trò/khóa, công ty bị khóa sau đăng nhập; test cho phép employer active không bị chặn. Route probe chỉ do test đăng ký, không có route dashboard production hoặc dữ liệu mẫu trong bước chuẩn bị.

`EmployerDashboardAuthorizationTest`:8passed/14assertions trên PostgreSQL testing. Pint/Larastan213files xanh. Đã viết test từ chối trước test cho phép, không chạy lại các chức năng không đổi tại local. Chưa coi đây là bộ kiểm tra hoàn tất T47; tiêu chí dashboard vẫn chưa triển khai/chưa đạt. Giả định phần độc lập chỉ dùng vai trò và cờ khóa đã có; đề xuất tiếp tục UI/aggregate khi nhận ba lựa chọn.

## Ba điểm cần người dùng chốt

1. **Phạm vi:** đề xuất dùng đúng RequestApplicationAccess::jobs T37: published/paused/expired/closed, chưa xóa mềm, đúng công ty đang liên kết, không tin gỡ/công ty khóa/xóa mềm. Không mở draft/pending cho employer. Chỉ employer active xem dashboard, admin/staff không dùng trang này.
2. **Hồ sơ mới:** đề xuất status=new, trong hạn lưu và không khóa/xóa mềm, thuộc các tin hiện trên dashboard. Query/aggregate qua ApplicationPolicy; không đọc tên/liên hệ/file, không archive T42, không tự đổi status khi mở. Nếu muốn nghĩa theo 7ngày gần nhất cần chọn rõ.
3. **Quyền/nút:** đề xuất khoảng nửa mở hiện có; số ngày làm tròn lên mỗi24giờ và hiển thị giờ VN. Tính nối tiếp không có khoảng hở của các grant hợp lệ, không dùng max của quyền tương lai có khoảng hở. Hiển thị ngày bắt đầu nếu chỉ có quyền tương lai. Nút mở dùng T37, có pending mở đơn đó; không tự tạo đơn khi xem GET, không gia hạn employer/T39 hoặc sửa thanh toán. Có quyền tương lai thì không tạo thêm đơn mới từ dashboard.

Chưa triển khai aggregate, UI hoặc workflow phụ thuộc ba lựa chọn. Không thêm thư viện, sửa migration hoặc bật production. Chưa đánh dấu T47 hoàn tất. Xem [danh sách còn lại](hoan-thien-website.md).
