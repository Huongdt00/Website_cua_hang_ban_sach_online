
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
// LỌC THỜI GIAN
// ========================================

$tuNgay = $_GET['tu_ngay'] ?? date('Y-m-01');
$denNgay = $_GET['den_ngay'] ?? date('Y-m-d');

// Kiểm tra định dạng ngày
if (
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tuNgay) ||
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $denNgay) ||
    $tuNgay > $denNgay
) {
    $tuNgay = date('Y-m-01');
    $denNgay = date('Y-m-d');
}

// ========================================
// 1. THỐNG KÊ TỔNG QUAN
// ========================================

$stmt = $conn->prepare("
    SELECT
        COUNT(*) AS tong_don,
        SUM(CASE WHEN trang_thai = 'da_giao'
            THEN 1 ELSE 0 END) AS don_da_giao,
        SUM(CASE WHEN trang_thai = 'da_huy'
            THEN 1 ELSE 0 END) AS don_da_huy,
        SUM(CASE WHEN trang_thai IN (
            'cho_xac_nhan', 'da_xac_nhan', 'dang_giao'
        ) THEN 1 ELSE 0 END) AS don_dang_xu_ly,
        COALESCE(SUM(
            CASE WHEN trang_thai = 'da_giao'
            THEN tong_tien ELSE 0 END
        ), 0) AS doanh_thu
    FROM don_hang
    WHERE DATE(ngay_dat) BETWEEN :tu_ngay AND :den_ngay
");

$stmt->execute([
    ':tu_ngay' => $tuNgay,
    ':den_ngay' => $denNgay
]);

$thongKe = $stmt->fetch(PDO::FETCH_ASSOC);

// ========================================
// 2. THỐNG KÊ DOANH THU 6 THÁNG GẦN NHẤT
// ========================================

$labelsDoanhThu = [];
$dataDoanhThu = [];

$thangBatDau = new DateTime('first day of this month');
$thangBatDau->modify('-5 months');

$stmt = $conn->prepare("
    SELECT
        DATE_FORMAT(ngay_dat, '%Y-%m') AS thang,
        SUM(tong_tien) AS doanh_thu
    FROM don_hang
    WHERE trang_thai = 'da_giao'
      AND ngay_dat >= :ngay_bat_dau
      AND ngay_dat < :ngay_ket_thuc
    GROUP BY DATE_FORMAT(ngay_dat, '%Y-%m')
    ORDER BY thang ASC
");

$ngayKetThuc = (clone $thangBatDau)
    ->modify('+6 months')
    ->format('Y-m-d');

$stmt->execute([
    ':ngay_bat_dau' => $thangBatDau->format('Y-m-d'),
    ':ngay_ket_thuc' => $ngayKetThuc
]);

$doanhThuTheoThang = $stmt->fetchAll(PDO::FETCH_ASSOC);

$doanhThuMap = [];

foreach ($doanhThuTheoThang as $row) {
    $doanhThuMap[$row['thang']] = (float)$row['doanh_thu'];
}

for ($i = 0; $i < 6; $i++) {
    $thang = (clone $thangBatDau)->modify("+$i months");
    $key = $thang->format('Y-m');

    $labelsDoanhThu[] = 'Tháng ' . $thang->format('m/Y');
    $dataDoanhThu[] = $doanhThuMap[$key] ?? 0;
}

// ========================================
// 3. THỐNG KÊ TRẠNG THÁI ĐƠN HÀNG
// ========================================

$stmt = $conn->prepare("
    SELECT trang_thai, COUNT(*) AS so_luong
    FROM don_hang
    WHERE DATE(ngay_dat) BETWEEN :tu_ngay AND :den_ngay
    GROUP BY trang_thai
");

$stmt->execute([
    ':tu_ngay' => $tuNgay,
    ':den_ngay' => $denNgay
]);

$donTheoTrangThai = $stmt->fetchAll(PDO::FETCH_ASSOC);

$tenTrangThai = [
    'cho_xac_nhan' => 'Chờ xác nhận',
    'da_xac_nhan' => 'Đã xác nhận',
    'dang_giao' => 'Đang giao',
    'da_giao' => 'Đã giao',
    'da_huy' => 'Đã hủy'
];

$labelsTrangThai = [];
$dataTrangThai = [];

foreach ($donTheoTrangThai as $row) {
    $key = $row['trang_thai'];

    $labelsTrangThai[] = $tenTrangThai[$key] ?? $key;
    $dataTrangThai[] = (int)$row['so_luong'];
}

// ========================================
// 4. TOP 5 SÁCH BÁN CHẠY
// Chỉ tính đơn hàng đã giao
// ========================================

$stmt = $conn->prepare("
    SELECT
        s.id_sach,
        s.ma_sach,
        s.ten_sach,
        SUM(ct.so_luong) AS tong_so_luong,
        SUM(ct.so_luong * ct.don_gia) AS tong_tien
    FROM chi_tiet_don_hang ct
    INNER JOIN don_hang dh
        ON ct.id_don_hang = dh.id_don_hang
    INNER JOIN sach s
        ON ct.id_sach = s.id_sach
    WHERE dh.trang_thai = 'da_giao'
      AND DATE(dh.ngay_dat) BETWEEN :tu_ngay AND :den_ngay
    GROUP BY s.id_sach, s.ma_sach, s.ten_sach
    ORDER BY tong_so_luong DESC
    LIMIT 5
");

$stmt->execute([
    ':tu_ngay' => $tuNgay,
    ':den_ngay' => $denNgay
]);

$topSach = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ========================================
// 5. ĐỊNH DẠNG DỮ LIỆU BIỂU ĐỒ
// ========================================

$jsonDoanhThu = json_encode(
    $dataDoanhThu,
    JSON_UNESCAPED_UNICODE
);

$jsonLabelsDoanhThu = json_encode(
    $labelsDoanhThu,
    JSON_UNESCAPED_UNICODE
);

$jsonTrangThai = json_encode(
    $dataTrangThai,
    JSON_UNESCAPED_UNICODE
);

$jsonLabelsTrangThai = json_encode(
    $labelsTrangThai,
    JSON_UNESCAPED_UNICODE
);
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Báo cáo thống kê | BookNest</title>

    <link rel="stylesheet" href="../assets/css/admin.css">

    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        .report-filter {
            display: flex;
            align-items: end;
            flex-wrap: wrap;
            gap: 15px;
            padding: 22px;
            margin-bottom: 22px;
            background: white;
            border-radius: 12px;
            border: 1px solid #eee;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .filter-group label {
            font-size: 12px;
            font-weight: 700;
            color: #666;
        }

        .filter-group input {
            height: 42px;
            padding: 0 12px;
            border: 1px solid #ddd;
            border-radius: 8px;
        }

        .filter-button {
            height: 42px;
            padding: 0 22px;
            border: none;
            border-radius: 8px;
            background: #ed950c;
            color: white;
            font-weight: 700;
            cursor: pointer;
        }

        .report-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 22px;
        }

        .report-card {
            padding: 22px;
            background: white;
            border-radius: 13px;
            border: 1px solid #eee;
            box-shadow: 0 4px 15px rgba(0,0,0,.025);
        }

        .report-card .report-title {
            color: #888;
            font-size: 13px;
        }

        .report-card strong {
            display: block;
            margin: 13px 0 7px;
            font-size: 27px;
            color: #333;
        }

        .report-card small {
            color: #999;
            font-size: 11px;
        }

        .report-icon {
            float: right;
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 11px;
            font-size: 17px;
        }

        .report-icon.orange {
            color: #dc8b12;
            background: #fff1d9;
        }

        .report-icon.green {
            color: #29986a;
            background: #e4f5eb;
        }

        .report-icon.blue {
            color: #5485d6;
            background: #e9f0ff;
        }

        .report-icon.red {
            color: #d65d50;
            background: #ffeded;
        }

        .report-grid {
            display: grid;
            grid-template-columns: 1.6fr 1fr;
            gap: 20px;
            margin-bottom: 22px;
        }

        .report-box {
            padding: 24px;
            background: white;
            border: 1px solid #eee;
            border-radius: 13px;
            min-width: 0;
        }

        .report-box h2 {
            margin: 0 0 8px;
            font-size: 17px;
            color: #333;
        }

        .report-box > p {
            margin-bottom: 22px;
            color: #999;
            font-size: 12px;
        }

        .chart-container {
            position: relative;
            height: 300px;
        }

        .top-book-table {
            width: 100%;
            border-collapse: collapse;
        }

        .top-book-table th {
            padding: 14px 10px;
            color: #999;
            background: #fafafa;
            text-align: left;
            font-size: 11px;
        }

        .top-book-table td {
            padding: 15px 10px;
            border-bottom: 1px solid #eee;
            color: #555;
            font-size: 12px;
        }

        .top-book-table tr:last-child td {
            border-bottom: none;
        }

        .book-rank {
            color: #df8b15;
            font-weight: 800;
        }

        .report-empty {
            padding: 25px;
            color: #aaa;
            text-align: center;
        }

        @media(max-width: 1100px) {
            .report-stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .report-grid {
                grid-template-columns: 1fr;
            }
        }

        @media(max-width: 600px) {
            .report-stats {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<div class="admin-layout">

    <!-- SIDEBAR -->
    <aside class="admin-sidebar">

        <a href="../index.php" class="sidebar-logo">
            <span class="logo-icon">
                <i class="fa-solid fa-book-open"></i>
            </span>
            <span>BOOKNEST<span class="logo-dot">.</span></span>
        </a>

        <div class="sidebar-label">MENU QUẢN LÝ</div>

        <nav class="sidebar-nav">

            <a href="dashboard.php" class="nav-item">
                <i class="fa-solid fa-chart-pie"></i>
                <span>Tổng quan</span>
            </a>

            <a href="books.php" class="nav-item">
                <i class="fa-solid fa-book"></i>
                <span>Quản lý sách</span>
            </a>

            <a href="categories.php" class="nav-item">
                <i class="fa-solid fa-layer-group"></i>
                <span>Quản lý danh mục</span>
            </a>

            <a href="authors.php" class="nav-item">
                <i class="fa-solid fa-pen-nib"></i>
                <span>Quản lý tác giả</span>
            </a>

            <a href="customers.php" class="nav-item">
                <i class="fa-solid fa-users"></i>
                <span>Quản lý khách hàng</span>
            </a>

            <a href="orders.php" class="nav-item">
                <i class="fa-solid fa-receipt"></i>
                <span>Đơn hàng & thanh toán</span>
            </a>

            <a href="inventory.php" class="nav-item">
                <i class="fa-solid fa-boxes-stacked"></i>
                <span>Quản lý kho sách</span>
            </a>

            <a href="suppliers.php" class="nav-item">
                <i class="fa-solid fa-truck-field"></i>
                <span>Nhập hàng & nhà cung cấp</span>
            </a>

            <div class="sidebar-label sidebar-label-bottom">
                HỆ THỐNG
            </div>

            <a href="statistics.php" class="nav-item active">
                <i class="fa-solid fa-chart-line"></i>
                <span>Báo cáo thống kê</span>
            </a>

        </nav>

        <div class="sidebar-bottom">

            <div class="admin-profile">
                <div class="profile-avatar">
                    <i class="fa-solid fa-user"></i>
                </div>

                <div class="profile-info">
                    <strong><?= e($tenQuanLy) ?></strong>
                    <span>Quản trị viên</span>
                </div>
            </div>

            <a href="../logout.php" class="sidebar-logout">
                <i class="fa-solid fa-right-from-bracket"></i>
                Đăng xuất
            </a>

        </div>

    </aside>

    <!-- MAIN -->
    <main class="admin-main">

        <header class="admin-topbar">

            <div>
                <span class="topbar-greeting">BOOKNEST ADMIN</span>
                <h1>Báo cáo thống kê</h1>
                <p>Theo dõi doanh thu và tình hình kinh doanh của cửa hàng.</p>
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

        <!-- LỌC THỜI GIAN -->
        <form method="GET" class="report-filter">

            <div class="filter-group">
                <label>Từ ngày</label>
                <input type="date"
                    name="tu_ngay"
                    value="<?= e($tuNgay) ?>"
                    required>
            </div>

            <div class="filter-group">
                <label>Đến ngày</label>
                <input type="date"
                    name="den_ngay"
                    value="<?= e($denNgay) ?>"
                    required>
            </div>

            <button type="submit" class="filter-button">
                <i class="fa-solid fa-filter"></i>
                Lọc báo cáo
            </button>

        </form>

        <!-- THỐNG KÊ TỔNG QUAN -->
        <section class="report-stats">

            <div class="report-card">
                <span class="report-icon orange">
                    <i class="fa-solid fa-money-bill-wave"></i>
                </span>

                <div class="report-title">Tổng doanh thu</div>

                <strong style="color:#d58a19;font-size:23px;">
                    <?= number_format((float)$thongKe['doanh_thu'], 0, ',', '.') ?> đ
                </strong>

                <small>Doanh thu từ đơn hàng đã giao</small>
            </div>

            <div class="report-card">
                <span class="report-icon blue">
                    <i class="fa-solid fa-receipt"></i>
                </span>

                <div class="report-title">Tổng đơn hàng</div>

                <strong><?= number_format((int)$thongKe['tong_don']) ?></strong>

                <small>Tất cả đơn hàng trong thời gian lọc</small>
            </div>

            <div class="report-card">
                <span class="report-icon green">
                    <i class="fa-solid fa-circle-check"></i>
                </span>

                <div class="report-title">Đơn hàng đã giao</div>

                <strong><?= number_format((int)$thongKe['don_da_giao']) ?></strong>

                <small>Đơn hàng hoàn thành</small>
            </div>

            <div class="report-card">
                <span class="report-icon red">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </span>

                <div class="report-title">Đơn hàng đã hủy</div>

                <strong><?= number_format((int)$thongKe['don_da_huy']) ?></strong>

                <small>Đơn hàng không thành công</small>
            </div>

        </section>

        <!-- BIỂU ĐỒ -->
        <section class="report-grid">

            <div class="report-box">
                <h2>Biểu đồ doanh thu</h2>
                <p>Doanh thu đơn hàng đã giao trong 6 tháng gần nhất.</p>

                <div class="chart-container">
                    <canvas id="revenueChart"></canvas>
                </div>
            </div>

            <div class="report-box">
                <h2>Trạng thái đơn hàng</h2>
                <p>Thống kê số lượng đơn theo từng trạng thái trong khoảng thời gian đã chọn.</p>

                <div class="chart-container">
                    <canvas id="statusChart"></canvas>
                </div>
            </div>

        </section>

        <!-- ĐƠN HÀNG ĐANG XỬ LÝ -->
        <section class="report-box" style="margin-bottom:22px;">

            <h2>Đơn hàng đang xử lý</h2>

            <p>
                Số lượng đơn đang chờ xác nhận, đã xác nhận hoặc đang giao.
            </p>

            <strong style="font-size:30px;color:#5485d6;">
                <?= number_format((int)$thongKe['don_dang_xu_ly']) ?>
            </strong>

            <span style="color:#999;font-size:12px;"> đơn hàng</span>

        </section>

        <!-- TOP SÁCH BÁN CHẠY -->
        <section class="report-box">

            <h2>Top 5 sách bán chạy</h2>

            <p>Những đầu sách có số lượng bán cao nhất trong khoảng thời gian đã chọn.</p>

            <div style="overflow-x:auto;">

                <table class="top-book-table">

                    <thead>
                        <tr>
                            <th>HẠNG</th>
                            <th>MÃ SÁCH</th>
                            <th>TÊN SÁCH</th>
                            <th>SỐ LƯỢNG BÁN</th>
                            <th>DOANH THU</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($topSach) > 0): ?>

                        <?php foreach ($topSach as $index => $sach): ?>

                            <tr>
                                <td class="book-rank">
                                    #<?= $index + 1 ?>
                                </td>

                                <td><?= e($sach['ma_sach']) ?></td>

                                <td>
                                    <strong><?= e($sach['ten_sach']) ?></strong>
                                </td>

                                <td>
                                    <?= number_format((int)$sach['tong_so_luong']) ?>
                                </td>

                                <td style="color:#d58a19;font-weight:700;">
                                    <?= number_format((float)$sach['tong_tien'], 0, ',', '.') ?> đ
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5" class="report-empty">
                                Chưa có dữ liệu sách bán trong khoảng thời gian này.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <footer class="admin-footer">
            BOOKNEST ADMIN MANAGEMENT SYSTEM
        </footer>

    </main>

</div>

<script>
const revenueLabels = <?= $jsonLabelsDoanhThu ?>;
const revenueData = <?= $jsonDoanhThu ?>;

const statusLabels = <?= $jsonLabelsTrangThai ?>;
const statusData = <?= $jsonTrangThai ?>;

// BIỂU ĐỒ DOANH THU
new Chart(document.getElementById('revenueChart'), {
    type: 'bar',

    data: {
        labels: revenueLabels,

        datasets: [{
            label: 'Doanh thu (VNĐ)',
            data: revenueData,
            backgroundColor: '#d99a43',
            borderRadius: 7,
            maxBarThickness: 45
        }]
    },

    options: {
        responsive: true,
        maintainAspectRatio: false,

        plugins: {
            legend: {
                display: false
            },

            tooltip: {
                callbacks: {
                    label: function(context) {
                        return new Intl.NumberFormat('vi-VN').format(
                            context.raw
                        ) + ' đ';
                    }
                }
            }
        },

        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    callback: function(value) {
                        return new Intl.NumberFormat('vi-VN', {
                            notation: 'compact'
                        }).format(value);
                    }
                }
            }
        }
    }
});

// BIỂU ĐỒ TRẠNG THÁI ĐƠN HÀNG
new Chart(document.getElementById('statusChart'), {
    type: 'doughnut',

    data: {
        labels: statusLabels,

        datasets: [{
            data: statusData,
            backgroundColor: [
                '#e7a23b',
                '#6495db',
                '#8c79cf',
                '#54a879',
                '#dc6960'
            ],
            borderWidth: 2,
            borderColor: '#ffffff'
        }]
    },

    options: {
        responsive: true,
        maintainAspectRatio: false,

        plugins: {
            legend: {
                position: 'bottom'
            }
        }
    }
});
</script>

</body>
</html>

