# T46 — quy tắc đã được duyệt

Người dùng duyệt cả ba đề xuất và bổ sung. Chỉ admin active xóa từng hồ sơ theo căn cứ pháp lý đã kiểm tra bên ngoài; không tự đánh giá pháp lý trong ứng dụng.

## Xác nhận

Nhân viên/nhà tuyển dụng403, không bulk hoặc route công khai cho ứng viên. Tra cứu một ULID, chỉ đối chiếu tên tin, tên công ty và ngày nộp; không tên/liên hệ/nội dung hồ sơ. Bao gồm phạm vi đã xóa mềm hoặc bị khóa mà không mở lại chi tiết.

Căn cứ/lý do là danh sách đóng: yêu cầu chủ thể dữ liệu, cơ quan có thẩm quyền, căn cứ khác đã xác minh. Bắt buộc mã phiếu bên ngoài không chứa dữ liệu cá nhân, checkbox đã kiểm danh tính/căn cứ, gõ lại ULID và mã Authenticator mới ngay lúc gửi. Không dùng phiên MFA đăng nhập thay mã mới, không nhận mã đã dùng trong cửa sổ hợp lệ. Giới hạn mặc định20/admin/ngày Việt Nam, cấu hình được; vượt chặn và cảnh báo admin active khác. Mọi lần thử qua RecordAudit, kể cả validation/CSRF/quyền.

## Khóa và xóa

Yêu cầu, khóa hồ sơ, quota, audit và job database cùng transaction. Khóa chặn xem/tải/liệt kê ngay mọi vai trò qua ApplicationRetention/ApplicationPolicy. Không hoàn tác/mở khóa. Worker kiểm lại người yêu cầu còn admin active; nếu không, giữ khóa chờ admin khác xác nhận lại bằng MFA mới.

Dùng chính PurgeExpiredApplications::erase T42: lease, đường dẫn canonical/phạm vi không symlink, xóa file trước, rồi thống kê+xóa rows/metadata+audit cùng transaction. File mất sẵn là thành công; chạy lại không đếm trùng. Lỗi giữ khóa, tối đa3lượt, chờ1phút rồi5phút; cảnh báo admin, tra cứu trạng thái ULID. T42 vẫn chỉ tự chọn hồ sơ đủ6tháng; T46 không kéo dài hạn đó.

Production có cờ riêng mặc định tắt, không bật từ test hoặc cờ T42. Giữ nguyên paid/grants, không hoàn tiền.

## Giữ lại và backup

Thống kê ẩn danh T42 theo tháng/công ty/tin/trạng thái/nguồn đóng; không ULID/tên/liên hệ. Audit T46 chỉ actor/ULID/căn cứ/mã phiếu/thời điểm/kết quả, giữ12tháng chung; không IP/UA/nội dung/lý do tự do.

T48: backup hết hạn30–35ngày; sau restore thực hiện lại xóa từ audit hoặc sổ chỉ ULID/ngày trước mở hệ thống. Xóa sau backup cuối có thể cần làm lại theo phiếu ngoài. Chính sách công khai ghi tối đa35ngày trong backup. T46 chỉ ghi yêu cầu/quy trình, chưa triển khai backup/sổ độc lập/diễn tập restore T48.

[Vận hành](van-hanh-t46.md), [báo cáo](bao-cao-t46.md).
