
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../controllers/AuthController.php';

$auth = new AuthController($conn);
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!AuthController::verifyCsrf()) {
        $error = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    } else {
        $result = $auth->register($_POST);

        if ($result['success']) {
            $success = $result['message'];
        } else {
            $error = $result['message'];
        }
    }
}

$token = AuthController::csrfToken();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng ký tài khoản | BookNest</title>
    <link rel="stylesheet" href="../assets/css/auth.css">
</head>
<body>

<div class="auth-page">
    <div class="auth-card">
        <a href="../index.php" class="auth-brand">✦ BookNest<span>.</span></a>

        <div class="auth-heading">
            <span class="auth-kicker">JOIN OUR READING WORLD</span>
            <h1>Tạo tài khoản</h1>
            <p>Khám phá thế giới tri thức cùng BookNest.</p>
        </div>

        <?php if ($error): ?>
            <div class="message error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="message success">
                <?= htmlspecialchars($success) ?>
                <a href="/pages/login.php">Đăng nhập ngay</a>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($token) ?>">

            <div class="form-group">
                <label>Họ và tên</label>
                <input type="text" name="ho_ten"
                       value="<?= htmlspecialchars($_POST['ho_ten'] ?? '') ?>"
                       placeholder="Nhập họ và tên" required>
            </div>

            <div class="form-group">
                <label>Tên đăng nhập</label>
                <input type="text" name="ten_dang_nhap"
                       value="<?= htmlspecialchars($_POST['ten_dang_nhap'] ?? '') ?>"
                       placeholder="Ví dụ: nguyenvana" required>
            </div>

            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email"
                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                       placeholder="example@gmail.com" required>
            </div>

            <div class="form-group">
                <label>Số điện thoại</label>
                <input type="tel" name="so_dien_thoai"
                       value="<?= htmlspecialchars($_POST['so_dien_thoai'] ?? '') ?>"
                       placeholder="Nhập số điện thoại" required>
            </div>

            <div class="form-group">
                <label>Địa chỉ</label>
                <input type="text" name="dia_chi"
                       value="<?= htmlspecialchars($_POST['dia_chi'] ?? '') ?>"
                       placeholder="Nhập địa chỉ nhận hàng" required>
            </div>

            <div class="form-group">
                <label>Mật khẩu</label>
                <input type="password" name="mat_khau"
                       placeholder="Ít nhất 8 ký tự" required>
            </div>

            <div class="form-group">
                <label>Xác nhận mật khẩu</label>
                <input type="password" name="xac_nhan_mat_khau"
                       placeholder="Nhập lại mật khẩu" required>
            </div>

            <button type="submit" class="auth-button">Tạo tài khoản</button>
        </form>

        <p class="auth-switch">
            Đã có tài khoản?
            <a href="/pages/login.php">Đăng nhập</a>
        </p>

        <a href="../index.php" class="back-home">← Quay về trang chủ</a>
    </div>
</div>

</body>
</html>
