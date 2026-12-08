
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

$tuKhoa = htmlspecialchars($_GET['q'] ?? '', ENT_QUOTES, 'UTF-8');

$daDangNhap = !empty($_SESSION['khach_hang']['id_khach_hang']);

$tenNguoiDung = htmlspecialchars(
    $_SESSION['khach_hang']['ho_ten'] ?? 'Tài khoản',
    ENT_QUOTES,
    'UTF-8'
);

// Xác định đường dẫn theo vị trí trang
$laTrangTrongPages = strpos($_SERVER['PHP_SELF'], '/pages/') !== false;

$duongDanTrangChu = $laTrangTrongPages ? '../index.php' : 'index.php';
$duongDanPages = $laTrangTrongPages ? '' : 'pages/';
$duongDanDangXuat = $laTrangTrongPages ? '../logout.php' : 'logout.php';

// Đếm tổng số sách trong giỏ hàng của khách đang đăng nhập
$tongSachTrongGio = 0;

if ($daDangNhap) {
    $idKhachHang = (int) $_SESSION['khach_hang']['id_khach_hang'];

    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(ct.so_luong), 0)
        FROM gio_hang gh
        INNER JOIN chi_tiet_gio_hang ct
            ON gh.id_gio_hang = ct.id_gio_hang
        WHERE gh.id_khach_hang = :id
    ");

    $stmt->execute([':id' => $idKhachHang]);
    $tongSachTrongGio = (int) $stmt->fetchColumn();
}
?>

<header class="site-header">
    <div class="header-inner">

        <a href="<?= $duongDanTrangChu ?>" class="brand">
            <span class="brand-symbol">✦</span>
            <span>BookNest<span class="brand-dot">.</span></span>
        </a>

        <nav class="main-nav">
            <a href="<?= $duongDanTrangChu ?>">Khám phá</a>
            <a href="<?= $duongDanPages ?>categories.php">Danh mục</a>
            <a href="<?= $duongDanPages ?>books.php">Thư viện sách</a>

            <a href="<?= $duongDanPages ?>cart.php" class="cart-nav-link">
                Giỏ hàng
                <?php if ($tongSachTrongGio > 0): ?>
                    <span class="cart-count">
                        <?= $tongSachTrongGio ?>
                    </span>
                <?php endif; ?>
            </a>
        </nav>

        <div class="header-right">

            <form action="<?= $duongDanPages ?>search.php"
                  method="GET"
                  class="search-form">

                <span class="search-icon">⌕</span>

                <input
                    type="text"
                    name="q"
                    placeholder="Tìm sách, tác giả..."
                    value="<?= $tuKhoa ?>"
                >

                <button type="submit">Tìm kiếm</button>
            </form>

            <?php if ($daDangNhap): ?>

                <span class="account-link">
                    Xin chào, <?= $tenNguoiDung ?>
                </span>

                <a href="<?= $duongDanPages ?>profile.php" class="account-link">
                    Tài khoản ↗
                </a>

                <a href="<?= $duongDanDangXuat ?>" class="account-link">
                    Đăng xuất
                </a>

            <?php else: ?>

                <a href="<?= $duongDanPages ?>login.php" class="account-link">
                    Đăng nhập
                </a>

                <a href="<?= $duongDanPages ?>register.php" class="account-link">
                    Đăng ký
                </a>

            <?php endif; ?>

        </div>
    </div>
</header>
