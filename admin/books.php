<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// Kiểm tra quyền quản lý
if (
    empty($_SESSION['khach_hang']['id_khach_hang']) ||
    ($_SESSION['khach_hang']['vai_tro'] ?? '') !== 'quan_ly'
) {
    header('Location: ../pages/login.php');
    exit;
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// ========================================
// THỐNG KÊ SÁCH
// ========================================

$thongKe = [
    'tong_sach' => 0,
    'dang_ban'  => 0,
    'ngung_ban' => 0,
    'sap_het'   => 0,
];

$stmtThongKe = $conn->query("
    SELECT
        COUNT(*) AS tong_sach,
        COALESCE(SUM(CASE WHEN trang_thai = 'dang_ban' THEN 1 ELSE 0 END), 0) AS dang_ban,
        COALESCE(SUM(CASE WHEN trang_thai = 'ngung_ban' THEN 1 ELSE 0 END), 0) AS ngung_ban,
        COALESCE(SUM(CASE WHEN so_luong_ton <= 5 AND trang_thai = 'dang_ban' THEN 1 ELSE 0 END), 0) AS sap_het
    FROM sach
");

if ($stmtThongKe) {
    $rowThongKe = $stmtThongKe->fetch(PDO::FETCH_ASSOC);
    if ($rowThongKe) {
        $thongKe = $rowThongKe;
    }
}

// ========================================
// TÌM KIẾM VÀ LỌC
// ========================================

$tuKhoa = trim($_GET['q'] ?? '');
$trangThai = $_GET['trang_thai'] ?? '';

$dieuKien = " WHERE 1 = 1 ";
$params = [];

if ($tuKhoa !== '') {
    $dieuKien .= " AND (s.ten_sach LIKE ? OR s.ma_sach LIKE ?)";
    $params[] = "%{$tuKhoa}%";
    $params[] = "%{$tuKhoa}%";
}

if (in_array($trangThai, ['dang_ban', 'ngung_ban'], true)) {
    $dieuKien .= " AND s.trang_thai = ?";
    $params[] = $trangThai;
}

// ========================================
// PHÂN TRANG
// ========================================

$soSachMoiTrang = 10;

$sqlDem = "SELECT COUNT(*) FROM sach s $dieuKien";
$stmtDem = $conn->prepare($sqlDem);
$stmtDem->execute($params);

$tongKetQua = (int)$stmtDem->fetchColumn();
$tongTrang = max(1, (int)ceil($tongKetQua / $soSachMoiTrang));

$trangHienTai = max(1, (int)($_GET['page'] ?? 1));
$trangHienTai = min($trangHienTai, $tongTrang);
$offset = ($trangHienTai - 1) * $soSachMoiTrang;

// ========================================
// LẤY DANH SÁCH SÁCH
// ========================================

$sql = "
    SELECT s.*, d.ten_danh_muc
    FROM sach s
    LEFT JOIN danh_muc d
        ON s.id_danh_muc = d.id_danh_muc
    $dieuKien
    ORDER BY s.id_sach DESC
    LIMIT :limit OFFSET :offset
";

$stmt = $conn->prepare($sql);
foreach ($params as $idx => $val) {
    $stmt->bindValue($idx + 1, $val, PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $soSachMoiTrang, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();

$danhSachSach = $stmt->fetchAll(PDO::FETCH_ASSOC);
$tenQuanLy = $_SESSION['khach_hang']['ho_ten'] ?? 'Quản lý';

function urlTrang($page, $tuKhoa, $trangThai) {
    return '?' . http_build_query([
        'q' => $tuKhoa,
        'trang_thai' => $trangThai,
        'page' => $page
    ]);
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý sách | BookNest</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body>

<div class="admin-layout">

    <!-- SIDEBAR -->
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <!-- MAIN CONTENT -->
    <main class="admin-main">

        <!-- TOPBAR -->
        <header class="admin-topbar">
            <div>
                <span class="topbar-greeting">BOOKNEST ADMIN</span>
                <h1>Quản lý sách</h1>
                <p>Theo dõi và quản lý kho sách của cửa hàng.</p>
            </div>

            <div class="topbar-right">
                <a href="../index.php" class="topbar-home">
                    <i class="fa-solid fa-house"></i>
                    Xem website
                </a>

                <div class="topbar-avatar" title="<?= e($tenQuanLy) ?>">
                    <i class="fa-solid fa-user"></i>
                </div>
            </div>
        </header>

        <!-- STATISTICS -->
        <section class="stats-grid">
            <div class="stat-card">
                <div class="stat-top">
                    <span>Tổng số sách</span>
                    <span class="stat-icon orange">
                        <i class="fa-solid fa-book"></i>
                    </span>
                </div>
                <strong><?= (int)$thongKe['tong_sach'] ?></strong>
                <small>Sách trong hệ thống</small>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span>Đang bán</span>
                    <span class="stat-icon green">
                        <i class="fa-solid fa-circle-check"></i>
                    </span>
                </div>
                <strong><?= (int)$thongKe['dang_ban'] ?></strong>
                <small>Sách đang được kinh doanh</small>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span>Ngừng bán</span>
                    <span class="stat-icon red">
                        <i class="fa-solid fa-circle-pause"></i>
                    </span>
                </div>
                <strong><?= (int)$thongKe['ngung_ban'] ?></strong>
                <small>Sách đã ngừng kinh doanh</small>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span>Sắp hết hàng</span>
                    <span class="stat-icon purple">
                        <i class="fa-solid fa-box-open"></i>
                    </span>
                </div>
                <strong><?= (int)$thongKe['sap_het'] ?></strong>
                <small>Còn tối đa 5 cuốn</small>
            </div>
        </section>

        <!-- BOOK MANAGEMENT -->
        <section class="content-card">
            <div class="content-heading">
                <div>
                    <h2>Danh sách sách</h2>
                    <p>Quản lý thông tin và tình trạng sách trong cửa hàng.</p>
                </div>

                <a href="book-add.php" class="btn-add">
                    <i class="fa-solid fa-plus"></i>
                    Thêm sách mới
                </a>
            </div>

            <!-- SEARCH & FILTER -->
            <form method="GET" action="books.php" class="filter-form">
                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        type="text"
                        name="q"
                        placeholder="Tìm tên sách hoặc mã sách..."
                        value="<?= e($tuKhoa) ?>"
                    >
                </div>

                <select name="trang_thai">
                    <option value="">Tất cả trạng thái</option>
                    <option value="dang_ban" <?= $trangThai === 'dang_ban' ? 'selected' : '' ?>>
                        Đang bán
                    </option>
                    <option value="ngung_ban" <?= $trangThai === 'ngung_ban' ? 'selected' : '' ?>>
                        Ngừng bán
                    </option>
                </select>

                <button type="submit" class="btn-search">
                    Tìm kiếm
                </button>

                <a href="books.php" class="btn-reset">
                    Làm mới
                </a>
            </form>

            <!-- TABLE -->
            <div class="book-table-wrapper">
                <table class="book-table">
                    <thead>
                        <tr>
                            <th class="check-column">STT</th>
                            <th>SẢN PHẨM</th>
                            <th>MÃ SÁCH</th>
                            <th>DANH MỤC</th>
                            <th>GIÁ BÁN</th>
                            <th>TỒN KHO</th>
                            <th>TRẠNG THÁI</th>
                            <th>THAO TÁC</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if (!empty($danhSachSach)): ?>
                        <?php foreach ($danhSachSach as $index => $sach): ?>
                            <tr>
                                <td class="check-column">
                                    <?= $offset + $index + 1 ?>
                                </td>

                                <td>
                                    <div class="product-cell">
                                        <?php if (!empty($sach['anh_bia'])): ?>
                                            <img
                                                src="../<?= e($sach['anh_bia']) ?>"
                                                class="book-cover"
                                                alt="<?= e($sach['ten_sach']) ?>"
                                            >
                                        <?php else: ?>
                                            <div class="book-placeholder">
                                                <i class="fa-solid fa-book"></i>
                                            </div>
                                        <?php endif; ?>

                                        <div class="product-info">
                                            <strong><?= e($sach['ten_sach']) ?></strong>
                                            <span><?= e($sach['nha_xuat_ban'] ?? 'Chưa cập nhật NXB') ?></span>
                                        </div>
                                    </div>
                                </td>

                                <td>
                                    <span class="book-code"><?= e($sach['ma_sach']) ?></span>
                                </td>

                                <td>
                                    <?= e($sach['ten_danh_muc'] ?? 'Chưa phân loại') ?>
                                </td>

                                <td class="price-cell">
                                    <?= number_format((float)$sach['gia_ban'], 0, ',', '.') ?>đ
                                </td>

                                <td>
                                    <span class="stock-number"><?= (int)$sach['so_luong_ton'] ?></span>
                                </td>

                                <td>
                                    <?php if ($sach['trang_thai'] === 'dang_ban'): ?>
                                        <span class="status status-active">
                                            <i class="fa-solid fa-circle"></i>
                                            Đang bán
                                        </span>
                                    <?php else: ?>
                                        <span class="status status-inactive">
                                            <i class="fa-solid fa-circle"></i>
                                            Ngừng bán
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <div class="action-buttons">
                                        <a
                                            href="book-edit.php?id=<?= (int)$sach['id_sach'] ?>"
                                            class="btn-edit"
                                            title="Sửa sách"
                                        >
                                            <i class="fa-solid fa-pen"></i>
                                        </a>

                                        <a
                                            href="book-delete.php?id=<?= (int)$sach['id_sach'] ?>"
                                            class="btn-delete"
                                            title="Xóa sách"
                                            onclick="return confirm('Bạn có chắc chắn muốn xóa sách này?')"
                                        >
                                            <i class="fa-solid fa-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="empty-message">
                                <i class="fa-solid fa-book-open"></i>
                                <p>Không tìm thấy sách nào.</p>
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- TABLE FOOTER -->
            <div class="table-footer">
                <span>
                    Hiển thị
                    <strong><?= $tongKetQua > 0 ? $offset + 1 : 0 ?></strong>
                    -
                    <strong><?= min($offset + $soSachMoiTrang, $tongKetQua) ?></strong>
                    trong tổng số
                    <strong><?= $tongKetQua ?></strong> sách
                </span>

                <div class="pagination">
                    <?php if ($trangHienTai > 1): ?>
                        <a href="<?= e(urlTrang($trangHienTai - 1, $tuKhoa, $trangThai)) ?>">
                            <i class="fa-solid fa-chevron-left"></i>
                        </a>
                    <?php else: ?>
                        <span class="disabled">
                            <i class="fa-solid fa-chevron-left"></i>
                        </span>
                    <?php endif; ?>

                    <?php
                    $batDau = max(1, $trangHienTai - 2);
                    $ketThuc = min($tongTrang, $trangHienTai + 2);
                    for ($i = $batDau; $i <= $ketThuc; $i++):
                    ?>
                        <a
                            href="<?= e(urlTrang($i, $tuKhoa, $trangThai)) ?>"
                            class="<?= $i === $trangHienTai ? 'current' : '' ?>"
                        >
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($trangHienTai < $tongTrang): ?>
                        <a href="<?= e(urlTrang($trangHienTai + 1, $tuKhoa, $trangThai)) ?>">
                            <i class="fa-solid fa-chevron-right"></i>
                        </a>
                    <?php else: ?>
                        <span class="disabled">
                            <i class="fa-solid fa-chevron-right"></i>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <footer class="admin-footer">
            BOOKNEST ADMIN PANEL · QUẢN LÝ CỬA HÀNG SÁCH
        </footer>

    </main>

</div>

</body>
</html>