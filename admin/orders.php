<?php
session_start();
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

function tien($value): string {
    return number_format((float)$value, 0, ',', '.') . ' đ';
}

$tenQuanLy = $_SESSION['khach_hang']['ho_ten'] ?? 'Quản lý';
$loi = '';
$thongBao = '';

$trangThaiDon = [
    'cho_xac_nhan' => 'Chờ xác nhận',
    'da_xac_nhan'  => 'Đã xác nhận',
    'dang_giao'    => 'Đang giao',
    'da_giao'      => 'Đã giao',
    'da_huy'       => 'Đã hủy'
];

$trangThaiThanhToan = [
    'chua_thanh_toan' => 'Chưa thanh toán',
    'da_thanh_toan'   => 'Đã thanh toán',
    'hoan_tien'       => 'Đã hoàn tiền'
];

$phuongThuc = [
    'tien_mat'     => 'Tiền mặt',
    'chuyen_khoan' => 'Chuyển khoản',
    'vi_dien_tu'   => 'Ví điện tử'
];

// XỬ LÝ CẬP NHẬT
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hanhDong = $_POST['hanh_dong'] ?? '';
    $id = (int)($_POST['id_don_hang'] ?? 0);

    if ($id <= 0) {
        $loi = 'Mã đơn hàng không hợp lệ.';
    } elseif ($hanhDong === 'cap_nhat_don') {
        $trangThai = $_POST['trang_thai'] ?? '';

        if (!isset($trangThaiDon[$trangThai])) {
            $loi = 'Trạng thái đơn hàng không hợp lệ.';
        } else {
            try {
                $stmt = $conn->prepare(
                    "UPDATE don_hang
                     SET trang_thai = ?
                     WHERE id_don_hang = ?"
                );
                $stmt->execute([$trangThai, $id]);

                header('Location: orders.php?id=' . $id . '&success=don');
                exit;
            } catch (PDOException $ex) {
                $loi = 'Không thể cập nhật trạng thái đơn hàng.';
            }
        }
    } elseif ($hanhDong === 'cap_nhat_thanh_toan') {
        $thanhToan = $_POST['trang_thai_thanh_toan'] ?? '';

        if (!isset($trangThaiThanhToan[$thanhToan])) {
            $loi = 'Trạng thái thanh toán không hợp lệ.';
        } else {
            try {
                $stmt = $conn->prepare(
                    "SELECT trang_thai
                     FROM don_hang
                     WHERE id_don_hang = ?"
                );
                $stmt->execute([$id]);
                $donHang = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$donHang) {
                    $loi = 'Không tìm thấy đơn hàng.';
                } elseif (
                    $donHang['trang_thai'] === 'da_huy' &&
                    $thanhToan === 'da_thanh_toan'
                ) {
                    $loi = 'Đơn hàng đã hủy, không thể xác nhận đã thanh toán.';
                } else {
                    if ($thanhToan === 'da_thanh_toan') {
                        $sql = "UPDATE don_hang
                                SET trang_thai_thanh_toan = ?,
                                    ngay_thanh_toan = NOW()
                                WHERE id_don_hang = ?";
                    } elseif ($thanhToan === 'chua_thanh_toan') {
                        $sql = "UPDATE don_hang
                                SET trang_thai_thanh_toan = ?,
                                    ngay_thanh_toan = NULL
                                WHERE id_don_hang = ?";
                    } else {
                        $sql = "UPDATE don_hang
                                SET trang_thai_thanh_toan = ?
                                WHERE id_don_hang = ?";
                    }

                    $stmt = $conn->prepare($sql);
                    $stmt->execute([$thanhToan, $id]);

                    header('Location: orders.php?id=' . $id . '&success=thanhtoan');
                    exit;
                }
            } catch (PDOException $ex) {
                $loi = 'Không thể cập nhật thanh toán. Hãy kiểm tra cấu trúc database.';
            }
        }
    } else {
        $loi = 'Thao tác không hợp lệ.';
    }
}

if (($_GET['success'] ?? '') === 'don') {
    $thongBao = 'Cập nhật trạng thái đơn hàng thành công.';
} elseif (($_GET['success'] ?? '') === 'thanhtoan') {
    $thongBao = 'Cập nhật trạng thái thanh toán thành công.';
}

// THỐNG KÊ
$thongKe = [
    'tong_don'         => 0,
    'cho_xac_nhan'     => 0,
    'dang_giao'        => 0,
    'da_giao'          => 0,
    'chua_thanh_toan'  => 0,
    'da_thanh_toan'    => 0,
];

$stmtThongKe = $conn->query("
    SELECT
        COUNT(*) AS tong_don,
        COALESCE(SUM(trang_thai = 'cho_xac_nhan'), 0) AS cho_xac_nhan,
        COALESCE(SUM(trang_thai = 'dang_giao'), 0) AS dang_giao,
        COALESCE(SUM(trang_thai = 'da_giao'), 0) AS da_giao,
        COALESCE(SUM(trang_thai_thanh_toan = 'chua_thanh_toan'), 0) AS chua_thanh_toan,
        COALESCE(SUM(trang_thai_thanh_toan = 'da_thanh_toan'), 0) AS da_thanh_toan
    FROM don_hang
");
if ($stmtThongKe) {
    $rowThongKe = $stmtThongKe->fetch(PDO::FETCH_ASSOC);
    if ($rowThongKe) {
        $thongKe = $rowThongKe;
    }
}

$tongDaThanhToan = (float)$conn->query("
    SELECT COALESCE(SUM(tong_tien), 0)
    FROM don_hang
    WHERE trang_thai_thanh_toan = 'da_thanh_toan'
")->fetchColumn();

// TÌM KIẾM VÀ LỌC
$q = trim($_GET['q'] ?? '');
$filterDon = $_GET['trang_thai'] ?? '';
$filterThanhToan = $_GET['thanh_toan'] ?? '';

$where = [];
$params = [];

if ($q !== '') {
    $where[] = "(
        dh.ma_don_hang LIKE ?
        OR kh.ho_ten LIKE ?
        OR kh.email LIKE ?
        OR dh.so_dien_thoai_nhan LIKE ?
    )";

    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}

if (isset($trangThaiDon[$filterDon])) {
    $where[] = "dh.trang_thai = ?";
    $params[] = $filterDon;
}

if (isset($trangThaiThanhToan[$filterThanhToan])) {
    $where[] = "dh.trang_thai_thanh_toan = ?";
    $params[] = $filterThanhToan;
}

$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $conn->prepare("
    SELECT
        dh.id_don_hang,
        dh.ma_don_hang,
        dh.ngay_dat,
        dh.dia_chi_nhan,
        dh.so_dien_thoai_nhan,
        dh.phuong_thuc_thanh_toan,
        dh.trang_thai,
        dh.trang_thai_thanh_toan,
        dh.ngay_thanh_toan,
        dh.tong_tien,
        kh.ho_ten,
        kh.email
    FROM don_hang dh
    LEFT JOIN khach_hang kh
        ON kh.id_khach_hang = dh.id_khach_hang
    $sqlWhere
    ORDER BY dh.id_don_hang DESC
");

$stmt->execute($params);
$donHangList = $stmt->fetchAll(PDO::FETCH_ASSOC);

// CHI TIẾT ĐƠN HÀNG
$idChiTiet = (int)($_GET['id'] ?? 0);
$donHangChiTiet = null;
$sanPhamList = [];

if ($idChiTiet > 0) {
    $stmt = $conn->prepare("
        SELECT dh.*, kh.ho_ten, kh.email
        FROM don_hang dh
        LEFT JOIN khach_hang kh
            ON kh.id_khach_hang = dh.id_khach_hang
        WHERE dh.id_don_hang = ?
        LIMIT 1
    ");

    $stmt->execute([$idChiTiet]);
    $donHangChiTiet = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($donHangChiTiet) {
        $stmt = $conn->prepare("
            SELECT
                id_chi_tiet,
                id_sach,
                ten_sach_luc_dat,
                so_luong,
                don_gia
            FROM chi_tiet_don_hang
            WHERE id_don_hang = ?
            ORDER BY id_chi_tiet ASC
        ");

        $stmt->execute([$idChiTiet]);
        $sanPhamList = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Đơn hàng & thanh toán | BookNest</title>

<link rel="stylesheet" href="../assets/css/admin.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
.admin-main .admin-content {
    margin-left: 0 !important;
    width: 100% !important;
    min-width: 0;
    padding: 0;
}

.orders-stats-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 20px;
}

.order-stat-card {
    min-height: 106px;
    padding: 16px 18px;
    border: 1px solid #ededeb;
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 4px 18px rgba(30, 30, 30, .045);
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

.order-stat-card .stat-top {
    margin-bottom: 6px;
}

.order-stat-card strong {
    font-size: 24px;
    font-weight: 800;
    line-height: 1.2;
    color: var(--dark);
}

.order-stat-card small {
    margin-top: 4px;
    font-size: 11px;
    color: #999;
}

.revenue-summary-card {
    padding: 18px 22px;
    margin-bottom: 22px;
}

.revenue-summary-card p {
    color: #777;
    font-size: 12px;
    margin: 0 0 6px;
}

.revenue-summary-card h2 {
    color: var(--orange-dark);
    font-size: 22px;
    font-weight: 800;
    margin: 0;
}

.revenue-summary-card small {
    display: block;
    margin-top: 4px;
    color: #999;
    font-size: 11px;
}

.notice {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 12px 15px;
    border-radius: 10px;
    margin-bottom: 18px;
    font-size: 12.5px;
    font-weight: 600;
}

.notice.ok {
    background: #e9f7ed;
    color: #267344;
    border: 1px solid #c9ebd4;
}

.notice.err {
    background: #fff0ee;
    color: #ae2929;
    border: 1px solid #fad2cd;
}

.order-filter {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 19px;
}

.order-filter .search-box {
    flex: 1 1 220px;
    min-width: 180px;
}

.order-filter select {
    height: 42px;
    padding: 0 12px;
    border: 1px solid #e9e9e9;
    border-radius: 8px;
    background: #fff;
    color: #555;
    font-size: 12px;
    outline: none;
}

.order-filter select:focus {
    border-color: var(--orange);
}

.pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 10.5px;
    font-weight: 700;
    white-space: nowrap;
}

.wait {
    background: #fff2d4;
    color: #9a6900;
}

.confirmed {
    background: #e8efff;
    color: #315aab;
}

.shipping {
    background: #eee8ff;
    color: #6748a8;
}

.done {
    background: #e9f7ed;
    color: #27834d;
}

.cancel {
    background: #fff0ee;
    color: #c34d45;
}

.code {
    font-weight: 700;
    color: var(--orange-dark);
    white-space: nowrap;
}

.money {
    font-weight: 800;
    color: #d57b0c;
    white-space: nowrap;
}

.orders-table {
    min-width: 860px;
}

.detail-card {
    margin-top: 16px;
}

.detail-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px 24px;
    margin-bottom: 22px;
}

.detail-item {
    line-height: 1.6;
    color: #555;
    font-size: 12.5px;
    overflow-wrap: anywhere;
}

.detail-item strong {
    color: var(--dark);
}

.back-link {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    height: 38px;
    padding: 0 15px;
    border-radius: 8px;
    background: #fff;
    border: 1px solid var(--border);
    color: #555;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
}

.back-link:hover {
    border-color: var(--orange);
    color: var(--orange-dark);
}

.detail-form {
    max-width: 440px;
    margin-top: 20px;
    padding-top: 18px;
    border-top: 1px solid #f0f0ef;
}

.detail-form label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 8px;
}

.detail-form select {
    width: 100%;
    height: 40px;
    padding: 0 12px;
    border: 1px solid #e9e9e9;
    border-radius: 8px;
    background: #fff;
    color: #444;
    font-size: 12.5px;
    margin-bottom: 12px;
}

.hint {
    font-size: 12px;
    color: #888;
    line-height: 1.55;
    margin-bottom: 12px;
}

.detail-total {
    text-align: right;
    font-size: 19px;
    font-weight: 800;
    color: #d57b0c;
    margin-top: 16px;
}

.empty {
    text-align: center;
    padding: 28px;
    color: #999;
}

@media (max-width: 900px) {
    .orders-stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 700px) {
    .detail-grid {
        grid-template-columns: 1fr;
    }

    .order-filter {
        flex-direction: column;
        align-items: stretch;
    }

    .order-filter .search-box,
    .order-filter select,
    .order-filter .btn-search {
        width: 100%;
    }
}

@media (max-width: 550px) {
    .orders-stats-grid {
        grid-template-columns: 1fr;
    }
}
</style>
</head>

<body>
<div class="admin-layout">

<!-- SIDEBAR -->
<?php include __DIR__ . '/../includes/sidebar.php'; ?>

<!-- NỘI DUNG CHÍNH -->
<main class="admin-main">

<header class="admin-topbar">
    <div>
        <span class="topbar-greeting">BOOKNEST ADMIN</span>
        <h1>Đơn hàng & thanh toán</h1>
        <p>Quản lý đơn hàng và xác nhận thanh toán của khách hàng.</p>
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

<div class="admin-content">

<?php if ($thongBao): ?>
    <div class="notice ok">
        <i class="fa-solid fa-circle-check"></i>
        <span><?= e($thongBao) ?></span>
    </div>
<?php endif; ?>

<?php if ($loi): ?>
    <div class="notice err">
        <i class="fa-solid fa-circle-exclamation"></i>
        <span><?= e($loi) ?></span>
    </div>
<?php endif; ?>

<!-- THỐNG KÊ -->
<section class="orders-stats-grid">

    <div class="order-stat-card">
        <div class="stat-top">
            <span>Tổng đơn hàng</span>
            <span class="stat-icon orange">
                <i class="fa-solid fa-receipt"></i>
            </span>
        </div>
        <strong><?= (int)$thongKe['tong_don'] ?></strong>
        <small>Đơn hàng trong hệ thống</small>
    </div>

    <div class="order-stat-card">
        <div class="stat-top">
            <span>Chờ xác nhận</span>
            <span class="stat-icon purple">
                <i class="fa-solid fa-clock"></i>
            </span>
        </div>
        <strong><?= (int)$thongKe['cho_xac_nhan'] ?></strong>
        <small>Đơn mới cần xử lý</small>
    </div>

    <div class="order-stat-card">
        <div class="stat-top">
            <span>Đang giao</span>
            <span class="stat-icon orange">
                <i class="fa-solid fa-truck"></i>
            </span>
        </div>
        <strong><?= (int)$thongKe['dang_giao'] ?></strong>
        <small>Đơn đang vận chuyển</small>
    </div>

    <div class="order-stat-card">
        <div class="stat-top">
            <span>Đã giao</span>
            <span class="stat-icon green">
                <i class="fa-solid fa-check"></i>
            </span>
        </div>
        <strong><?= (int)$thongKe['da_giao'] ?></strong>
        <small>Đơn giao thành công</small>
    </div>

    <div class="order-stat-card">
        <div class="stat-top">
            <span>Chưa thanh toán</span>
            <span class="stat-icon purple">
                <i class="fa-solid fa-hourglass-half"></i>
            </span>
        </div>
        <strong><?= (int)$thongKe['chua_thanh_toan'] ?></strong>
        <small>Đơn chờ đối soát</small>
    </div>

    <div class="order-stat-card">
        <div class="stat-top">
            <span>Đã thanh toán</span>
            <span class="stat-icon green">
                <i class="fa-solid fa-money-bill-wave"></i>
            </span>
        </div>
        <strong><?= (int)$thongKe['da_thanh_toan'] ?></strong>
        <small>Đơn đã thu tiền</small>
    </div>

</section>

<div class="content-card revenue-summary-card">
    <p>Tổng tiền đã xác nhận thanh toán</p>
    <h2><?= tien($tongDaThanhToan) ?></h2>
    <small>Chỉ cộng các đơn có trạng thái thanh toán “Đã thanh toán”.</small>
</div>

<?php if ($idChiTiet > 0): ?>

    <a class="back-link" href="orders.php">
        <i class="fa-solid fa-arrow-left"></i>
        Quay lại danh sách
    </a>

    <?php if ($donHangChiTiet): ?>

    <section class="content-card detail-card">

        <div class="content-heading">
            <div>
                <h2>
                    <i class="fa-solid fa-file-invoice"></i>
                    Chi tiết đơn hàng <?= e($donHangChiTiet['ma_don_hang']) ?>
                </h2>
                <p>Thông tin người nhận, sản phẩm và trạng thái xử lý đơn.</p>
            </div>
        </div>

        <div class="detail-grid">

            <div class="detail-item">
                <strong>Khách hàng:</strong><br>
                <?= e($donHangChiTiet['ho_ten'] ?? 'Không tìm thấy') ?>
            </div>

            <div class="detail-item">
                <strong>Email:</strong><br>
                <?= e($donHangChiTiet['email'] ?? '—') ?>
            </div>

            <div class="detail-item">
                <strong>Ngày đặt:</strong><br>
                <?= !empty($donHangChiTiet['ngay_dat'])
                    ? date('d/m/Y H:i', strtotime($donHangChiTiet['ngay_dat']))
                    : '—' ?>
            </div>

            <div class="detail-item">
                <strong>Số điện thoại nhận:</strong><br>
                <?= e($donHangChiTiet['so_dien_thoai_nhan']) ?>
            </div>

            <div class="detail-item">
                <strong>Địa chỉ nhận:</strong><br>
                <?= e($donHangChiTiet['dia_chi_nhan']) ?>
            </div>

            <div class="detail-item">
                <strong>Phương thức thanh toán:</strong><br>
                <?= e($phuongThuc[$donHangChiTiet['phuong_thuc_thanh_toan']] ?? $donHangChiTiet['phuong_thuc_thanh_toan']) ?>
            </div>

            <div class="detail-item">
                <strong>Trạng thái đơn hàng:</strong><br>
                <?= e($trangThaiDon[$donHangChiTiet['trang_thai']] ?? $donHangChiTiet['trang_thai']) ?>
            </div>

            <div class="detail-item">
                <strong>Trạng thái thanh toán:</strong><br>
                <span class="pill <?= $donHangChiTiet['trang_thai_thanh_toan'] === 'da_thanh_toan' ? 'done' : ($donHangChiTiet['trang_thai_thanh_toan'] === 'hoan_tien' ? 'cancel' : 'wait') ?>">
                    <?= e($trangThaiThanhToan[$donHangChiTiet['trang_thai_thanh_toan']] ?? 'Chưa thanh toán') ?>
                </span>
            </div>

            <div class="detail-item">
                <strong>Ngày thanh toán:</strong><br>
                <?= !empty($donHangChiTiet['ngay_thanh_toan'])
                    ? date('d/m/Y H:i', strtotime($donHangChiTiet['ngay_thanh_toan']))
                    : 'Chưa xác nhận' ?>
            </div>

            <div class="detail-item">
                <strong>Ghi chú:</strong><br>
                <?= e($donHangChiTiet['ghi_chu'] ?: 'Không có ghi chú') ?>
            </div>

        </div>

        <h3 style="color:var(--dark);font-size:15px;margin-bottom:12px">
            Sản phẩm trong đơn hàng
        </h3>

        <div class="book-table-wrapper">
            <table class="book-table">
                <thead>
                    <tr>
                        <th class="check-column">STT</th>
                        <th>TÊN SÁCH</th>
                        <th>ID SÁCH</th>
                        <th>SỐ LƯỢNG</th>
                        <th>ĐƠN GIÁ</th>
                        <th>THÀNH TIỀN</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($sanPhamList): ?>
                    <?php foreach ($sanPhamList as $i => $sp): ?>
                    <tr>
                        <td class="check-column"><?= $i + 1 ?></td>
                        <td><?= e($sp['ten_sach_luc_dat']) ?></td>
                        <td><?= (int)$sp['id_sach'] ?></td>
                        <td><?= (int)$sp['so_luong'] ?></td>
                        <td><?= tien($sp['don_gia']) ?></td>
                        <td class="money">
                            <?= tien($sp['so_luong'] * $sp['don_gia']) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="empty">
                            Đơn hàng chưa có sản phẩm.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="detail-total">
            Tổng tiền: <?= tien($donHangChiTiet['tong_tien']) ?>
        </div>

        <!-- CẬP NHẬT TRẠNG THÁI ĐƠN -->
        <form method="POST" class="detail-form">

            <input type="hidden" name="hanh_dong" value="cap_nhat_don">
            <input type="hidden" name="id_don_hang"
                   value="<?= (int)$donHangChiTiet['id_don_hang'] ?>">

            <label for="trang_thai">
                Cập nhật trạng thái đơn hàng
            </label>

            <select id="trang_thai" name="trang_thai">
                <?php foreach ($trangThaiDon as $key => $label): ?>
                    <option value="<?= e($key) ?>"
                        <?= $donHangChiTiet['trang_thai'] === $key ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn-search"
                onclick="return confirm('Bạn chắc chắn muốn cập nhật trạng thái đơn hàng?')">
                <i class="fa-solid fa-floppy-disk"></i>
                Lưu trạng thái đơn hàng
            </button>

        </form>

        <!-- CẬP NHẬT THANH TOÁN -->
        <form method="POST" class="detail-form">

            <input type="hidden" name="hanh_dong"
                   value="cap_nhat_thanh_toan">

            <input type="hidden" name="id_don_hang"
                   value="<?= (int)$donHangChiTiet['id_don_hang'] ?>">

            <label for="trang_thai_thanh_toan">
                Cập nhật trạng thái thanh toán
            </label>

            <select id="trang_thai_thanh_toan"
                    name="trang_thai_thanh_toan">

                <?php foreach ($trangThaiThanhToan as $key => $label): ?>
                    <option value="<?= e($key) ?>"
                        <?= $donHangChiTiet['trang_thai_thanh_toan'] === $key ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>

            </select>

            <p class="hint">
                Chỉ chọn “Đã thanh toán” sau khi đã kiểm tra tiền thực tế
                vào tài khoản hoặc đã nhận tiền mặt.
            </p>

            <button type="submit" class="btn-search"
                onclick="return confirm('Bạn đã kiểm tra giao dịch thực tế và muốn lưu trạng thái thanh toán?')">
                <i class="fa-solid fa-money-check-dollar"></i>
                Lưu trạng thái thanh toán
            </button>

        </form>

    </section>

    <?php else: ?>

        <div class="content-card empty">
            Không tìm thấy đơn hàng.
        </div>

    <?php endif; ?>

<?php else: ?>

<!-- DANH SÁCH ĐƠN HÀNG -->
<section class="content-card">

    <div class="content-heading">
        <div>
            <h2>Danh sách đơn hàng</h2>
            <p>Theo dõi đơn hàng và tình trạng thanh toán.</p>
        </div>
    </div>

    <form method="GET" class="order-filter">

        <div class="search-box">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" name="q"
                   value="<?= e($q) ?>"
                   placeholder="Tìm mã đơn, tên, email, số điện thoại">
        </div>

        <select name="trang_thai">
            <option value="">Tất cả trạng thái đơn</option>
            <?php foreach ($trangThaiDon as $key => $label): ?>
                <option value="<?= e($key) ?>"
                    <?= $filterDon === $key ? 'selected' : '' ?>>
                    <?= e($label) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select name="thanh_toan">
            <option value="">Tất cả thanh toán</option>
            <?php foreach ($trangThaiThanhToan as $key => $label): ?>
                <option value="<?= e($key) ?>"
                    <?= $filterThanhToan === $key ? 'selected' : '' ?>>
                    <?= e($label) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit" class="btn-search">
            <i class="fa-solid fa-magnifying-glass"></i>
            Tìm kiếm
        </button>

        <a href="orders.php" class="btn-reset">Làm mới</a>

    </form>

    <div class="book-table-wrapper">

        <table class="book-table orders-table">

            <thead>
                <tr>
                    <th class="check-column">STT</th>
                    <th>MÃ ĐƠN HÀNG</th>
                    <th>KHÁCH HÀNG</th>
                    <th>NGÀY ĐẶT</th>
                    <th>PHƯƠNG THỨC</th>
                    <th>THANH TOÁN</th>
                    <th>TỔNG TIỀN</th>
                    <th>TRẠNG THÁI ĐƠN</th>
                    <th>CHI TIẾT</th>
                </tr>
            </thead>

            <tbody>

            <?php if ($donHangList): ?>

                <?php foreach ($donHangList as $i => $dh):

                    $classes = [
                        'cho_xac_nhan' => 'wait',
                        'da_xac_nhan'  => 'confirmed',
                        'dang_giao'    => 'shipping',
                        'da_giao'      => 'done',
                        'da_huy'       => 'cancel'
                    ];

                    $paymentKey = $dh['trang_thai_thanh_toan'] ?? 'chua_thanh_toan';

                    $paymentClass = $paymentKey === 'da_thanh_toan'
                        ? 'done'
                        : ($paymentKey === 'hoan_tien' ? 'cancel' : 'wait');

                ?>

                <tr>
                    <td class="check-column"><?= $i + 1 ?></td>

                    <td class="code">
                        <?= e($dh['ma_don_hang']) ?>
                    </td>

                    <td>
                        <?= e($dh['ho_ten'] ?? 'Không tìm thấy') ?>
                    </td>

                    <td>
                        <?= !empty($dh['ngay_dat'])
                            ? date('d/m/Y H:i', strtotime($dh['ngay_dat']))
                            : '—' ?>
                    </td>

                    <td>
                        <?= e($phuongThuc[$dh['phuong_thuc_thanh_toan']] ?? $dh['phuong_thuc_thanh_toan']) ?>
                    </td>

                    <td>
                        <span class="pill <?= $paymentClass ?>">
                            <?= e($trangThaiThanhToan[$paymentKey] ?? $paymentKey) ?>
                        </span>
                    </td>

                    <td class="money">
                        <?= tien($dh['tong_tien']) ?>
                    </td>

                    <td>
                        <span class="pill <?= e($classes[$dh['trang_thai']] ?? '') ?>">
                            <?= e($trangThaiDon[$dh['trang_thai']] ?? $dh['trang_thai']) ?>
                        </span>
                    </td>

                    <td>
                        <a href="orders.php?id=<?= (int)$dh['id_don_hang'] ?>"
                           class="btn-edit" title="Xem chi tiết">
                            <i class="fa-solid fa-eye"></i>
                        </a>
                    </td>
                </tr>

                <?php endforeach; ?>

            <?php else: ?>

                <tr>
                    <td colspan="9" class="empty">
                        Không có đơn hàng phù hợp.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>
        </table>

    </div>

</section>

<?php endif; ?>

<footer class="admin-footer">
    BOOKNEST ADMIN PANEL · QUẢN LÝ CỬA HÀNG SÁCH
</footer>

</div>
</main>
</div>
</body>
</html>