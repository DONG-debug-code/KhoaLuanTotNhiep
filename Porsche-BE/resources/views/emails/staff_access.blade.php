<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $purpose === 'activation' ? 'Kích hoạt tài khoản' : 'Đặt lại mật khẩu' }}</title>
</head>
<body style="margin:0;padding:24px;background:#f4f4f4;font-family:Arial,sans-serif;color:#222;">
    <main style="max-width:560px;margin:0 auto;padding:32px;background:#fff;border-radius:8px;">
        <h1 style="margin-top:0;color:#111;">Porsche Workshop Portal</h1>
        <p>Xin chào {{ $hoTen }},</p>
        @if ($purpose === 'activation')
            <p>Tài khoản nhân viên của bạn đã được tạo. Hãy kích hoạt và tự đặt mật khẩu trong vòng 24 giờ.</p>
            <a href="{{ $actionUrl }}" style="display:inline-block;margin:16px 0;padding:12px 20px;background:#ac0021;color:#fff;text-decoration:none;border-radius:6px;">Kích hoạt tài khoản</a>
        @else
            <p>Quản trị viên đã yêu cầu đặt lại mật khẩu cho tài khoản của bạn. Liên kết có hiệu lực trong 24 giờ.</p>
            <a href="{{ $actionUrl }}" style="display:inline-block;margin:16px 0;padding:12px 20px;background:#ac0021;color:#fff;text-decoration:none;border-radius:6px;">Đặt lại mật khẩu</a>
        @endif
        <p>Nếu bạn không yêu cầu thao tác này, vui lòng bỏ qua email.</p>
        <p>Trân trọng,<br>Porsche Workshop Portal</p>
    </main>
</body>
</html>
