## Chạy chấm điểm AI tự động

Khi người dùng nộp bài, ứng dụng tạo `EvaluateSubmissionJob` và đưa job vào queue. Laravel Scheduler khởi chạy queue worker mỗi phút; worker xử lý các job đang chờ, sau đó tự thoát khi queue trống hoặc sau tối đa 55 giây.

### Yêu cầu

- Queue phải dùng driver bất đồng bộ, ví dụ `database` hoặc `redis`. Không dùng `QUEUE_CONNECTION=sync`, vì driver `sync` chạy job ngay trong request và không đưa job vào queue.
- Với database queue, bảng `jobs` phải được tạo và kết nối database phải hoạt động.
- Cron daemon của máy chủ phải đang chạy.

### Khai báo lịch Laravel

Lịch worker nằm trong `routes/console.php`:

```php
Schedule::command('queue:work --stop-when-empty --max-time=55')
	->everyMinute()
	->withoutOverlapping(10);
```

`withoutOverlapping(10)` ngăn một worker mới khởi chạy khi lượt trước vẫn đang giữ khóa. Job chấm điểm có timeout riêng 240 giây và các lần thử lại được queue quản lý.

### Cài cron gọi scheduler

Cron hệ thống cần gọi `schedule:run` mỗi phút. Trên máy chủ Linux, mở crontab của đúng tài khoản chạy ứng dụng:

```bash
crontab -e
```

Thêm dòng sau:

```cron
* * * * * cd /home/ntsoftware/Downloads/www/quiz && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Nếu triển khai ở máy chủ khác, thay đường dẫn dự án và đường dẫn PHP cho phù hợp. Có thể tìm đường dẫn PHP bằng `command -v php`. Không cần tạo thêm `queue:work` cron riêng; `schedule:run` sẽ gọi worker theo lịch Laravel.

### Kiểm tra

Xem crontab đã cài:

```bash
crontab -l
```

Xem các tác vụ Laravel và thời điểm chạy kế tiếp:

```bash
cd /home/ntsoftware/Downloads/www/quiz
php artisan schedule:list
```

Kiểm tra cấu hình queue:

```bash
php artisan config:show queue.default
```

Giá trị phải là `database`, `redis` hoặc driver bất đồng bộ khác, không phải `sync`.

### Chạy thủ công khi cần

Gọi scheduler một lần:

```bash
cd /home/ntsoftware/Downloads/www/quiz
php artisan schedule:run
```

Hoặc chạy queue worker trực tiếp để xử lý liên tục trong lúc theo dõi:

```bash
php artisan queue:work --tries=4 --timeout=240
```

Không để worker chạy thủ công đồng thời lâu dài với cron nếu không cần thiết. Sau khi thay đổi cấu hình hoặc mã job trên máy chủ, triển khai mã mới và làm mới config cache nếu ứng dụng đang cache cấu hình.
