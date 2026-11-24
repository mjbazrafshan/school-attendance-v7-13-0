-- این فایل را فقط برای دیتابیس نسخه قبلی اجرا کنید؛ پیش از اجرا نسخه پشتیبان بگیرید.
-- اگر وضعیت قدیمی «غیبت موجه» وجود دارد، آن را به «غایب» تبدیل می‌کنیم؛ وضعیت «تأخیر» حفظ می‌شود.
UPDATE attendance_records SET status = 'absent' WHERE status = 'excused';
ALTER TABLE attendance_records
    MODIFY status ENUM('present','absent','late') NOT NULL DEFAULT 'present';
