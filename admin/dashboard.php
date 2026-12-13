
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

function e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$tenQuanLy = $_SESSION['khach_hang']['ho_ten'] ?? 'Quản lý';

// ========================================
// THỐNG KÊ SÁCH
// ========================================
$sqlSach = "
    SELECT
        COUNT(*) AS tong_sach,
        COALESCE(SUM(CASE WHEN trang_thai = 'dang_ban'
            THEN 1 ELSE 0 END), 0) AS dang_ban,
        COALESCE(SUM(CASE WHEN trang_thai = 'ngung_ban'
            THEN 1 ELSE 0 END), 0) AS ngung_ban,
        COALESCE(SUM(CASE WHEN so_luong_ton <= 5
            AND trang_thai = 'dang_ban'
            THEN 1 ELSE 0 END), 0) AS sap_het
    FROM sach
";
$thongKeSach = $conn->query($sqlSach)->fetch(PDO::FETCH_ASSOC);

// ========================================
// THỐNG KÊ KHÁCH HÀNG
// ========================================
$stmt = $conn->query("
    SELECT COUNT(*)
    FROM khach_hang
    WHERE vai_tro = 'khach_hang'
");
$tongKhachHang = (int)$stmt->fetchColumn();

// ========================================
// THỐNG KÊ ĐƠN HÀNG VÀ GIÁ TRỊ ĐƠN
// ========================================
$stmt = $conn->query("
    SELECT
        COUNT(*) AS tong_don,
        COALESCE(SUM(tong_tien), 0) AS tong_gia_tri
    FROM don_hang
");
$thongKeDon = $stmt->fetch(PDO::FETCH_ASSOC);

// ========================================
// ĐƠN HÀNG GẦN ĐÂY
// ========================================
$stmt = $conn->query("
    SELECT
        dh.id_don_hang,
        dh.ma_don_hang,
        dh.ngay_dat,
        dh.tong_tien,
        dh.trang_thai,
        kh.ho_ten
    FROM don_hang dh
    LEFT JOIN khach_hang kh
        ON dh.id_khach_hang = kh.id_khach_hang
    ORDER BY dh.ngay_dat DESC
    LIMIT 5
");
$donHangGanDay = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ========================================
// SÁCH SẮP HẾT HÀNG
// ========================================
$stmt = $conn->query("
    SELECT id_sach, ma_sach, ten_sach, so_luong_ton
    FROM sach
    WHERE so_luong_ton <= 5
      AND trang_thai = 'dang_ban'
    ORDER BY so_luong_ton ASC
    LIMIT 5
");
$sachSapHet = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tổng quan quản trị | BookNest</title>

    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        .dashboard-sections {
            display: grid;
            grid-template-columns: 1.5fr 1fr;
            gap: 18px;
            margin-top: 20px;
        }

        .dashboard-table {
            width: 100%;
            border-collapse: collapse;
        }

        .dashboard-table th {
            padding: 13px 10px;
            text-align: left;
            color: #999;
            background: #fafaf9;
            font-size: 10px;
            border-bottom: 1px solid #eee;
        }

        .dashboard-table td {
            padding: 14px 10px;
            color: #555;
            font-size: 12px;
            border-bottom: 1px solid #f0f0ef;
        }

        .dashboard-table tr:last-child td {
            border-bottom: none;
        }

        .dashboard-table tbody tr:hover {
            background: #fffaf4;
        }

        .dashboard-link {
            color: #df7900;
            text-decoration: none;
            font-size: 11px;
            font-weight: 700;
        }

        .dashboard-link:hover {
            text-decoration: underline;
        }

        .low-stock-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 15px 0;
            border-bottom: 1px solid #f0f0ef;
        }

        .low-stock-item:last-child {
            border-bottom: none;
        }

        .low-stock-name {
            display: flex;
            flex-direction: column;
            gap: 5px;
            min-width: 0;
        }

        .low-stock-name strong {
            color: #444;
            font-size: 12px;
        }

        .low-stock-name span {
            color: #aaa;
            font-size: 10px;
        }

        .stock-warning {
            padding: 6px 9px;
            border-radius: 20px;
            background: #fff0ee;
            color: #c34d45;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .dashboard-empty {
            padding: 25px 10px !important;
            color: #aaa !important;
            text-align: center;
        }

        .money-value {
            color: #d57b0c;
            font-weight: 800;
            white-space: nowrap;
        }

        @media (max-width: 950px) {
            .dashboard-sections {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<div class="admin-layout">

    <!-- SIDEBAR -->

<!-- SIDEBAR -->
<?php include '../includes/sidebar.php'; ?>


    <!-- MAIN -->
    <main class="admin-main">

        <header class="admin-topbar">

            <div>
                <span class="topbar-greeting">BOOKNEST ADMIN</span>
                <h1>Tổng quan</h1>
                <p>Chào mừng <?= e($tenQuanLy) ?> đến với hệ thống quản lý BookNest.</p>
            </div>

            <div class="topbar-right">
                <a href="../index.php" class="topbar-home">
                    <i class="fa-solid fa-house"></i>
                    Xem website
                </a>

                <div class="topbar-avatar">
                    <i class="fa-solid fa-user"></i>
                </div>
            </div>

        </header>

        <!-- THỐNG KÊ -->
        <section class="stats-grid">

            <div class="stat-card">
                <div class="stat-top">
                    Tổng số sách
                    <span class="stat-icon orange">
                        <i class="fa-solid fa-book"></i>
                    </span>
                </div>
                <strong><?= number_format((int)$thongKeSach['tong_sach']) ?></strong>
                <small>Sách trong hệ thống</small>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    Khách hàng
                    <span class="stat-icon green">
                        <i class="fa-solid fa-users"></i>
                    </span>
                </div>
                <strong><?= number_format($tongKhachHang) ?></strong>
                <small>Tài khoản khách hàng</small>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    Tổng đơn hàng
                    <span class="stat-icon purple">
                        <i class="fa-solid fa-receipt"></i>
                    </span>
                </div>
                <strong><?= number_format((int)$thongKeDon['tong_don']) ?></strong>
                <small>Đơn hàng trong hệ thống</small>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    Sách sắp hết hàng
                    <span class="stat-icon red">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </span>
                </div>
                <strong><?= number_format((int)$thongKeSach['sap_het']) ?></strong>
                <small>Còn tối đa 5 cuốn</small>
            </div>

        </section>

        <!-- GIÁ TRỊ ĐƠN HÀNG -->
        <section class="content-card" style="margin-top:20px;">
            <div class="stat-top">
                Tổng giá trị đơn hàng
                <span class="stat-icon orange">
                    <i class="fa-solid fa-money-bill-wave"></i>
                </span>
            </div>

            <strong style="display:block; margin-top:10px; font-size:28px; color:#d57b0c;">
                <?= number_format((float)$thongKeDon['tong_gia_tri'], 0, ',', '.') ?> đ
            </strong>

            <small style="display:block; margin-top:6px; color:#999;">
                Tổng giá trị các đơn hàng, chưa phân biệt trạng thái thanh toán.
            </small>
        </section>

        <!-- ĐƠN HÀNG VÀ TỒN KHO -->
        <div class="dashboard-sections">

            <!-- ĐƠN HÀNG GẦN ĐÂY -->
            <section class="content-card">

                <div class="content-heading">
                    <div>
                        <h2>Đơn hàng gần đây</h2>
                        <p>Theo dõi các đơn hàng mới nhất.</p>
                    </div>

                    <a href="orders.php" class="dashboard-link">
                        Xem tất cả →
                    </a>
                </div>

                <div style="overflow-x:auto;">
                    <table class="dashboard-table">
                        <thead>
                            <tr>
                                <th>MÃ ĐƠN</th>
                                <th>KHÁCH HÀNG</th>
                                <th>NGÀY ĐẶT</th>
                                <th>TỔNG TIỀN</th>
                                <th>TRẠNG THÁI</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (count($donHangGanDay) > 0): ?>

                            <?php foreach ($donHangGanDay as $don): ?>
                                <tr>
                                    <td><?= e($don['ma_don_hang']) ?></td>
                                    <td><?= e($don['ho_ten'] ?? 'Khách hàng') ?></td>
                                    <td>
                                        <?= !empty($don['ngay_dat'])
                                            ? date('d/m/Y', strtotime($don['ngay_dat']))
                                            : '—' ?>
                                    </td>
                                    <td class="money-value">
                                        <?= number_format((float)$don['tong_tien'], 0, ',', '.') ?> đ
                                    </td>
                                    <td><?= e($don['trang_thai']) ?></td>
                                </tr>
                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="5" class="dashboard-empty">
                                    Chưa có đơn hàng nào.
                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>
                    </table>
                </div>

            </section>

            <!-- SÁCH SẮP HẾT -->
            <section class="content-card">

                <div class="content-heading">
                    <div>
                        <h2>Cảnh báo tồn kho</h2>
                        <p>Những sách cần được nhập thêm.</p>
                    </div>

                    <a href="books.php" class="dashboard-link">
                        Quản lý sách →
                    </a>
                </div>

                <?php if (count($sachSapHet) > 0): ?>

                    <?php foreach ($sachSapHet as $sach): ?>

                        <div class="low-stock-item">

                            <div class="low-stock-name">
                                <strong><?= e($sach['ten_sach']) ?></strong>
                                <span><?= e($sach['ma_sach']) ?></span>
                            </div>

                            <span class="stock-warning">
                                Còn <?= (int)$sach['so_luong_ton'] ?> cuốn
                            </span>

                        </div>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="dashboard-empty">
                        <i class="fa-solid fa-circle-check"></i>
                        <p>Hiện không có sách sắp hết hàng.</p>
                    </div>

                <?php endif; ?>

            </section>

        </div>

        <footer class="admin-footer">
            BOOKNEST ADMIN MANAGEMENT SYSTEM
        </footer>

    </main>

</div>

</body>
</html>
