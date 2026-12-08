
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$maDonHang = $_SESSION['ma_don_hang_vua_dat'] ?? '';
$thanhToan = $_SESSION['thanh_toan'] ?? [];

if ($maDonHang === '') {
    header('Location: books.php');
    exit;
}

function e_success($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$phuongThuc = $thanhToan['phuong_thuc'] ?? 'tien_mat';
$tongTien = (float)($thanhToan['tong_tien'] ?? 0);

$soTaiKhoan = '0786931268';
$tenChuTaiKhoan = 'DANG THIEN HUONG';
$nganHang = 'TPBank';

// QR VietQR: mã đơn hàng được dùng làm nội dung chuyển khoản
$noiDung = 'BOOKNEST ' . $maDonHang;

$qrUrl = 'https://img.vietqr.io/image/TPB-' . $soTaiKhoan
    . '-compact2.png?amount=' . (int)$tongTien
    . '&addInfo=' . urlencode($noiDung)
    . '&accountName=' . urlencode($tenChuTaiKhoan);
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đặt hàng thành công | BookNest</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        body {
            background: #fbf7f1;
            font-family: Arial, sans-serif;
        }

        .success-container {
            max-width: 720px;
            margin: 65px auto;
            padding: 40px;
            background: white;
            border: 1px solid #eadcc9;
            border-radius: 24px;
            text-align: center;
        }

        .success-icon {
            font-size: 48px;
            color: #a87338;
        }

        .success-container h1 {
            color: #382719;
            margin: 15px 0;
        }

        .payment-box {
            margin-top: 30px;
            padding: 25px;
            background: #fffaf3;
            border: 1px solid #eadcc9;
            border-radius: 16px;
        }

        .payment-box img {
            width: 260px;
            max-width: 100%;
            display: block;
            margin: 20px auto;
        }

        .bank-info {
            line-height: 2;
            text-align: left;
            max-width: 400px;
            margin: auto;
        }

        .success-button {
            display: inline-block;
            margin-top: 25px;
            padding: 15px 28px;
            color: white;
            background: #a87338;
            border-radius: 10px;
            text-decoration: none;
        }
    </style>
</head>

<body>

<main class="success-container">

    <div class="success-icon">✦</div>

    <h1>Đặt hàng thành công!</h1>

    <p>Cảm ơn bạn đã mua sách tại BookNest.</p>

    <p>Mã đơn hàng: <strong><?= e_success($maDonHang) ?></strong></p>

    <?php if ($phuongThuc === 'chuyen_khoan'): ?>

        <div class="payment-box">
            <h2>Quét mã QR để thanh toán</h2>

            <p>Vui lòng mở ứng dụng ngân hàng và quét mã bên dưới.</p>

            <img
                src="<?= e_success($qrUrl) ?>"
                alt="Mã QR thanh toán TPBank"
            >

            <div class="bank-info">
                <p><strong>Ngân hàng:</strong> TPBank</p>
                <p><strong>Số tài khoản:</strong> <?= e_success($soTaiKhoan) ?></p>
                <p><strong>Chủ tài khoản:</strong> <?= e_success($tenChuTaiKhoan) ?></p>
                <p><strong>Số tiền:</strong> <?= number_format($tongTien, 0, ',', '.') ?> đ</p>
                <p><strong>Nội dung:</strong> <?= e_success($noiDung) ?></p>
            </div>

            <p><strong>Lưu ý:</strong> Vui lòng chuyển đúng số tiền và nội dung trên.</p>
        </div>

    <?php else: ?>

        <p>
            <?php if ($phuongThuc === 'tien_mat'): ?>
                Bạn sẽ thanh toán khi nhận hàng (COD).
            <?php else: ?>
                Đơn hàng của bạn đã được ghi nhận.
            <?php endif; ?>
        </p>

    <?php endif; ?>

    <a href="books.php" class="success-button">Tiếp tục mua sắm</a>

</main>

</body>
</html>
