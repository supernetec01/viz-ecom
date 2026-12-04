# T47 — tổng quan nhà tuyển dụng

Người dùng yêu cầu tiếp tục các task sau ba đề xuất. Triển khai theo phương án đã nêu: giữ nguyên phạm vi/quyền T37, đếm status=new, hiển thị chuỗi quyền liên tục và dùng lại luồng yêu cầu mở hiện có. Không mở thêm quyền xem draft/pending hoặc chi tiết hồ sơ. Nhánh codex/t47-employer-dashboard, [PR50](https://github.com/supernetec01/viz-ecom/pull/50), base T46.

## Phạm vi

Chỉ employer active không bị chặn bởi ApplicationRestriction. Tin dùng đúng RequestApplicationAccess::jobs: published/paused/expired/closed, thuộc công ty đang liên kết, chưa xóa mềm, không tin gỡ/công ty khóa/xóa mềm. Admin/staff không xem tổng quan này, trang /app cũ của họ giữ nguyên. Employer mở /app được chuyển tới /app/tong-quan-tuyen-dung.

## Hồ sơ mới

Status=new, còn hạn lưu6tháng và không marker khóa/xóa mềm, chỉ thuộc tin hiện có trong phạm vi T37. Đếm qua ApplicationPolicy, chỉ COUNT/GROUP BY, không chọn tên/liên hệ/file. Không dùng thống kê archive T42. Mở dashboard không đổi trạng thái; hồ sơ30ngày trước nhưng còn new vẫn tính. Đây không phải số người chưa đọc hoặc số hồ sơ trong7ngày.

## Quyền và nút

AccessGrant::eligible tách đúng điều kiện đơn paid/cùng scope trước đây của effective; effective vẫn thêm [starts,ends). Chỉ eligible grants chưa hết dùng cho hiển thị. GrantCoverage nối các đoạn chạm nhau/chồng nhau, dừng ở khoảng hở; không dùng max của toàn bộ quyền tương lai. Active có số ngày ceil(số giây còn/86400) và giờ hết hạn Việt Nam. Scheduled hiển thị bắt đầu/kết thúc, không có quyền đang hiệu lực. Không quyền/hết hạn/revoked/đơn không paid cùng nhãn chưa có quyền còn hiệu lực.

Nút dùng POST T37, CSRF, không tạo đơn trên GET/refresh. Có pending thì mở đơn đó, không thêm đơn từ dashboard. Active/scheduled không hiện nút tạo đơn mới; không có employer self-renewal. Backend T37 vẫn kiểm lại điều kiện lúc POST theo quy tắc của chính T37, không đổi từ T47. Không sửa đơn/grant hay thanh toán.

## Kỹ thuật và giới hạn

Filament Page, paginate10, dữ liệu chỉ view data không public Livewire property. Gate mount/hydrate/service/render fresh; report không tin company_id/job_id trong query hay client. Không cache dashboard, noindex. No migration/dependency mới; CSS self-host Vite. Cập nhật khi tải/refresh/đổi trang, không tự đếm ngược hoặc lưu snapshot quyền. Các scope bị gỡ/xóa có thể làm tổng giảm; không phải báo cáo lịch sử T45.

[Báo cáo](bao-cao-t47.md), [chạy local](van-hanh-t47.md), [việc còn lại](hoan-thien-website.md). T48 và các task bổ sung vẫn riêng, chưa bật production.
