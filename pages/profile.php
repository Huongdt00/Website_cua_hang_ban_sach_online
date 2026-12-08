

<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// Kiểm tra đăng nhập
if (empty($_SESSION['khach_hang']['id_khach_hang'])) {
    header('Location: login.php');
    exit;
}

$idKhachHang = (int) $_SESSION['khach_hang']['id_khach_hang'];

$thongBao = '';
$loi = '';
if (!empty($_SESSION['thong_bao_profile'])) {
    $thongBao = $_SESSION['thong_bao_profile'];
    unset($_SESSION['thong_bao_profile']);
}

// Hàm bảo vệ dữ liệu
function e($value): string {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// Hàm lấy thông tin khách hàng
function layThongTinKhachHang($conn, $idKhachHang) {
    $sql = "SELECT id_khach_hang, ho_ten, ten_dang_nhap,
                   email, so_dien_thoai, dia_chi, anh_dai_dien
            FROM khach_hang
            WHERE id_khach_hang = :id";

    $stmt = $conn->prepare($sql);
    $stmt->execute([':id' => $idKhachHang]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

$khachHang = layThongTinKhachHang($conn, $idKhachHang);

if (!$khachHang) {
    session_destroy();
    header('Location: login.php');
    exit;
}



// Lấy tổng số sách trong giỏ hàng
$stmt = $conn->prepare("
    SELECT COALESCE(SUM(ct.so_luong), 0)
    FROM gio_hang gh
    INNER JOIN chi_tiet_gio_hang ct
        ON gh.id_gio_hang = ct.id_gio_hang
    WHERE gh.id_khach_hang = :id
");
$stmt->execute([':id' => $idKhachHang]);
$tongSachTrongGio = (int) $stmt->fetchColumn();

// Đếm tổng số đơn hàng đã đặt
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM don_hang
    WHERE id_khach_hang = :id
");
$stmt->execute([':id' => $idKhachHang]);
$tongDonHang = (int) $stmt->fetchColumn();

// Lấy lịch sử đơn hàng
$stmt = $conn->prepare("
    SELECT id_don_hang, ma_don_hang, ngay_dat,
           tong_tien, trang_thai, phuong_thuc_thanh_toan
    FROM don_hang
    WHERE id_khach_hang = :id
    ORDER BY ngay_dat DESC
");
$stmt->execute([':id' => $idKhachHang]);
$danhSachDonHang = $stmt->fetchAll(PDO::FETCH_ASSOC);



// Xử lý hủy đơn hàng hoặc cập nhật thông tin
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'huy_don'
) {
    $idDonHang = filter_input(INPUT_POST, 'id_don_hang', FILTER_VALIDATE_INT);

    if (!$idDonHang || $idDonHang <= 0) {
        $loi = 'Mã đơn hàng không hợp lệ.';
    } else {
        try {
            $conn->beginTransaction();

            // Khóa đơn hàng và kiểm tra quyền sở hữu
            $stmt = $conn->prepare("
                SELECT id_don_hang, trang_thai
                FROM don_hang
                WHERE id_don_hang = :id_don
                  AND id_khach_hang = :id_khach
                FOR UPDATE
            ");

            $stmt->execute([
                ':id_don' => $idDonHang,
                ':id_khach' => $idKhachHang
            ]);

            $donHang = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$donHang) {
                throw new Exception('Không tìm thấy đơn hàng.');
            }

            if ($donHang['trang_thai'] !== 'cho_xac_nhan') {
                throw new Exception(
                    'Chỉ có thể hủy đơn hàng đang chờ xác nhận.'
                );
            }

            // Lấy các sách trong đơn hàng
            $stmt = $conn->prepare("
                SELECT id_sach, so_luong
                FROM chi_tiet_don_hang
                WHERE id_don_hang = :id
            ");

            $stmt->execute([':id' => $idDonHang]);
            $chiTiet = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Cập nhật trạng thái đơn hàng
            $stmt = $conn->prepare("
                UPDATE don_hang
                SET trang_thai = 'da_huy'
                WHERE id_don_hang = :id
                  AND id_khach_hang = :id_khach
                  AND trang_thai = 'cho_xac_nhan'
            ");

            $stmt->execute([
                ':id' => $idDonHang,
                ':id_khach' => $idKhachHang
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new Exception('Không thể hủy đơn hàng này.');
            }

            // Hoàn trả số lượng sách vào kho
            $stmtHoanKho = $conn->prepare("
                UPDATE sach
                SET so_luong_ton = so_luong_ton + :so_luong
                WHERE id_sach = :id_sach
            ");

            foreach ($chiTiet as $item) {
                $stmtHoanKho->execute([
                    ':so_luong' => (int)$item['so_luong'],
                    ':id_sach' => (int)$item['id_sach']
                ]);
            }

            $conn->commit();

            $_SESSION['thong_bao_profile'] =
                'Đã hủy đơn hàng thành công.';

            header('Location: profile.php#order-history');
            exit;

        } catch (Throwable $ex) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $loi = $ex->getMessage();
        }
    }

// Xử lý cập nhật thông tin cá nhân
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {


    $hoTen = trim($_POST['ho_ten'] ?? $khachHang['ho_ten']);
    $email = trim($_POST['email'] ?? '');
    $soDienThoai = trim($_POST['so_dien_thoai'] ?? '');
    $diaChi = trim($_POST['dia_chi'] ?? '');

    if ($hoTen === '' || $email === '') {
        $loi = 'Vui lòng nhập họ tên và email.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $loi = 'Email không hợp lệ.';

    } elseif (strlen($hoTen) > 100 || strlen($email) > 100) {
        $loi = 'Họ tên hoặc email vượt quá độ dài cho phép.';

    } elseif (strlen($soDienThoai) > 15 || strlen($diaChi) > 255) {
        $loi = 'Số điện thoại hoặc địa chỉ quá dài.';

    } elseif (
        $soDienThoai !== '' &&
        !preg_match('/^[0-9+\s().-]+$/', $soDienThoai)
    ) {
        $loi = 'Số điện thoại không hợp lệ.';

    } else {

        try {
            // Kiểm tra email trùng
            $check = $conn->prepare(
                "SELECT id_khach_hang
                 FROM khach_hang
                 WHERE email = :email
                 AND id_khach_hang != :id"
            );

            $check->execute([
                ':email' => $email,
                ':id' => $idKhachHang
            ]);

            if ($check->fetch()) {
                $loi = 'Email này đã được sử dụng bởi tài khoản khác.';

            } else {

                // Kiểm tra và xử lý ảnh đại diện
                if (
                    isset($_FILES['anh_dai_dien']) &&
                    $_FILES['anh_dai_dien']['error'] !== UPLOAD_ERR_NO_FILE
                ) {
                    $file = $_FILES['anh_dai_dien'];

                    if ($file['error'] !== UPLOAD_ERR_OK) {
                        throw new Exception('Có lỗi khi tải ảnh lên.');

                    } elseif ($file['size'] > 2 * 1024 * 1024) {
                        throw new Exception('Ảnh không được vượt quá 2MB.');
                    }

                    // Kiểm tra định dạng ảnh thực tế
                    $allowedTypes = [
                        'image/jpeg' => 'jpg',
                        'image/png'  => 'png',
                        'image/webp' => 'webp'
                    ];

                    $mimeType = mime_content_type($file['tmp_name']);

                    if (!isset($allowedTypes[$mimeType])) {
                        throw new Exception(
                            'Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.'
                        );
                    }

                    $uploadDir = __DIR__ . '/../assets/images/avatars/';

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

if (!is_writable($uploadDir)) {
    throw new Exception('Thư mục avatars không có quyền ghi.');
}

$extension = $allowedTypes[$mimeType];

$fileName = 'avatar_' . $idKhachHang . '_' .
    bin2hex(random_bytes(8)) . '.' . $extension;

$targetPath = $uploadDir . $fileName;

if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
    throw new Exception('Không thể lưu ảnh vào thư mục avatars.');
}
if (!file_exists($targetPath)) {
    throw new Exception('Ảnh chưa được lưu vào thư mục.');
}

$avatarPath = 'assets/images/avatars/' . $fileName;

$updateAvatar = $conn->prepare(
    "UPDATE khach_hang
     SET anh_dai_dien = :avatar
     WHERE id_khach_hang = :id"
);

$updateAvatar->execute([
    ':avatar' => $avatarPath,
    ':id' => $idKhachHang
]);
                }

                // Cập nhật thông tin cá nhân
                $update = $conn->prepare(
                    "UPDATE khach_hang
                     SET ho_ten = :ho_ten,
                         email = :email,
                         so_dien_thoai = :so_dien_thoai,
                         dia_chi = :dia_chi
                     WHERE id_khach_hang = :id"
                );

                $update->execute([
                    ':ho_ten' => $hoTen,
                    ':email' => $email,
                    ':so_dien_thoai' => $soDienThoai,
                    ':dia_chi' => $diaChi,
                    ':id' => $idKhachHang
                ]);

                // Cập nhật session
                $_SESSION['khach_hang']['ho_ten'] = $hoTen;
                $_SESSION['khach_hang']['email'] = $email;

                // Lấy lại thông tin mới nhất
                $khachHang = layThongTinKhachHang(
                    $conn,
                    $idKhachHang
                );

                $thongBao = 'Cập nhật thông tin thành công!';
            }

        } catch (Exception $ex) {
            error_log($ex->getMessage());
            $loi = $ex->getMessage();

        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            $loi = 'Không thể cập nhật thông tin. Vui lòng thử lại.';
        }
    }
}
?>


<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Tài khoản của tôi - BookNest</title>

    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/profile.css">
</head>

<body class="profile-page">

<header class="profile-header">
    <a href="../index.php" class="profile-logo">
        ✦ BookNest.
    </a>

    <nav>
        <a href="../index.php">Trang chủ</a>
        <a href="../logout.php">Đăng xuất</a>
    </nav>
</header>

<main class="profile-container">


<section class="account-overview">

    <a href="cart.php" class="overview-card">
        <span class="overview-icon">🛒</span>
        <div>
            <h3>Giỏ hàng của tôi</h3>
            <strong><?= $tongSachTrongGio ?></strong>
            <p>Sản phẩm đang có trong giỏ</p>
        </div>
        <span class="overview-arrow">↗</span>
    </a>

    <a href="#order-history" class="overview-card">
        <span class="overview-icon">📦</span>
        <div>
            <h3>Đơn hàng của tôi</h3>
            <strong><?= $tongDonHang ?></strong>
            <p>Tổng số đơn đã đặt</p>
        </div>
        <span class="overview-arrow">↗</span>
    </a>

</section>



    <div class="profile-heading">
        <span>MY ACCOUNT</span>
        <h1>Thông tin tài khoản</h1>
        <p>Quản lý thông tin cá nhân của bạn tại BookNest.</p>
    </div>

    <?php if ($thongBao !== ''): ?>
        <div class="message success">
            <?= e($thongBao) ?>
        </div>
    <?php endif; ?>

    <?php if ($loi !== ''): ?>
        <div class="message error">
            <?= e($loi) ?>
        </div>
    <?php endif; ?>

    <section class="profile-card">

        <div class="profile-avatar">
    <?php if (!empty($khachHang['anh_dai_dien'])): ?>
        <img src="../<?= e($khachHang['anh_dai_dien']) ?>" alt="Avatar">
    <?php else: ?>
        <?= e(mb_substr($khachHang['ho_ten'], 0, 1, 'UTF-8')) ?>
    <?php endif; ?>
</div>

<div class="profile-user">
    <h2><?= e($khachHang['ho_ten']) ?></h2>
    <p>@<?= e($khachHang['ten_dang_nhap']) ?></p>
</div>
        

        <form method="POST" enctype="multipart/form-data">

           <div class="avatar-upload">
        <div class="avatar-preview">
            <?php if (!empty($khachHang['anh_dai_dien'])): ?>
                <img
                    src="../<?= htmlspecialchars($khachHang['anh_dai_dien']) ?>"
                    alt="Ảnh đại diện"
                >
            <?php else: ?>
                <span>
                    <?= strtoupper(substr($khachHang['ho_ten'], 0, 1)) ?>
                </span>
            <?php endif; ?>
        </div>

        <label for="anh_dai_dien">Chọn ảnh đại diện</label>
        <input
            type="file"
            id="anh_dai_dien"
            name="anh_dai_dien"
            accept="image/jpeg,image/png,image/webp"
        >

        <small>JPG, PNG hoặc WEBP. Dung lượng tối đa 2MB.</small>
    </div>

            <div class="form-group">
                <label>Tên đăng nhập</label>
                <input
                    type="text"
                    value="<?= e($khachHang['ten_dang_nhap']) ?>"
                    disabled
                >
            </div>

            <div class="form-group">
                <label>Email</label>
                <input
                    type="email"
                    name="email"
                    maxlength="100"
                    value="<?= e($khachHang['email']) ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label>Số điện thoại</label>
                <input
                    type="text"
                    name="so_dien_thoai"
                    maxlength="15"
                    value="<?= e($khachHang['so_dien_thoai']) ?>"
                >
            </div>

            <div class="form-group full-width">
                <label>Địa chỉ</label>
                <textarea
                    name="dia_chi"
                    maxlength="255"
                    rows="3"
                ><?= e($khachHang['dia_chi']) ?></textarea>
            </div>

            <div class="profile-actions">
                <button type="submit" class="save-button">
                    Lưu thay đổi
                </button>

                <a href="../index.php" class="back-button">
                    Quay về trang chủ
                </a>
            </div>

        </form>

    </section>


<section class="order-history" id="order-history">

    <div class="order-history-heading">
        <span>MY ORDERS</span>
        <h2>Lịch sử mua hàng</h2>
        <p>Theo dõi những đơn hàng bạn đã đặt tại BookNest.</p>
    </div>

    <?php if (!empty($danhSachDonHang)): ?>

        <div class="order-list">

            <?php foreach ($danhSachDonHang as $don): ?>

                <article class="order-card">

                    <div class="order-card-top">
                        <strong>
                            <?= e($don['ma_don_hang']) ?>
                        </strong>

                        <span>
                            <?= e($don['trang_thai']) ?>
                        </span>
                    </div>

                    <div class="order-card-info">
                        <p>
                            Ngày đặt:
                            <?= e($don['ngay_dat']) ?>
                        </p>

                        <p>
                            Thanh toán:
                            <?= e($don['phuong_thuc_thanh_toan']) ?>
                        </p>

                        <p>
                            Tổng tiền:
                            <strong>
                                <?= number_format(
                                    (float)$don['tong_tien'],
                                    0,
                                    ',',
                                    '.'
                                ) ?> đ
                            </strong>
                        </p>
                    </div>

                    <?php if ($don['trang_thai'] === 'cho_xac_nhan'): ?>

    <a href="order-detail.php?id=<?= (int)$don['id_don_hang'] ?>"
       class="view-order-button">
        Xem chi tiết
    </a>

    <form method="POST"
          onsubmit="return confirm('Bạn có chắc chắn muốn hủy đơn hàng này không?');">

        <input type="hidden" name="action" value="huy_don">

        <input
            type="hidden"
            name="id_don_hang"
            value="<?= (int)$don['id_don_hang'] ?>"
        >

        <button type="submit" class="cancel-order-button">
            Hủy đơn hàng
        </button>

    </form>

<?php endif; ?>

                </article>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty-orders">
            <p>Bạn chưa có đơn hàng nào.</p>
            <a href="../index.php">Khám phá sách ngay ↗</a>
        </div>

    <?php endif; ?>

</section>


</main>

</body>
</html>
