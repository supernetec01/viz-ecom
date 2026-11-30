# T43 — phạm vi và quyết định đang chờ

Trạng thái ngày 30/11/2026: đang làm trên nhánh codex/t43-job-reports từ T42. Chưa hoàn tất T43. Tài liệu này là đề xuất, không thay quyết định đã duyệt trong thiết kế.

## Phần đã xác định trong thiết kế

- Nút Báo cáo tin cho khách, có captcha và giới hạn gửi. Admin xử lý báo cáo, gỡ tin bằng cờ vi phạm riêng, không dùng closed.
- Tin bị gỡ trả404, không lộ nội dung, không có trong danh sách/gợi ý/sitemap; server chặn ứng tuyển trực tiếp.
- ApplicationRestriction::blocked là điểm đọc cờ chặn chi tiết/file đối với non-admin; giữ quy tắc soft delete và hạn lưu T42. Không sửa JWT/cookie/CSP file.
- Đã chuẩn bị JobReport và JobReportPolicy::viewAny chỉ admin active. Test từ chối403 viết trước: staff/employer/guest/admin đổi vai trò hoặc bị khóa; kiểm tra DB mới, không tin actor cũ. Chưa có migration bảng reports hoặc route thật.

## Ba quyết định chưa có câu trả lời

1. **Dữ liệu/chống spam:** đề xuất lý do cố định scam/inaccurate/inappropriate/other, không tên/SĐT/email/ghi chú; Turnstile server. Tối đa3 báo cáo hợp lệ/IP/giờ và1/IP/tin/24giờ; băm IP dùng chống trùng tối đa24giờ, không lưu IP thô. Báo cáo12tháng, nối purger T42. Thiết kế cũ có cột nội dung nên cần chốt nếu bỏ ghi chú tự nhập.
2. **Xử lý/khôi phục:** admin active bỏ qua hoặc gỡ, audit cùng transaction. Chọn có cho khôi phục về draft để quét/duyệt lại hay chưa cho khôi phục. Không tự xuất bản lại. Khôi phục là hành động kiểm duyệt riêng, không nới máy trạng thái chung để staff tự vượt.
3. **Quyền đã mua:** cả hai phương án đều chặn non-admin ngay bằng cờ, giữ đơn paid và không hoàn tiền. Chọn A: giữ mọi grant, bỏ cờ thì grant còn hạn dùng lại; hoặc B: gỡ tin giữ grant, khóa công ty thu hồi toàn bộ grant còn hạn/tương lai và không tự phục hồi. Không tự chọn vì liên quan phân quyền và thanh toán.

## Điểm tích hợp đã rà soát

| Phần | Điểm nối |
| --- | --- |
| Công khai | Job::publiclyViewable/publiclyVisible, PublicCompanyController và SitemapController dùng chung cờ; không chỉ ẩn nút |
| Ứng tuyển | Job::canReceiveApplications và SubmitApplication đọc lại tin/công ty trước lưu |
| Hồ sơ/file | ApplicationRestriction, ApplicationPolicy, các URL T32–T34 kiểm lại quyền; hạn lưu T42 vẫn ưu tiên |
| Đơn/quyền/gói đẩy | RequestApplicationAccess, ConfirmAccessOrder, AccessGrantLifecycle và workflow boost phải chặn phạm vi vi phạm; không tự sửa/hủy đơn |
| Captcha/CSP | VerifyTurnstile hiện cố định action apply_job; cần action riêng cho báo cáo, giữ mặc định ứng tuyển. CSP chỉ thêm Cloudflare ở trang chứa form báo cáo, nonce/no eval, không nới CSP file |
| Audit/lịch | RecordAudit writer duy nhất, không nội dung báo cáo/PII. Thời hạn/băm IP chỉ triển khai sau khi chốt; nối tác vụ độc lập T42 với dry-run/--force và cổng production |

Sau khi có câu trả lời: migration mới, dịch vụ/route/form, màn hình Filament, cờ gỡ/khóa và quy tắc khôi phục/thu hồi đúng lựa chọn. Test403 trước cho quyền xử lý; test captcha/replay/lỗi/thiếu cấu hình; giới hạn đồng thời và không lưu IP thô; gỡ chặn mọi đường công khai/ứng tuyển/chi tiết/file/đơn; audit lỗi rollback; retention theo hạn được duyệt. Chỉ báo hoàn tất khi composer test và composer lint đạt. Không tự làm T44 trở đi.
