
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../models/User.php';

class AuthController
{
    private User $user;

    public function __construct(PDO $conn)
    {
        $this->user = new User($conn);
    }

    // Tạo mã bảo vệ biểu mẫu
    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    // Kiểm tra mã bảo vệ biểu mẫu
    public static function verifyCsrf(): bool
    {
        return isset($_POST['csrf_token'], $_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
    }

    // Đăng ký
    public function register(array $data): array
    {
        $hoTen = trim($data['ho_ten'] ?? '');
        $username = trim($data['ten_dang_nhap'] ?? '');
        $email = trim($data['email'] ?? '');
        $phone = trim($data['so_dien_thoai'] ?? '');
        $address = trim($data['dia_chi'] ?? '');
        $password = $data['mat_khau'] ?? '';
        $confirm = $data['xac_nhan_mat_khau'] ?? '';

        if (
            $hoTen === '' || $username === '' || $email === '' ||
            $phone === '' || $address === '' ||
            $password === '' || $confirm === ''
        ) {
            return ['success' => false, 'message' => 'Vui lòng nhập đầy đủ thông tin.'];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Địa chỉ email không hợp lệ.'];
        }

        if (!preg_match('/^[a-zA-Z0-9_]{4,30}$/', $username)) {
            return [
                'success' => false,
                'message' => 'Tên đăng nhập phải từ 4–30 ký tự, chỉ gồm chữ, số và dấu gạch dưới.'
            ];
        }

        if (strlen($password) < 8) {
            return ['success' => false, 'message' => 'Mật khẩu phải có ít nhất 8 ký tự.'];
        }

        if ($password !== $confirm) {
            return ['success' => false, 'message' => 'Mật khẩu xác nhận không khớp.'];
        }

        if ($this->user->exists($username, $email)) {
            return [
                'success' => false,
                'message' => 'Tên đăng nhập hoặc email đã được sử dụng.'
            ];
        }

        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        try {
            $created = $this->user->create([
                'ho_ten' => $hoTen,
                'ten_dang_nhap' => $username,
                'email' => $email,
                'mat_khau' => $hashedPassword,
                'so_dien_thoai' => $phone,
                'dia_chi' => $address
            ]);

            if (!$created) {
                return ['success' => false, 'message' => 'Không thể tạo tài khoản.'];
            }

            return [
                'success' => true,
                'message' => 'Đăng ký thành công! Bạn có thể đăng nhập.'
            ];

        } catch (PDOException $e) {
            error_log($e->getMessage());
            return [
                'success' => false,
                'message' => 'Có lỗi khi lưu tài khoản. Vui lòng thử lại.'
            ];
        }
    }

    // Đăng nhập
    public function login(string $login, string $password): array
    {
        $login = trim($login);

        if ($login === '' || $password === '') {
            return ['success' => false, 'message' => 'Vui lòng nhập tài khoản và mật khẩu.'];
        }

        $account = $this->user->findByLogin($login);

        if (!$account || !password_verify($password, $account['mat_khau'])) {
            return ['success' => false, 'message' => 'Tài khoản hoặc mật khẩu không chính xác.'];
        }

        if ($account['trang_thai'] !== 'hoat_dong') {
            return ['success' => false, 'message' => 'Tài khoản của bạn hiện đang bị khóa.'];
        }

        session_regenerate_id(true);

        $_SESSION['khach_hang'] = [
            'id_khach_hang' => $account['id_khach_hang'],
            'ho_ten' => $account['ho_ten'],
            'ten_dang_nhap' => $account['ten_dang_nhap'],
            'email' => $account['email'],
            'vai_tro' => $account['vai_tro']
        ];

        unset($_SESSION['csrf_token']);

        return ['success' => true, 'message' => 'Đăng nhập thành công!'];
    }
}
