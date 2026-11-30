<?php

return [
    'updated_at' => 'Cập nhật',
    'reminder_title' => 'Quyền xem hồ sơ sắp hết hạn',
    'reminder_body' => 'Quyền xem hồ sơ của :company, vị trí :job, sẽ hết hạn lúc :end (giờ Việt Nam).',
    'open_app' => 'Vào khu vực làm việc',
    'nightly_description' => 'Chạy bảo trì; mặc định chỉ thống kê, dùng --force để thực hiện các tác vụ được bật.',
    'logs_description' => 'Dọn nhật ký và cảnh báo quá hạn; mặc định chỉ thống kê.',
    'already_running' => 'Một phiên bảo trì khác đang chạy.',
    'run_failed' => 'Không thể hoàn tất bảo trì. Vui lòng kiểm tra mã lỗi vận hành.',
    'purge_description' => 'Dọn hồ sơ đủ sáu tháng; mặc định dry-run, --force mới xóa thật.',
    'production_blocked' => 'Xóa thật trên production đang tắt. Cần xem dry-run và bật cấu hình sau khi được duyệt.',
    'invalid_limits' => 'Giới hạn số lượng hoặc thời gian không hợp lệ.',
    'retention_failed' => 'Chưa hoàn tất dọn dữ liệu. Vui lòng kiểm tra cấu hình và danh sách cần xử lý.',
    'retention_attention' => 'Xóa hồ sơ cần xử lý',
    'retention_attention_body' => 'Có hồ sơ đến hạn chưa xóa đủ. Truy cập hồ sơ đã bị khóa; quản trị cần kiểm tra.',
    'review' => 'Kiểm tra', 'error_code' => 'Mã lỗi', 'manual_review' => 'Cần xử lý thủ công', 'next_attempt' => 'Lần thử tiếp',

    'expire_jobs_description' => 'Chuyển tin đang đăng hoặc tạm dừng đã đến hạn sang hết hạn.',
    'expire_jobs_failed' => 'Chưa thể cập nhật tin hết hạn. Vui lòng kiểm tra dịch vụ dữ liệu và thử lại.',
    'jobs_expired' => 'Đã chuyển :count tin sang hết hạn.',
];
