# T45 — ba quy tắc thống kê cần chốt

T45 có bốn chỉ số: lượt xem tin, số hồ sơ, doanh thu và nguồn ứng viên; phải kiểm đúng số và hiệu năng với10.000dòng. Chỉ admin active, không làm dashboard nhà tuyển dụng T47.

Đã đọc thiết kế mục3–6 và các điểm tích hợp. Chưa có bộ đếm lượt xem. Hồ sơ đã xóa T42 chỉ còn application_statistics theo tháng/công ty/tin/trạng thái/nhóm nguồn đóng. Đơn có amount/status/confirmed_at, gồm quyền hồ sơ và boost. Tài liệu chưa định nghĩa đủ ba cách tính dưới đây; chưa được coi các đề xuất là đã duyệt.

## Câu 1 — lượt xem

Đề xuất mỗi GET trả200 cho trang chi tiết published còn nhận hồ sơ tính1lượt, tải lại cũng tính. Không tính danh sách, preview quản trị,301/404,HEAD hoặc paused/expired/closed. Chỉ tổng theo ngày Việt Nam và tin; không IP/cookie/định danh. Đây là lượt mở trang, không unique visitors, chưa lọc bot. Đếm từ ngày triển khai, không backfill lượt cũ không có dữ liệu.

## Câu 2 — hồ sơ và nguồn

Đề xuất theo tháng Việt Nam, cộng hồ sơ còn DB (gồm soft-deleted/chờ xóa quá hạn; chỉ aggregate qua ApplicationPolicy) và application_statistics của T42. Dùng một snapshot nhất quán để lịch chuyển rows sang stats không làm đếm trùng/sót. Không đọc/trả danh tính, liên hệ, ULID hoặc nguồn tự nhập.

Nguồn dùng đúng ApplicationRetention::source hiện có: direct/zalo/facebook/other; chỉ khớp chính xác ba mã đầu, còn lại other. Mã zalo_nhom_1 hiện thuộc other. Không tự đổi bộ phân nhóm T42 hoặc dữ liệu lịch sử đã gộp. Nếu cần thống kê riêng nhóm Zalo phải chốt cách làm khác và giới hạn dữ liệu cũ không thể suy ra.

## Câu 3 — doanh thu

Đề xuất SUM(amount) đơn status=paid theo confirmed_at, tách access_grant/job_boost; pending/cancelled không tính, đơn0đ không tăng tiền. Grants revoked/tin gỡ/công ty khóa hoặc soft-deleted không làm giảm khoản đã xác nhận. Không tự khấu trừ hoàn tiền ngoài hệ thống. Bộ lọc tháng Việt Nam, mặc định tháng hiện tại.

Đây là quy tắc số tiền/phạm vi hồ sơ nên theo AGENTS.md cần hỏi, không tự quyết. Trong lúc chờ chỉ làm Gate/StatisticsPolicy và test403 với route chỉ được đăng ký bởi test; chưa có trang thật, counter hoặc migration. Nhánh codex/t45-admin-statistics từ T44, chưa hoàn tất T45.
