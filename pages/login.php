<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../controllers/AuthController.php';

// Khởi tạo xử lý đăng nhập
$auth = new AuthController($conn);

// Khởi tạo xử lý đăng nhập
$auth = new AuthController($conn);

// Nếu đã đăng nhập thì chuyển theo quyền tài khoản
if (!empty($_SESSION['khach_hang'])) {

    if (($_SESSION['khach_hang']['vai_tro'] ?? '') === 'quan_ly') {
        header('Location: ../admin/books.php');
    } else {
        header('Location: ../index.php');
    }

    exit;
}

$error = '';
$success = '';

// Xử lý khi người dùng gửi form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Kiểm tra CSRF
    if (!AuthController::verifyCsrf()) {
        $error = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    } else {

        $taiKhoan = trim($_POST['tai_khoan'] ?? '');
        $matKhau = $_POST['mat_khau'] ?? '';

        if ($taiKhoan === '' || $matKhau === '') {
            $error = 'Vui lòng nhập đầy đủ tài khoản và mật khẩu.';
        } else {
            $result = $auth->login($taiKhoan, $matKhau);

            if (!empty($result['success'])) {

    if (($_SESSION['khach_hang']['vai_tro'] ?? '') === 'quan_ly') {
        header('Location: ../admin/books.php');
    } else {
        header('Location: ../index.php');
    }

    exit;
}

            $error = $result['message'] ?? 'Đăng nhập thất bại.';
        }
    }
}

// Tạo mã CSRF
$token = AuthController::csrfToken();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng nhập - BookNest</title>

    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/auth.css">
</head>

<body class="auth-page">

    <main class="auth-container">

        <div class="auth-card">

            <a href="../index.php" class="auth-logo">
                ✦ BookNest<span>.</span>
            </a>

            <h1>Chào mừng trở lại!</h1>

            <p class="auth-description">
                Đăng nhập để tiếp tục hành trình khám phá thế giới sách.
            </p>

            <?php if ($error !== ''): ?>
                <div class="auth-alert error">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="auth-alert success">
                    <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>"
                >

                <div class="form-group">
                    <label for="tai_khoan">Tên đăng nhập hoặc email</label>

                    <input
                        type="text"
                        id="tai_khoan"
                        name="tai_khoan"
                        placeholder="Nhập tên đăng nhập hoặc email"
                        value="<?= htmlspecialchars($_POST['tai_khoan'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        autocomplete="username"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="mat_khau">Mật khẩu</label>

                    <input
                        type="password"
                        id="mat_khau"
                        name="mat_khau"
                        placeholder="Nhập mật khẩu"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <button type="submit" class="auth-button">
                    Đăng nhập
                    <span>→</span>
                </button>

            </form>

            <div class="auth-footer">
                Chưa có tài khoản?
                <a href="register.php">Đăng ký ngay</a>
            </div>

            <a href="../index.php" class="back-home">
                ← Quay lại trang chủ
            </a>

        </div>

    </main>

</body>
</html>
