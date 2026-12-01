# T43 — các quyết định đã duyệt

Người dùng đã duyệt cả ba điểm; tài liệu này thay bản đề xuất chờ trả lời. T43 thực hiện trên `codex/t43-job-reports`, PR #46; không tự merge hoặc làm T44.

1. **Nhận báo cáo:** không cần tài khoản; bốn lý do cố định nghi lừa đảo, thông tin sai, nội dung không phù hợp, khác. Không tên, liên hệ hoặc ghi chú. Turnstile kiểm tra server; tối đa 3 báo cáo hợp lệ/IP/giờ và 1/IP/tin/24 giờ. HMAC với khóa cấu hình riêng, ledger tạm tối đa 24 giờ, không gắn định danh vào reports. Báo cáo giữ 12 tháng, dọn qua T42 với dry-run/--force. Nhiều báo cáo chỉ tăng ưu tiên xử lý, không bao giờ tự gỡ tin.
2. **Xử lý:** chỉ admin active bỏ qua/gỡ/khôi phục, bắt buộc lý do và audit. Cờ vi phạm khác closed; tin bị gỡ trả 404 và chặn ứng tuyển. Khôi phục về draft, chạy lại T12 và bắt buộc T13, không tự xuất bản. Lưu lịch sử gỡ/khôi phục.
3. **Quyền và công ty:** gỡ tin hoặc khóa công ty chặn employer nhưng giữ grants/đơn paid. Khóa công ty thu hồi phiên/cookie ghi nhớ, khóa tài khoản employer. Mở khóa cần admin, lý do và Authenticator mới; không phục hồi phiên cũ hoặc grants đã thu hồi. Thao tác riêng thu hồi mọi quyền công ty phải xem danh sách active/tương lai, có lý do, dùng lại T39 và audit. Không hoàn tiền tự động. Mọi nơi đọc cờ qua ApplicationRestriction.

Chi tiết triển khai, giới hạn xóa vật lý khi scheduler ngừng và điều kiện production: [vận hành T43](van-hanh-t43.md). T03B chưa có trong dự án; T43 chỉ thêm thử thách Authenticator cho mở khóa, không tạo hệ thống thiết bị tin cậy mới. Lý do admin dùng danh mục an toàn, không đưa PII vào audit.
