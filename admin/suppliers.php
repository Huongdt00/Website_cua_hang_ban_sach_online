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

function tien($value) {
    return number_format((float)$value, 0, ',', '.') . ' đ';
}

$tenQuanLy = $_SESSION['khach_hang']['ho_ten'] ?? 'Quản lý';
$thongBao = '';
$loi = '';

// Xử lý các thao tác
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        // THÊM NHÀ CUNG CẤP
        if ($action === 'them_ncc') {
            $ten = trim($_POST['ten_nha_cung_cap'] ?? '');
            $nguoiLienHe = trim($_POST['nguoi_lien_he'] ?? '');
            $sdt = trim($_POST['so_dien_thoai'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $diaChi = trim($_POST['dia_chi'] ?? '');
            $ghiChu = trim($_POST['ghi_chu'] ?? '');

            if ($ten === '') {
                throw new Exception('Vui lòng nhập tên nhà cung cấp.');
            }

            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('Email không hợp lệ.');
            }

            $stmt = $conn->prepare("
                INSERT INTO nha_cung_cap
                (ten_nha_cung_cap, nguoi_lien_he, so_dien_thoai,
                 email, dia_chi, ghi_chu)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $ten, $nguoiLienHe, $sdt,
                $email, $diaChi, $ghiChu
            ]);

            header('Location: suppliers.php?msg=added');
            exit;
        }

        // SỬA NHÀ CUNG CẤP
        if ($action === 'sua_ncc') {
            $id = (int)($_POST['id_nha_cung_cap'] ?? 0);
            $ten = trim($_POST['ten_nha_cung_cap'] ?? '');
            $nguoiLienHe = trim($_POST['nguoi_lien_he'] ?? '');
            $sdt = trim($_POST['so_dien_thoai'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $diaChi = trim($_POST['dia_chi'] ?? '');
            $ghiChu = trim($_POST['ghi_chu'] ?? '');

            if ($id <= 0 || $ten === '') {
                throw new Exception('Thông tin nhà cung cấp không hợp lệ.');
            }

            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('Email không hợp lệ.');
            }

            $stmt = $conn->prepare("
                UPDATE nha_cung_cap
                SET ten_nha_cung_cap = ?,
                    nguoi_lien_he = ?,
                    so_dien_thoai = ?,
                    email = ?,
                    dia_chi = ?,
                    ghi_chu = ?
                WHERE id_nha_cung_cap = ?
            ");

            $stmt->execute([
                $ten, $nguoiLienHe, $sdt,
                $email, $diaChi, $ghiChu, $id
            ]);

            header('Location: suppliers.php?msg=updated');
            exit;
        }

        // ẨN NHÀ CUNG CẤP
        if ($action === 'an_ncc') {
            $id = (int)($_POST['id_nha_cung_cap'] ?? 0);

            $stmt = $conn->prepare("
                UPDATE nha_cung_cap
                SET trang_thai = 0
                WHERE id_nha_cung_cap = ?
            ");
            $stmt->execute([$id]);

            header('Location: suppliers.php?msg=hidden');
            exit;
        }

        // KÍCH HOẠT NHÀ CUNG CẤP
        if ($action === 'hien_ncc') {
            $id = (int)($_POST['id_nha_cung_cap'] ?? 0);

            $stmt = $conn->prepare("
                UPDATE nha_cung_cap
                SET trang_thai = 1
                WHERE id_nha_cung_cap = ?
            ");
            $stmt->execute([$id]);

            header('Location: suppliers.php?msg=shown');
            exit;
        }

        // TẠO PHIẾU NHẬP
        if ($action === 'tao_phieu_nhap') {
            $idNcc = (int)($_POST['id_nha_cung_cap'] ?? 0);
            $ghiChu = trim($_POST['ghi_chu_nhap'] ?? '');

            $ids = $_POST['id_sach'] ?? [];
            $soLuongs = $_POST['so_luong'] ?? [];
            $giaNhaps = $_POST['gia_nhap'] ?? [];

            if ($idNcc <= 0) {
                throw new Exception('Vui lòng chọn nhà cung cấp.');
            }

            if (empty($ids)) {
                throw new Exception('Vui lòng chọn ít nhất một đầu sách.');
            }

            $conn->beginTransaction();

            $checkNcc = $conn->prepare("
                SELECT id_nha_cung_cap
                FROM nha_cung_cap
                WHERE id_nha_cung_cap = ? AND trang_thai = 1
            ");
            $checkNcc->execute([$idNcc]);

            if (!$checkNcc->fetch()) {
                throw new Exception('Nhà cung cấp không tồn tại hoặc đã bị ẩn.');
            }

            $maPhieu = 'PN' . date('YmdHis');
            $idNhanVien = $_SESSION['khach_hang']['id_khach_hang'];

            $tongTien = 0;
            $chiTiet = [];

            foreach ($ids as $i => $idSach) {
                $idSach = (int)$idSach;
                $soLuong = (int)($soLuongs[$i] ?? 0);
                $giaNhap = (float)($giaNhaps[$i] ?? 0);

                if ($idSach <= 0 || $soLuong <= 0 || $giaNhap < 0) {
                    throw new Exception('Thông tin sách, số lượng hoặc giá nhập không hợp lệ.');
                }

                $checkSach = $conn->prepare("
                    SELECT id_sach, ten_sach
                    FROM sach
                    WHERE id_sach = ?
                    FOR UPDATE
                ");
                $checkSach->execute([$idSach]);
                $sach = $checkSach->fetch();

                if (!$sach) {
                    throw new Exception('Có sách không tồn tại trong hệ thống.');
                }

                $thanhTien = $soLuong * $giaNhap;
                $tongTien += $thanhTien;

                $chiTiet[] = [
                    'id_sach' => $idSach,
                    'so_luong' => $soLuong,
                    'gia_nhap' => $giaNhap,
                    'thanh_tien' => $thanhTien
                ];
            }

            $stmt = $conn->prepare("
                INSERT INTO phieu_nhap
                (ma_phieu_nhap, id_nha_cung_cap, id_nhan_vien,
                 tong_tien, ghi_chu, trang_thai)
                VALUES (?, ?, ?, ?, ?, 'hoan_thanh')
            ");

            $stmt->execute([
                $maPhieu,
                $idNcc,
                $idNhanVien,
                $tongTien,
                $ghiChu
            ]);

            $idPhieu = (int)$conn->lastInsertId();

            foreach ($chiTiet as $item) {
                $stmt = $conn->prepare("
                    INSERT INTO chi_tiet_phieu_nhap
                    (id_phieu_nhap, id_sach, so_luong,
                     gia_nhap, thanh_tien)
                    VALUES (?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $idPhieu,
                    $item['id_sach'],
                    $item['so_luong'],
                    $item['gia_nhap'],
                    $item['thanh_tien']
                ]);

                $stmt = $conn->prepare("
                    UPDATE sach
                    SET so_luong_ton = so_luong_ton + ?
                    WHERE id_sach = ?
                ");

                $stmt->execute([
                    $item['so_luong'],
                    $item['id_sach']
                ]);
            }

            $conn->commit();

            header('Location: suppliers.php?msg=imported');
            exit;
        }
    } catch (Throwable $ex) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $loi = $ex->getMessage();
    }
}

// Thông báo sau thao tác
$messages = [
    'added'    => 'Thêm nhà cung cấp thành công.',
    'updated'  => 'Cập nhật nhà cung cấp thành công.',
    'hidden'   => 'Đã ẩn nhà cung cấp.',
    'shown'    => 'Đã kích hoạt nhà cung cấp.',
    'imported' => 'Tạo phiếu nhập thành công và đã cập nhật tồn kho.'
];

if (isset($_GET['msg']) && isset($messages[$_GET['msg']])) {
    $thongBao = $messages[$_GET['msg']];
}

// Tìm kiếm nhà cung cấp
$keyword = trim($_GET['q'] ?? '');

$sqlNcc = "
    SELECT *
    FROM nha_cung_cap
    WHERE ten_nha_cung_cap LIKE ?
       OR so_dien_thoai LIKE ?
       OR email LIKE ?
    ORDER BY id_nha_cung_cap DESC
";

$stmt = $conn->prepare($sqlNcc);
$search = '%' . $keyword . '%';
$stmt->execute([$search, $search, $search]);
$nhaCungCaps = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Danh sách sách để nhập
$sachList = $conn->query("
    SELECT id_sach, ma_sach, ten_sach, so_luong_ton, gia_ban
    FROM sach
    ORDER BY ten_sach ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Thống kê
$tongNcc = (int)$conn->query("
    SELECT COUNT(*) FROM nha_cung_cap
")->fetchColumn();

$tongPhieu = (int)$conn->query("
    SELECT COUNT(*) FROM phieu_nhap
    WHERE trang_thai = 'hoan_thanh'
")->fetchColumn();

$tongTienNhap = (float)$conn->query("
    SELECT COALESCE(SUM(tong_tien), 0)
    FROM phieu_nhap
    WHERE trang_thai = 'hoan_thanh'
")->fetchColumn();

$tongSachNhap = (int)$conn->query("
    SELECT COALESCE(SUM(ct.so_luong), 0)
    FROM chi_tiet_phieu_nhap ct
    JOIN phieu_nhap pn ON pn.id_phieu_nhap = ct.id_phieu_nhap
    WHERE pn.trang_thai = 'hoan_thanh'
")->fetchColumn();

// Lịch sử nhập hàng
$phieuNhapList = $conn->query("
    SELECT pn.*, ncc.ten_nha_cung_cap
    FROM phieu_nhap pn
    JOIN nha_cung_cap ncc
        ON pn.id_nha_cung_cap = ncc.id_nha_cung_cap
    ORDER BY pn.id_phieu_nhap DESC
    LIMIT 50
")->fetchAll(PDO::FETCH_ASSOC);

// Lấy thông tin nhà cung cấp cần sửa
$suaNcc = null;
if (isset($_GET['edit'])) {
    $idEdit = (int)$_GET['edit'];

    $stmt = $conn->prepare("
        SELECT * FROM nha_cung_cap
        WHERE id_nha_cung_cap = ?
    ");
    $stmt->execute([$idEdit]);
    $suaNcc = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nhập hàng & Nhà cung cấp | BookNest Admin</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .admin-main .admin-content {
            margin-left: 0 !important;
            width: 100% !important;
            min-width: 0;
            padding: 0;
        }

        .supplier-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 22px;
        }

        .supplier-stat {
            min-height: 112px;
            padding: 16px 18px;
            border: 1px solid #ededeb;
            border-radius: 13px;
            background: #fff;
            box-shadow: 0 4px 18px rgba(30, 30, 30, .045);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .supplier-stat .stat-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 6px;
        }

        .supplier-stat .number {
            font-size: 23px;
            font-weight: 800;
            color: var(--dark);
            line-height: 1.2;
        }

        .supplier-stat .name {
            font-size: 12px;
            font-weight: 600;
            color: #777;
        }

        .supplier-stat .icon {
            width: 34px;
            height: 34px;
            flex-shrink: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            border-radius: 9px;
            font-size: 14px;
        }

        .icon-orange { background: #fff0dc; color: var(--orange-dark); }
        .icon-green  { background: #e8f6ed; color: #26965c; }
        .icon-blue   { background: #e9f2ff; color: #3977cb; }
        .icon-purple { background: #f0eaff; color: #7e57c2; }

        .supplier-form {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .supplier-form input,
        .supplier-form textarea,
        .supplier-form select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #e5e5e2;
            border-radius: 8px;
            outline: none;
            font: inherit;
            font-size: 13px;
            color: var(--dark);
            background: #fff;
        }

        .supplier-form input:focus,
        .supplier-form textarea:focus,
        .supplier-form select:focus {
            border-color: var(--orange);
            box-shadow: 0 0 0 3px rgba(243, 146, 22, .09);
        }

        .supplier-form textarea {
            min-height: 82px;
            resize: vertical;
        }

        .full-width {
            grid-column: 1 / -1;
        }

        .primary-btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            height: 38px;
            padding: 0 16px;
            border: none;
            border-radius: 8px;
            color: #fff;
            background: var(--orange);
            cursor: pointer;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        .primary-btn:hover {
            background: var(--orange-dark);
        }

        .secondary-btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            height: 38px;
            padding: 0 14px;
            text-decoration: none;
            color: #555;
            background: #f2f2ef;
            border: none;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
        }

        .secondary-btn:hover {
            background: #e6e6e2;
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

        .notice-success {
            color: #217744;
            background: #e7f7ed;
            border: 1px solid #c9ebd4;
        }

        .notice-error {
            color: #b52d2d;
            background: #ffeded;
            border: 1px solid #fad2cd;
        }

        .sup-table {
            min-width: 760px;
        }

        .action-btn {
            border: none;
            width: 30px;
            height: 30px;
            border-radius: 7px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            margin-right: 4px;
        }

        .edit-btn { color: #d88932; background: #fff2df; }
        .hide-btn { color: #d9534f; background: #ffeded; }
        .show-btn { color: #269653; background: #e5f7eb; }

        .status-active,
        .status-hidden {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 10.5px;
            font-weight: 700;
            white-space: nowrap;
        }

        .status-active {
            background: #e9f7ed;
            color: #218348;
        }

        .status-hidden {
            background: #fff0ee;
            color: #c43e37;
        }

        .import-row {
            display: grid;
            grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) minmax(0, 1fr) 38px;
            gap: 10px;
            margin-bottom: 10px;
            align-items: center;
        }

        .import-row select,
        .import-row input {
            width: 100%;
            min-width: 0;
            height: 38px;
            padding: 0 11px;
            border: 1px solid #e5e5e2;
            border-radius: 8px;
            font: inherit;
            font-size: 12.5px;
            color: var(--dark);
            background: #fff;
        }

        .remove-row {
            border: none;
            background: #ffeded;
            color: #d9534f;
            width: 38px;
            height: 38px;
            border-radius: 8px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .form-label {
            font-size: 12px;
            color: var(--dark);
            font-weight: 700;
            display: block;
            margin-bottom: 6px;
        }

        @media (max-width: 1100px) {
            .supplier-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 650px) {
            .supplier-stats {
                grid-template-columns: 1fr;
            }
            .supplier-form {
                grid-template-columns: 1fr;
            }
            .full-width {
                grid-column: auto;
            }
            .import-row {
                grid-template-columns: 1fr 1fr;
            }
        }
    </style>
</head>

<body>
<div class="admin-layout">

    <!-- SIDEBAR -->
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <!-- MAIN -->
    <main class="admin-main">

        <header class="admin-topbar">
            <div>
                <span class="topbar-greeting">BOOKNEST ADMIN</span>
                <h1>Nhập hàng & Nhà cung cấp</h1>
                <p>Quản lý nguồn cung cấp và quá trình nhập sách vào kho.</p>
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
                <div class="notice notice-success">
                    <i class="fa-solid fa-circle-check"></i>
                    <span><?= e($thongBao) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($loi): ?>
                <div class="notice notice-error">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <span><?= e($loi) ?></span>
                </div>
            <?php endif; ?>

            <!-- THỐNG KÊ -->
            <section class="supplier-stats">

                <div class="supplier-stat">
                    <div class="stat-head">
                        <span class="name">Tổng nhà cung cấp</span>
                        <span class="icon icon-orange">
                            <i class="fa-solid fa-truck"></i>
                        </span>
                    </div>
                    <div class="number"><?= (int)$tongNcc ?></div>
                </div>

                <div class="supplier-stat">
                    <div class="stat-head">
                        <span class="name">Phiếu nhập hoàn thành</span>
                        <span class="icon icon-green">
                            <i class="fa-solid fa-file-invoice"></i>
                        </span>
                    </div>
                    <div class="number"><?= (int)$tongPhieu ?></div>
                </div>

                <div class="supplier-stat">
                    <div class="stat-head">
                        <span class="name">Tổng số sách đã nhập</span>
                        <span class="icon icon-blue">
                            <i class="fa-solid fa-book"></i>
                        </span>
                    </div>
                    <div class="number"><?= number_format((int)$tongSachNhap) ?></div>
                </div>

                <div class="supplier-stat">
                    <div class="stat-head">
                        <span class="name">Tổng tiền nhập hàng</span>
                        <span class="icon icon-purple">
                            <i class="fa-solid fa-money-bill-wave"></i>
                        </span>
                    </div>
                    <div class="number"><?= tien($tongTienNhap) ?></div>
                </div>

            </section>

            <!-- FORM THÊM / SỬA NHÀ CUNG CẤP -->
            <section class="content-card">
                <div class="content-heading">
                    <div>
                        <h2>
                            <?= $suaNcc ? 'Cập nhật nhà cung cấp' : 'Thêm nhà cung cấp mới' ?>
                        </h2>
                        <p>Nhập thông tin liên hệ của nhà cung cấp sách.</p>
                    </div>
                </div>

                <form method="POST" class="supplier-form">

                    <input type="hidden" name="action"
                           value="<?= $suaNcc ? 'sua_ncc' : 'them_ncc' ?>">

                    <?php if ($suaNcc): ?>
                        <input type="hidden" name="id_nha_cung_cap"
                               value="<?= (int)$suaNcc['id_nha_cung_cap'] ?>">
                    <?php endif; ?>

                    <div>
                        <label class="form-label">Tên nhà cung cấp *</label>
                        <input type="text" name="ten_nha_cung_cap"
                               required maxlength="150"
                               value="<?= e($suaNcc['ten_nha_cung_cap'] ?? '') ?>"
                               placeholder="Nhập tên nhà cung cấp">
                    </div>

                    <div>
                        <label class="form-label">Người liên hệ</label>
                        <input type="text" name="nguoi_lien_he"
                               value="<?= e($suaNcc['nguoi_lien_he'] ?? '') ?>"
                               placeholder="Họ tên người liên hệ">
                    </div>

                    <div>
                        <label class="form-label">Số điện thoại</label>
                        <input type="text" name="so_dien_thoai"
                               value="<?= e($suaNcc['so_dien_thoai'] ?? '') ?>"
                               placeholder="Số điện thoại">
                    </div>

                    <div>
                        <label class="form-label">Email</label>
                        <input type="email" name="email"
                               value="<?= e($suaNcc['email'] ?? '') ?>"
                               placeholder="Email nhà cung cấp">
                    </div>

                    <div class="full-width">
                        <label class="form-label">Địa chỉ</label>
                        <input type="text" name="dia_chi"
                               value="<?= e($suaNcc['dia_chi'] ?? '') ?>"
                               placeholder="Địa chỉ nhà cung cấp">
                    </div>

                    <div class="full-width">
                        <label class="form-label">Ghi chú</label>
                        <textarea name="ghi_chu"
                                  placeholder="Thông tin bổ sung..."><?= e($suaNcc['ghi_chu'] ?? '') ?></textarea>
                    </div>

                    <div class="full-width" style="display:flex;gap:10px;flex-wrap:wrap">
                        <button type="submit" class="primary-btn">
                            <i class="fa-solid fa-floppy-disk"></i>
                            <?= $suaNcc ? 'Lưu thay đổi' : 'Thêm nhà cung cấp' ?>
                        </button>

                        <?php if ($suaNcc): ?>
                            <a href="suppliers.php" class="secondary-btn">Hủy sửa</a>
                        <?php endif; ?>
                    </div>

                </form>
            </section>

            <!-- DANH SÁCH NHÀ CUNG CẤP -->
            <section class="content-card">

                <div class="content-heading">
                    <div>
                        <h2>Danh sách nhà cung cấp</h2>
                        <p>Quản lý các đơn vị cung cấp sách cho cửa hàng.</p>
                    </div>

                    <form method="GET" class="filter-form" style="margin-bottom:0">
                        <div class="search-box">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input type="text" name="q"
                                   value="<?= e($keyword) ?>"
                                   placeholder="Tìm tên, số điện thoại, email...">
                        </div>
                        <button class="btn-search" type="submit">
                            Tìm kiếm
                        </button>
                        <a href="suppliers.php" class="btn-reset">Làm mới</a>
                    </form>
                </div>

                <div class="book-table-wrapper">
                    <table class="book-table sup-table">
                        <thead>
                            <tr>
                                <th class="check-column">STT</th>
                                <th>NHÀ CUNG CẤP</th>
                                <th>NGƯỜI LIÊN HỆ</th>
                                <th>SỐ ĐIỆN THOẠI</th>
                                <th>EMAIL</th>
                                <th>TRẠNG THÁI</th>
                                <th>THAO TÁC</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php if (empty($nhaCungCaps)): ?>
                            <tr>
                                <td colspan="7" class="empty-message">
                                    <i class="fa-solid fa-truck"></i>
                                    <p>Chưa có nhà cung cấp nào.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($nhaCungCaps as $i => $ncc): ?>
                                <tr>
                                    <td class="check-column"><?= $i + 1 ?></td>
                                    <td><strong><?= e($ncc['ten_nha_cung_cap']) ?></strong></td>
                                    <td><?= e($ncc['nguoi_lien_he']) ?></td>
                                    <td><?= e($ncc['so_dien_thoai']) ?></td>
                                    <td><?= e($ncc['email']) ?></td>
                                    <td>
                                        <?php if ($ncc['trang_thai']): ?>
                                            <span class="status-active">
                                                <i class="fa-solid fa-circle"></i>
                                                Đang hoạt động
                                            </span>
                                        <?php else: ?>
                                            <span class="status-hidden">
                                                <i class="fa-solid fa-circle"></i>
                                                Đã ẩn
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a class="action-btn edit-btn"
                                           href="suppliers.php?edit=<?= (int)$ncc['id_nha_cung_cap'] ?>"
                                           title="Sửa">
                                            <i class="fa-solid fa-pen"></i>
                                        </a>

                                        <?php if ($ncc['trang_thai']): ?>
                                            <form method="POST" style="display:inline"
                                                  onsubmit="return confirm('Ẩn nhà cung cấp này?')">
                                                <input type="hidden" name="action" value="an_ncc">
                                                <input type="hidden" name="id_nha_cung_cap"
                                                       value="<?= (int)$ncc['id_nha_cung_cap'] ?>">
                                                <button class="action-btn hide-btn" type="submit" title="Ẩn">
                                                    <i class="fa-solid fa-eye-slash"></i>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <form method="POST" style="display:inline">
                                                <input type="hidden" name="action" value="hien_ncc">
                                                <input type="hidden" name="id_nha_cung_cap"
                                                       value="<?= (int)$ncc['id_nha_cung_cap'] ?>">
                                                <button class="action-btn show-btn" type="submit" title="Kích hoạt">
                                                    <i class="fa-solid fa-eye"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- TẠO PHIẾU NHẬP -->
            <section class="content-card">

                <div class="content-heading">
                    <div>
                        <h2>Tạo phiếu nhập sách</h2>
                        <p>Chọn nhà cung cấp và các đầu sách cần nhập kho.</p>
                    </div>
                </div>

                <?php if (empty($sachList)): ?>
                    <div class="notice notice-error">
                        Chưa có sách trong hệ thống. Vui lòng thêm sách trước khi nhập hàng.
                    </div>
                <?php else: ?>

                <form method="POST" id="importForm">
                    <input type="hidden" name="action" value="tao_phieu_nhap">

                    <div style="max-width:500px;margin-bottom:20px">
                        <label class="form-label">Nhà cung cấp *</label>
                        <select name="id_nha_cung_cap" required
                                style="width:100%;height:40px;padding:0 12px;border:1px solid #e5e5e2;border-radius:8px;background:#fff">
                            <option value="">-- Chọn nhà cung cấp --</option>
                            <?php foreach ($nhaCungCaps as $ncc): ?>
                                <?php if ($ncc['trang_thai']): ?>
                                    <option value="<?= (int)$ncc['id_nha_cung_cap'] ?>">
                                        <?= e($ncc['ten_nha_cung_cap']) ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="import-row" style="font-size:11px;color:#888;font-weight:700">
                        <div>ĐẦU SÁCH</div>
                        <div>SỐ LƯỢNG</div>
                        <div>GIÁ NHẬP / CUỐN</div>
                        <div></div>
                    </div>

                    <div id="importRows"></div>

                    <button type="button" class="secondary-btn" onclick="addImportRow()">
                        <i class="fa-solid fa-plus"></i> Thêm đầu sách
                    </button>

                    <div style="margin-top:18px">
                        <label class="form-label">Ghi chú phiếu nhập</label>
                        <textarea name="ghi_chu_nhap"
                                  style="width:100%;min-height:75px;padding:11px 12px;border:1px solid #e5e5e2;border-radius:8px;font:inherit;font-size:13px"
                                  placeholder="Ghi chú thêm..."></textarea>
                    </div>

                    <div style="margin-top:18px;font-weight:800;font-size:17px;color:var(--dark)">
                        Tổng tiền nhập:
                        <span id="totalImport" style="color:var(--orange-dark)">0 đ</span>
                    </div>

                    <button type="submit" class="primary-btn"
                            style="margin-top:16px"
                            onclick="return confirm('Bạn chắc chắn muốn tạo phiếu nhập và cộng số lượng vào kho?')">
                        <i class="fa-solid fa-file-circle-plus"></i>
                        Hoàn tất phiếu nhập
                    </button>
                </form>

                <?php endif; ?>
            </section>

            <!-- LỊCH SỬ NHẬP -->
            <section class="content-card">

                <div class="content-heading">
                    <div>
                        <h2>Lịch sử nhập hàng</h2>
                        <p>Danh sách các phiếu nhập gần đây.</p>
                    </div>
                </div>

                <div class="book-table-wrapper">
                    <table class="book-table sup-table">
                        <thead>
                            <tr>
                                <th class="check-column">STT</th>
                                <th>MÃ PHIẾU</th>
                                <th>NHÀ CUNG CẤP</th>
                                <th>NGÀY NHẬP</th>
                                <th>TỔNG TIỀN</th>
                                <th>TRẠNG THÁI</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php if (empty($phieuNhapList)): ?>
                            <tr>
                                <td colspan="6" class="empty-message">
                                    <i class="fa-solid fa-file-invoice"></i>
                                    <p>Chưa có phiếu nhập nào.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($phieuNhapList as $i => $phieu): ?>
                                <tr>
                                    <td class="check-column"><?= $i + 1 ?></td>
                                    <td><span class="book-code"><?= e($phieu['ma_phieu_nhap']) ?></span></td>
                                    <td><strong><?= e($phieu['ten_nha_cung_cap']) ?></strong></td>
                                    <td>
                                        <?= !empty($phieu['ngay_nhap'])
                                            ? date('d/m/Y H:i', strtotime($phieu['ngay_nhap']))
                                            : (!empty($phieu['ngay_tao']) ? date('d/m/Y H:i', strtotime($phieu['ngay_tao'])) : '—') ?>
                                    </td>
                                    <td class="price-cell"><?= tien($phieu['tong_tien']) ?></td>
                                    <td>
                                        <span class="status-active">
                                            <i class="fa-solid fa-circle"></i>
                                            Hoàn thành
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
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

<script>
const bookOptionsHtml = `
    <option value="">-- Chọn đầu sách --</option>
    <?php foreach ($sachList as $s): ?>
        <option value="<?= (int)$s['id_sach'] ?>">
            <?= e($s['ma_sach'] . ' - ' . $s['ten_sach'] . ' (Tồn: ' . (int)$s['so_luong_ton'] . ')') ?>
        </option>
    <?php endforeach; ?>
`;

function formatMoneyVND(num) {
    return (Number.isFinite(num) ? Math.round(num) : 0)
        .toString()
        .replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' đ';
}

function calcTotalImport() {
    let total = 0;
    document.querySelectorAll('#importRows .import-row').forEach(row => {
        const qty = parseFloat(row.querySelector('.import-qty')?.value || 0);
        const price = parseFloat(row.querySelector('.import-price')?.value || 0);
        if (qty > 0 && price >= 0) {
            total += qty * price;
        }
    });
    const el = document.getElementById('totalImport');
    if (el) el.textContent = formatMoneyVND(total);
}

function addImportRow() {
    const container = document.getElementById('importRows');
    if (!container) return;

    const row = document.createElement('div');
    row.className = 'import-row';
    row.innerHTML = `
        <select name="id_sach[]" required>${bookOptionsHtml}</select>
        <input type="number" name="so_luong[]" class="import-qty" min="1" value="1" required placeholder="Số lượng">
        <input type="number" name="gia_nhap[]" class="import-price" min="0" step="100" value="0" required placeholder="Giá nhập">
        <button type="button" class="remove-row" title="Xóa dòng" onclick="this.parentElement.remove(); calcTotalImport();">
            <i class="fa-solid fa-trash"></i>
        </button>
    `;

    row.querySelector('.import-qty').addEventListener('input', calcTotalImport);
    row.querySelector('.import-price').addEventListener('input', calcTotalImport);
    container.appendChild(row);
    calcTotalImport();
}

if (document.getElementById('importRows')) {
    addImportRow();
}
</script>
</body>
</html>