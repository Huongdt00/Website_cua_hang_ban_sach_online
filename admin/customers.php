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

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$tenQuanLy = $_SESSION['khach_hang']['ho_ten'] ?? 'Quản lý';
$loi = '';
$thongBao = '';

// Xử lý cập nhật thông tin khách hàng
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hanhDong = $_POST['hanh_dong'] ?? '';
    $idKhachHang = (int)($_POST['id_khach_hang'] ?? 0);

    if ($hanhDong === 'sua') {
        $hoTen = trim($_POST['ho_ten'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $soDienThoai = trim($_POST['so_dien_thoai'] ?? '');
        $diaChi = trim($_POST['dia_chi'] ?? '');

        if ($idKhachHang <= 0) {
            $loi = 'Khách hàng không hợp lệ.';
        } elseif ($hoTen === '') {
            $loi = 'Vui lòng nhập họ tên khách hàng.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $loi = 'Địa chỉ email không hợp lệ.';
        } else {
            try {
                $stmt = $conn->prepare("
                    SELECT id_khach_hang
                    FROM khach_hang
                    WHERE email = ?
                    AND id_khach_hang <> ?
                    LIMIT 1
                ");
                $stmt->execute([$email, $idKhachHang]);

                if ($stmt->fetch()) {
                    $loi = 'Email này đã được sử dụng bởi tài khoản khác.';
                } else {
                    $stmt = $conn->prepare("
                        UPDATE khach_hang
                        SET ho_ten = ?,
                            email = ?,
                            so_dien_thoai = ?,
                            dia_chi = ?
                        WHERE id_khach_hang = ?
                        AND vai_tro = 'khach_hang'
                    ");

                    $stmt->execute([
                        $hoTen,
                        $email,
                        $soDienThoai,
                        $diaChi,
                        $idKhachHang
                    ]);

                    header('Location: customers.php?success=edit');
                    exit;
                }
            } catch (PDOException $ex) {
                $loi = 'Không thể cập nhật thông tin khách hàng.';
            }
        }
    }

    // Khóa hoặc mở khóa tài khoản
    if ($hanhDong === 'doi_trang_thai') {
        $trangThaiMoi = $_POST['trang_thai_moi'] ?? '';

        if (
            $idKhachHang <= 0 ||
            !in_array($trangThaiMoi, ['hoat_dong', 'khoa'], true)
        ) {
            $loi = 'Thông tin thay đổi trạng thái không hợp lệ.';
        } else {
            try {
                $stmt = $conn->prepare("
                    UPDATE khach_hang
                    SET trang_thai = ?
                    WHERE id_khach_hang = ?
                    AND vai_tro = 'khach_hang'
                ");

                $stmt->execute([$trangThaiMoi, $idKhachHang]);

                header('Location: customers.php?success=status');
                exit;
            } catch (PDOException $ex) {
                $loi = 'Không thể thay đổi trạng thái tài khoản.';
            }
        }
    }
}

// Thông báo thao tác
if (isset($_GET['success'])) {
    switch ($_GET['success']) {
        case 'edit':
            $thongBao = 'Cập nhật thông tin khách hàng thành công!';
            break;
        case 'status':
            $thongBao = 'Cập nhật trạng thái tài khoản thành công!';
            break;
    }
}

// Thống kê khách hàng
$thongKe = [
    'tong_khach_hang' => 0,
    'dang_hoat_dong'  => 0,
    'bi_khoa'         => 0,
];

$stmtThongKe = $conn->query("
    SELECT
        COUNT(*) AS tong_khach_hang,
        COALESCE(SUM(CASE WHEN trang_thai = 'hoat_dong' THEN 1 ELSE 0 END), 0) AS dang_hoat_dong,
        COALESCE(SUM(CASE WHEN trang_thai = 'khoa' THEN 1 ELSE 0 END), 0) AS bi_khoa
    FROM khach_hang
    WHERE vai_tro = 'khach_hang'
");
if ($stmtThongKe) {
    $rowThongKe = $stmtThongKe->fetch(PDO::FETCH_ASSOC);
    if ($rowThongKe) {
        $thongKe = $rowThongKe;
    }
}

// Tìm kiếm và lọc
$tuKhoa = trim($_GET['q'] ?? '');
$locTrangThai = $_GET['trang_thai'] ?? '';

$sqlDieuKien = ["kh.vai_tro = 'khach_hang'"];
$params = [];

if ($tuKhoa !== '') {
    $sqlDieuKien[] = "(
        kh.ho_ten LIKE ?
        OR kh.ten_dang_nhap LIKE ?
        OR kh.email LIKE ?
        OR kh.so_dien_thoai LIKE ?
    )";

    $tuKhoaLike = "%$tuKhoa%";
    $params = array_merge($params, [
        $tuKhoaLike,
        $tuKhoaLike,
        $tuKhoaLike,
        $tuKhoaLike
    ]);
}

if (in_array($locTrangThai, ['hoat_dong', 'khoa'], true)) {
    $sqlDieuKien[] = "kh.trang_thai = ?";
    $params[] = $locTrangThai;
}

$where = implode(' AND ', $sqlDieuKien);

// Danh sách khách hàng
$sql = "
    SELECT
        kh.id_khach_hang,
        kh.ho_ten,
        kh.ten_dang_nhap,
        kh.email,
        kh.so_dien_thoai,
        kh.dia_chi,
        kh.trang_thai,
        kh.ngay_tao
    FROM khach_hang kh
    WHERE $where
    ORDER BY kh.id_khach_hang DESC
";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$khachHangList = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Lấy khách hàng cần chỉnh sửa
$action = $_GET['action'] ?? '';
$idSua = (int)($_GET['id'] ?? 0);
$khachHangSua = null;

if ($action === 'edit' && $idSua > 0) {
    $stmt = $conn->prepare("
        SELECT *
        FROM khach_hang
        WHERE id_khach_hang = ?
        AND vai_tro = 'khach_hang'
        LIMIT 1
    ");

    $stmt->execute([$idSua]);
    $khachHangSua = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$khachHangSua) {
        $loi = 'Không tìm thấy khách hàng.';
        $action = '';
    }
}

$laTrangSua = ($action === 'edit' && $khachHangSua);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý khách hàng | BookNest Admin</title>

    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        .admin-main .admin-content {
            margin-left: 0 !important;
            width: 100% !important;
            min-width: 0;
            padding: 0;
        }

        .cust-stats-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 22px;
        }

        .cust-stat-card {
            min-height: 108px;
            padding: 16px 18px;
            border: 1px solid #ededeb;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 4px 18px rgba(30, 30, 30, .045);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .cust-stat-card .stat-top {
            margin-bottom: 6px;
        }

        .cust-stat-card strong {
            font-size: 24px;
            font-weight: 800;
            line-height: 1.2;
            color: var(--dark);
        }

        .cust-stat-card small {
            margin-top: 4px;
            font-size: 11px;
            color: #999;
        }

        .customer-form-card {
            margin-bottom: 22px;
        }

        .customer-form .form-group {
            margin-bottom: 14px;
        }

        .customer-form label {
            display: block;
            margin-bottom: 6px;
            font-size: 12px;
            font-weight: 700;
            color: var(--dark);
        }

        .customer-form input,
        .customer-form textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #e5e5e2;
            border-radius: 8px;
            font-size: 13px;
            font-family: inherit;
            color: var(--dark);
            background: #fff;
            outline: none;
        }

        .customer-form input:disabled {
            background: #f6f6f4;
            color: #888;
        }

        .customer-form input:focus,
        .customer-form textarea:focus {
            border-color: var(--orange);
            box-shadow: 0 0 0 3px rgba(243, 146, 22, .09);
        }

        .customer-form textarea {
            min-height: 86px;
            resize: vertical;
        }

        .form-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn-save,
        .btn-cancel {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            height: 38px;
            padding: 0 16px;
            border-radius: 8px;
            border: none;
            text-decoration: none;
            cursor: pointer;
            font-size: 12px;
            font-weight: 700;
        }

        .btn-save {
            background: var(--orange);
            color: #fff;
        }

        .btn-save:hover {
            background: var(--orange-dark);
        }

        .btn-cancel {
            background: #f2f2ef;
            color: #555;
        }

        .btn-cancel:hover {
            background: #e7e7e3;
        }

        .alert-message {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 12px 15px;
            border-radius: 10px;
            margin-bottom: 18px;
            font-size: 12.5px;
            font-weight: 600;
        }

        .alert-success {
            background: #e9f7ed;
            color: #26834a;
            border: 1px solid #c9ebd4;
        }

        .alert-error {
            background: #fff0ee;
            color: #c34d45;
            border: 1px solid #fad2cd;
        }

        .cust-table {
            min-width: 820px;
        }

        .cust-table th,
        .cust-table td {
            padding: 10px 12px;
        }

        .customer-name {
            font-weight: 700;
            color: var(--dark);
            white-space: nowrap;
        }

        .customer-email {
            color: #666;
            font-size: 12px;
            overflow-wrap: anywhere;
        }

        .customer-username {
            color: var(--orange-dark);
            font-weight: 700;
            white-space: nowrap;
        }

        .customer-actions {
            display: flex;
            align-items: center;
            gap: 7px;
            white-space: nowrap;
        }

        .toggle-form {
            display: inline-flex;
            margin: 0;
        }

        .btn-toggle {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            border: none;
            border-radius: 7px;
            cursor: pointer;
            font-size: 13px;
            transition: .2s;
        }

        .btn-lock {
            background: #fff0ee;
            color: #c34d45;
        }

        .btn-lock:hover {
            background: #ffe0dc;
        }

        .btn-unlock {
            background: #e9f7ed;
            color: #26834a;
        }

        .btn-unlock:hover {
            background: #d4f0dc;
        }

        @media (max-width: 900px) {
            .cust-stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 550px) {
            .cust-stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<div class="admin-layout">

    <!-- SIDEBAR -->
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <!-- MAIN CONTENT -->
    <main class="admin-main">

        <header class="admin-topbar">
            <div>
                <span class="topbar-greeting">BOOKNEST ADMIN</span>
                <h1>Quản lý khách hàng</h1>
                <p>Theo dõi và quản lý tài khoản khách hàng của BookNest.</p>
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
                <div class="alert-message alert-success">
                    <i class="fa-solid fa-circle-check"></i>
                    <span><?= e($thongBao) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($loi): ?>
                <div class="alert-message alert-error">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <span><?= e($loi) ?></span>
                </div>
            <?php endif; ?>

            <!-- THỐNG KÊ -->
            <section class="cust-stats-grid">
                <div class="cust-stat-card">
                    <div class="stat-top">
                        <span>Tổng khách hàng</span>
                        <span class="stat-icon orange">
                            <i class="fa-solid fa-users"></i>
                        </span>
                    </div>
                    <strong><?= (int)$thongKe['tong_khach_hang'] ?></strong>
                    <small>Tài khoản khách hàng</small>
                </div>

                <div class="cust-stat-card">
                    <div class="stat-top">
                        <span>Đang hoạt động</span>
                        <span class="stat-icon green">
                            <i class="fa-solid fa-user-check"></i>
                        </span>
                    </div>
                    <strong><?= (int)$thongKe['dang_hoat_dong'] ?></strong>
                    <small>Tài khoản đang sử dụng</small>
                </div>

                <div class="cust-stat-card">
                    <div class="stat-top">
                        <span>Tài khoản bị khóa</span>
                        <span class="stat-icon purple">
                            <i class="fa-solid fa-user-lock"></i>
                        </span>
                    </div>
                    <strong><?= (int)$thongKe['bi_khoa'] ?></strong>
                    <small>Tài khoản tạm khóa</small>
                </div>
            </section>

            <!-- FORM CHỈNH SỬA -->
            <?php if ($laTrangSua): ?>
                <section class="content-card customer-form-card">
                    <div class="content-heading">
                        <div>
                            <h2>
                                <i class="fa-solid fa-user-pen"></i>
                                Chỉnh sửa thông tin khách hàng
                            </h2>
                            <p>Cập nhật thông tin liên hệ và địa chỉ của khách hàng.</p>
                        </div>
                    </div>

                    <form method="POST" action="customers.php" class="customer-form">
                        <input type="hidden" name="hanh_dong" value="sua">
                        <input type="hidden" name="id_khach_hang" value="<?= (int)$khachHangSua['id_khach_hang'] ?>">

                        <div class="form-group">
                            <label for="ho_ten">Họ và tên *</label>
                            <input
                                type="text"
                                id="ho_ten"
                                name="ho_ten"
                                required
                                value="<?= e($khachHangSua['ho_ten']) ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label for="ten_dang_nhap">Tên đăng nhập</label>
                            <input
                                type="text"
                                id="ten_dang_nhap"
                                value="<?= e($khachHangSua['ten_dang_nhap']) ?>"
                                disabled
                            >
                        </div>

                        <div class="form-group">
                            <label for="email">Email *</label>
                            <input
                                type="email"
                                id="email"
                                name="email"
                                required
                                value="<?= e($khachHangSua['email']) ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label for="so_dien_thoai">Số điện thoại</label>
                            <input
                                type="text"
                                id="so_dien_thoai"
                                name="so_dien_thoai"
                                value="<?= e($khachHangSua['so_dien_thoai']) ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label for="dia_chi">Địa chỉ</label>
                            <textarea id="dia_chi" name="dia_chi"><?= e($khachHangSua['dia_chi']) ?></textarea>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn-save">
                                <i class="fa-solid fa-floppy-disk"></i>
                                Lưu thay đổi
                            </button>

                            <a href="customers.php" class="btn-cancel">
                                Hủy
                            </a>
                        </div>
                    </form>
                </section>
            <?php endif; ?>

            <!-- DANH SÁCH KHÁCH HÀNG -->
            <section class="content-card">
                <div class="content-heading">
                    <div>
                        <h2>Danh sách khách hàng</h2>
                        <p>Thông tin các tài khoản khách hàng đã đăng ký.</p>
                    </div>
                </div>

                <!-- TÌM KIẾM VÀ LỌC -->
                <form method="GET" action="customers.php" class="filter-form">
                    <div class="search-box">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input
                            type="text"
                            name="q"
                            placeholder="Tìm tên, tài khoản, email, số điện thoại..."
                            value="<?= e($tuKhoa) ?>"
                        >
                    </div>

                    <select name="trang_thai">
                        <option value="">Tất cả trạng thái</option>
                        <option value="hoat_dong" <?= $locTrangThai === 'hoat_dong' ? 'selected' : '' ?>>
                            Đang hoạt động
                        </option>
                        <option value="khoa" <?= $locTrangThai === 'khoa' ? 'selected' : '' ?>>
                            Đã khóa
                        </option>
                    </select>

                    <button type="submit" class="btn-search">
                        Tìm kiếm
                    </button>

                    <a href="customers.php" class="btn-reset">
                        Làm mới
                    </a>
                </form>

                <div class="book-table-wrapper">
                    <table class="book-table cust-table">
                        <thead>
                            <tr>
                                <th class="check-column">STT</th>
                                <th>KHÁCH HÀNG</th>
                                <th>TÊN ĐĂNG NHẬP</th>
                                <th>EMAIL</th>
                                <th>SỐ ĐIỆN THOẠI</th>
                                <th>NGÀY ĐĂNG KÝ</th>
                                <th>TRẠNG THÁI</th>
                                <th>THAO TÁC</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (count($khachHangList) > 0): ?>
                                <?php foreach ($khachHangList as $index => $kh): ?>
                                    <tr>
                                        <td class="check-column"><?= $index + 1 ?></td>

                                        <td class="customer-name">
                                            <?= e($kh['ho_ten']) ?>
                                        </td>

                                        <td class="customer-username">
                                            <?= e($kh['ten_dang_nhap']) ?>
                                        </td>

                                        <td class="customer-email">
                                            <?= e($kh['email']) ?>
                                        </td>

                                        <td>
                                            <?= e($kh['so_dien_thoai'] ?: 'Chưa cập nhật') ?>
                                        </td>

                                        <td>
                                            <?= $kh['ngay_tao']
                                                ? date('d/m/Y', strtotime($kh['ngay_tao']))
                                                : '—' ?>
                                        </td>

                                        <td>
                                            <?php if ($kh['trang_thai'] === 'hoat_dong'): ?>
                                                <span class="status status-active">
                                                    <i class="fa-solid fa-circle"></i>
                                                    Đang hoạt động
                                                </span>
                                            <?php else: ?>
                                                <span class="status status-inactive">
                                                    <i class="fa-solid fa-circle"></i>
                                                    Đã khóa
                                                </span>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <div class="customer-actions">
                                                <a
                                                    href="customers.php?action=edit&id=<?= (int)$kh['id_khach_hang'] ?>"
                                                    class="btn-edit"
                                                    title="Chỉnh sửa"
                                                >
                                                    <i class="fa-solid fa-pen"></i>
                                                </a>

                                                <form
                                                    method="POST"
                                                    action="customers.php"
                                                    class="toggle-form"
                                                    onsubmit="return confirm('Bạn có chắc muốn thay đổi trạng thái tài khoản này?');"
                                                >
                                                    <input type="hidden" name="hanh_dong" value="doi_trang_thai">
                                                    <input type="hidden" name="id_khach_hang" value="<?= (int)$kh['id_khach_hang'] ?>">

                                                    <?php if ($kh['trang_thai'] === 'hoat_dong'): ?>
                                                        <input type="hidden" name="trang_thai_moi" value="khoa">
                                                        <button
                                                            type="submit"
                                                            class="btn-toggle btn-lock"
                                                            title="Khóa tài khoản"
                                                        >
                                                            <i class="fa-solid fa-lock"></i>
                                                        </button>
                                                    <?php else: ?>
                                                        <input type="hidden" name="trang_thai_moi" value="hoat_dong">
                                                        <button
                                                            type="submit"
                                                            class="btn-toggle btn-unlock"
                                                            title="Mở khóa tài khoản"
                                                        >
                                                            <i class="fa-solid fa-lock-open"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="empty-message">
                                        <i class="fa-solid fa-users"></i>
                                        <p>Không tìm thấy khách hàng nào.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <footer class="admin-footer">
                BOOKNEST ADMIN PANEL · QUẢN LÝ CỬA HÀNG SÁCH
            </footer>

        </div>
    </main>

</div>

</body>
</html>