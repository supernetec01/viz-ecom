# T46 — phạm vi xóa pháp lý đang chờ chốt

Ngày02/12/2026, nhánh codex/t46-legal-application-deletion từ T45. T46 chưa hoàn tất; đây là **đề xuất**, chưa được coi ba điểm dưới đã duyệt.

Thiết kế hiện chỉ chốt: admin xóa thủ công cho trường hợp pháp lý hợp lệ, xóa dữ liệu cá nhân/file, giữ thống kê không định danh; không chức năng ứng viên tự xóa. AGENTS yêu cầu hỏi khi chưa rõ phân quyền/file/xóa dữ liệu. Chưa có hướng dẫn đánh giá pháp lý trong app; việc xác minh căn cứ do người có thẩm quyền xử lý bên ngoài.

## 1. Xác nhận từng hồ sơ

Đề xuất chỉ admin active, theo một ULID mỗi lần, không bulk. Bao gồm hồ sơ/công ty soft-deleted hoặc bị khóa; chỉ thêm quyền xem metadata phục vụ xóa, không mở lại chi tiết/liên hệ/CV bị T30/T42 chặn. Trang xác nhận chỉ mã hồ sơ/công ty/tin, thời điểm nộp và số file. Bắt buộc lý do danh mục, xác nhận đã kiểm căn cứ pháp lý ngoài hệ thống, gõ lại ULID và mã Authenticator mới. Không free-text/upload chứng cứ. Mã yêu cầu do server sinh dùng để đối soát với hồ sơ pháp lý bên ngoài, không nhận mã vụ việc chứa dữ liệu cá nhân từ người dùng.

## 2. Thực hiện an toàn và quyền production

Đề xuất ghi audit yêu cầu thành công và khóa hồ sơ ngay với mọi vai trò, sau đó queue worker dùng lại cơ chế T42: lease/path canonical không symlink, xóa file trước; thống kê+xóa rows+audit cuối trong một giao dịch. File đã mất là idempotent thành công; lỗi giữ khóa, retry tối đa3lượt với chờ1phút/5phút, cảnh báo admin. Chỉ báo xong khi đã xóa đủ. Actor không còn admin active khi worker chạy thì giữ chờ admin khác xác nhận lại, không tự mở khóa.

T46 phải xử lý cả hồ sơ chưa đủ6tháng nhưng không được mở rộng lịch T42 để tự xóa chúng. Dùng chung thao tác an toàn, giữ riêng điều kiện/actor/yêu cầu, không tự triển khai T47/T48. Cờ production cho xóa thủ công riêng, mặc định tắt tới chủ hệ thống xem/duyệt; không dùng kết quả test hoặc cờ T42 làm sự cho phép tự bật.

## 3. Dữ liệu giữ lại và ranh giới xóa

Đề xuất giữ thống kê tháng/công ty/tin/trạng thái/nguồn đóng theo T45, không ứng viên/ULID trong stats. Tổng trước/sau không đổi. Audit theo thời hạn12tháng/cấu hình hiện có, chỉ actor/ULID hồ sơ/mã yêu cầu/mã lý do/thời điểm, không tên/liên hệ/nội dung. Nhật ký qua RecordAudit duy nhất; lỗi ghi audit không được báo xóa thành công.

Giữ paid/grants, không tự hoàn tiền. T46 xóa DB và kho file đang vận hành, không tuyên bố thu hồi bản đã tải ra ngoài hoặc sửa backup bất biến. T48 phải ghi quy trình backup/restore để không đưa dữ liệu đã xóa quay lại phục vụ; không coi khôi phục DB thuần túy là hoàn thành yêu cầu này.

## Phần đã làm độc lập

ApplicationPolicy::manageLegalDeletions chỉ admin active và đọc actor mới từ DB. Test403 trước test cho phép (guest/staff/employer/admin bị khóa hoặc đổi vai trò), route probe chỉ do test đăng ký. Chưa có migration, trang thật, queue job hoặc endpoint xóa; không xóa hồ sơ demo hoặc file cá nhân. Chờ ba quyết định mới triển khai phần phụ thuộc.
