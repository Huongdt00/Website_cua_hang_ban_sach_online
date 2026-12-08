
<?php
class User
{
    private PDO $conn;

    public function __construct(PDO $conn)
    {
        $this->conn = $conn;
    }

    // Tìm tài khoản theo tên đăng nhập hoặc email
    // Tìm tài khoản theo tên đăng nhập hoặc email
public function findByLogin(string $login): array|false
{
    $sql = "SELECT * FROM khach_hang
            WHERE ten_dang_nhap = :username
               OR email = :email
            LIMIT 1";

    $stmt = $this->conn->prepare($sql);

    $stmt->execute([
        'username' => $login,
        'email' => $login
    ]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

    // Kiểm tra tên đăng nhập hoặc email đã tồn tại
    public function exists(string $username, string $email): bool
    {
        $sql = "SELECT id_khach_hang
                FROM khach_hang
                WHERE ten_dang_nhap = :username
                   OR email = :email
                LIMIT 1";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute([
            'username' => $username,
            'email' => $email
        ]);

        return (bool) $stmt->fetch();
    }

    // Tạo tài khoản khách hàng
    public function create(array $data): bool
    {
        $sql = "INSERT INTO khach_hang
                (
                    ho_ten,
                    ten_dang_nhap,
                    email,
                    mat_khau,
                    so_dien_thoai,
                    dia_chi,
                    vai_tro,
                    trang_thai
                )
                VALUES
                (
                    :ho_ten,
                    :ten_dang_nhap,
                    :email,
                    :mat_khau,
                    :so_dien_thoai,
                    :dia_chi,
                    'khach_hang',
                    'hoat_dong'
                )";

        $stmt = $this->conn->prepare($sql);

        return $stmt->execute([
            'ho_ten' => $data['ho_ten'],
            'ten_dang_nhap' => $data['ten_dang_nhap'],
            'email' => $data['email'],
            'mat_khau' => $data['mat_khau'],
            'so_dien_thoai' => $data['so_dien_thoai'],
            'dia_chi' => $data['dia_chi']
        ]);
    }
}
