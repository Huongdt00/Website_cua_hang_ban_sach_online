
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// Lấy ID sách từ URL
$idSach = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idSach || $idSach <= 0) {
    header('Location: books.php');
    exit;
}


// Lấy thông tin sách, danh mục và tác giả
$sql = "
    SELECT 
        s.*,
        d.ten_danh_muc,
        tg.ten_tac_gia
    FROM sach s

    LEFT JOIN danh_muc d
        ON s.id_danh_muc = d.id_danh_muc

    LEFT JOIN (
        SELECT
            stg.id_sach,
            GROUP_CONCAT(
                t.ten_tac_gia
                SEPARATOR ', '
            ) AS ten_tac_gia
        FROM sach_tac_gia stg
        INNER JOIN tac_gia t
            ON stg.id_tac_gia = t.id_tac_gia
        GROUP BY stg.id_sach
    ) tg
        ON s.id_sach = tg.id_sach

    WHERE s.id_sach = :id
    LIMIT 1
";

$stmt = $conn->prepare($sql);
$stmt->execute([':id' => $idSach]);
$sach = $stmt->fetch(PDO::FETCH_ASSOC);

// Không tìm thấy sách
if (!$sach) {
    header('Location: books.php');
    exit;
}

// Hàm hiển thị dữ liệu an toàn
function e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// Thông tin hiển thị

// Thông tin hiển thị
$tenSach = $sach['ten_sach'] ?? 'Chưa có tên sách';

$tacGia = !empty($sach['ten_tac_gia'])
    ? $sach['ten_tac_gia']
    : 'Chưa cập nhật tác giả';

$nhaXuatBan = $sach['nha_xuat_ban'] ?? 'Chưa cập nhật';

$danhMuc = $sach['ten_danh_muc'] ?? 'Chưa phân loại';

$giaBan = (float)($sach['gia_ban'] ?? 0);

$soLuongTon = (int)($sach['so_luong_ton'] ?? 0);

$anhBia = $sach['anh_bia'] ?? '';

$moTa = trim($sach['mo_ta'] ?? '');

if ($moTa === '') {
    $moTa = 'Thông tin giới thiệu sách đang được cập nhật.';
}

// Thêm vào giỏ hàng
// Thêm sách vào giỏ hàng
$thongBao = '';
$loi = '';

if (!empty($_SESSION['thong_bao_gio_hang'])) {
    $thongBao = $_SESSION['thong_bao_gio_hang'];
    unset($_SESSION['thong_bao_gio_hang']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['them_gio_hang'])) {

    // Kiểm tra đăng nhập
    if (empty($_SESSION['khach_hang']['id_khach_hang'])) {
        header('Location: login.php');
        exit;
    }

    $idKhachHang = (int)$_SESSION['khach_hang']['id_khach_hang'];
    $soLuong = filter_input(INPUT_POST, 'so_luong', FILTER_VALIDATE_INT);

    if (!$soLuong || $soLuong < 1) {
        $loi = 'Vui lòng chọn số lượng hợp lệ.';

    } elseif ($soLuong > $soLuongTon) {
        $loi = 'Số lượng vượt quá số sách hiện có.';

    } else {
        try {
            // Tìm giỏ hàng của khách hàng
            $stmt = $conn->prepare(
                "SELECT id_gio_hang
                 FROM gio_hang
                 WHERE id_khach_hang = :id
                 LIMIT 1"
            );

            $stmt->execute([':id' => $idKhachHang]);
            $gioHangDB = $stmt->fetch(PDO::FETCH_ASSOC);

            // Nếu chưa có giỏ hàng thì tạo mới
            if (!$gioHangDB) {
                $stmt = $conn->prepare(
                    "INSERT INTO gio_hang (id_khach_hang, ngay_tao, ngay_cap_nhat)
                     VALUES (:id, NOW(), NOW())"
                );

                $stmt->execute([':id' => $idKhachHang]);

                $idGioHang = (int)$conn->lastInsertId();

            } else {
                $idGioHang = (int)$gioHangDB['id_gio_hang'];
            }

            // Kiểm tra sách đã có trong giỏ chưa
            $stmt = $conn->prepare(
                "SELECT so_luong
                 FROM chi_tiet_gio_hang
                 WHERE id_gio_hang = :id_gio_hang
                   AND id_sach = :id_sach"
            );

            $stmt->execute([
                ':id_gio_hang' => $idGioHang,
                ':id_sach' => $idSach
            ]);

            $chiTiet = $stmt->fetch(PDO::FETCH_ASSOC);

            $soLuongMoi = $soLuong + (int)($chiTiet['so_luong'] ?? 0);

            if ($soLuongMoi > $soLuongTon) {
                $loi = 'Số lượng trong giỏ hàng vượt quá tồn kho.';

            } elseif ($chiTiet) {
                // Nếu sách đã có thì cộng thêm số lượng
                $stmt = $conn->prepare(
                    "UPDATE chi_tiet_gio_hang
                     SET so_luong = :so_luong
                     WHERE id_gio_hang = :id_gio_hang
                       AND id_sach = :id_sach"
                );

                $stmt->execute([
                    ':so_luong' => $soLuongMoi,
                    ':id_gio_hang' => $idGioHang,
                    ':id_sach' => $idSach
                ]);

                $thongBao = 'Đã cập nhật số lượng sách trong giỏ hàng!';

            } else {
                // Nếu chưa có thì thêm sách mới
                $stmt = $conn->prepare(
                    "INSERT INTO chi_tiet_gio_hang
                     (id_gio_hang, id_sach, so_luong)
                     VALUES (:id_gio_hang, :id_sach, :so_luong)"
                );

                $stmt->execute([
                    ':id_gio_hang' => $idGioHang,
                    ':id_sach' => $idSach,
                    ':so_luong' => $soLuong
                ]);

                $thongBao = 'Đã thêm sách vào giỏ hàng!';
            }

            // Cập nhật ngày giỏ hàng
            $stmt = $conn->prepare(
                "UPDATE gio_hang
                 SET ngay_cap_nhat = NOW()
                 WHERE id_gio_hang = :id"
            );

            $stmt->execute([':id' => $idGioHang]);

        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            $loi = 'Không thể thêm sách vào giỏ hàng. Vui lòng thử lại.';
        }
    }
}
?>


<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($tenSach) ?> | BookNest</title>

    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/book-detail.css">
</head>

<body>

<?php require_once __DIR__ . '/../includes/header.php'; ?>

<main class="book-detail-page">

    <div class="detail-container">

        <div class="breadcrumb">
            <a href="../index.php">Trang chủ</a>
            <span>/</span>
            <a href="books.php">Thư viện sách</a>
            <span>/</span>
            <span><?= e($tenSach) ?></span>
        </div>

        <?php if ($thongBao): ?>
            <div class="detail-alert success">
                <?= e($thongBao) ?>
                <a href="cart.php">Xem giỏ hàng ↗</a>
            </div>
        <?php endif; ?>

        <?php if ($loi): ?>
            <div class="detail-alert error">
                <?= e($loi) ?>
            </div>
        <?php endif; ?>

        <section class="product-detail">

            <div class="product-image-area">

                <div class="product-image">
                    <?php if ($anhBia): ?>
                        <img
                            src="../<?= e($anhBia) ?>"
                            alt="<?= e($tenSach) ?>"
                            onerror="this.style.display='none'; this.nextElementSibling.hidden=false;"
                        >
                        <div class="detail-placeholder" hidden>
                            <span>✦</span>
                            <strong>BookNest</strong>
                            <small>THE BOOK COLLECTION</small>
                        </div>
                    <?php else: ?>
                        <div class="detail-placeholder">
                            <span>✦</span>
                            <strong>BookNest</strong>
                            <small>THE BOOK COLLECTION</small>
                        </div>
                    <?php endif; ?>
                </div>

                <p class="image-note">MỘT CUỐN SÁCH – MỘT HÀNH TRÌNH MỚI</p>

            </div>

            <div class="product-information">

                <span class="detail-kicker">BOOKNEST COLLECTION</span>

                <span class="product-category">
                    <?= e($danhMuc) ?>
                </span>

                <h1><?= e($tenSach) ?></h1>

                <p class="product-author">
                    Tác giả: <strong><?= e($tacGia) ?></strong>
                </p>

                <div class="product-price">
                    <?= number_format($giaBan, 0, ',', '.') ?> đ
                </div>

                <div class="product-divider"></div>

                <div class="product-meta">
                    <div>
                        <span>Nhà xuất bản</span>
                        <strong><?= e($nhaXuatBan) ?></strong>
                    </div>

                    <div>
                        <span>Danh mục</span>
                        <strong><?= e($danhMuc) ?></strong>
                    </div>

                    <div>
                        <span>Tình trạng</span>
                        <strong class="<?= $soLuongTon > 0 ? 'in-stock' : 'out-stock' ?>">
                            <?= $soLuongTon > 0 ? 'Còn hàng' : 'Hết hàng' ?>
                        </strong>
                    </div>
                </div>

                <?php if ($soLuongTon > 0): ?>

                    <form method="POST" class="add-cart-form">

                        <label for="so_luong">Số lượng</label>

                        <input
                            type="number"
                            id="so_luong"
                            name="so_luong"
                            value="1"
                            min="1"
                            max="<?= $soLuongTon ?>"
                            required
                        >

                        <button
                            type="submit"
                            name="them_gio_hang"
                            class="add-cart-button"
                        >
                            Thêm vào giỏ hàng ↗
                        </button>

                    </form>

                <?php else: ?>

                    <button class="add-cart-button disabled" disabled>
                        Sách đã hết hàng
                    </button>

                <?php endif; ?>

                <div class="product-note">
                    <span>✦</span>
                    <p>Chọn một cuốn sách hay để bắt đầu hành trình khám phá tri thức của bạn.</p>
                </div>

            </div>

        </section>

        <section class="book-description">

            <span class="detail-kicker">ABOUT THIS BOOK</span>

            <h2>Giới thiệu sách</h2>

            <div class="book-description-content">
    <?= nl2br(e($moTa)) ?>
</div>

        </section>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
