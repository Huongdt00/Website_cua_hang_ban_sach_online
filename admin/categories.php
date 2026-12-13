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

// Xử lý thêm và sửa danh mục
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hanhDong = $_POST['hanh_dong'] ?? '';

    if ($hanhDong === 'them' || $hanhDong === 'sua') {
        $tenDanhMuc = trim($_POST['ten_danh_muc'] ?? '');
        $moTa = trim($_POST['mo_ta'] ?? '');
        $trangThai = isset($_POST['trang_thai']) ? (int)$_POST['trang_thai'] : 1;
        $idDanhMuc = (int)($_POST['id_danh_muc'] ?? 0);

        if ($tenDanhMuc === '') {
            $loi = 'Vui lòng nhập tên danh mục.';
        } elseif (!in_array($trangThai, [0, 1], true)) {
            $loi = 'Trạng thái danh mục không hợp lệ.';
        } else {
            try {
                if ($hanhDong === 'them') {
                    $sql = "INSERT INTO danh_muc
                            (ten_danh_muc, mo_ta, trang_thai)
                            VALUES (?, ?, ?)";

                    $stmt = $conn->prepare($sql);
                    $stmt->execute([
                        $tenDanhMuc,
                        $moTa,
                        $trangThai
                    ]);

                    header('Location: categories.php?success=add');
                    exit;
                }

                if ($hanhDong === 'sua' && $idDanhMuc > 0) {
                    $sql = "UPDATE danh_muc
                            SET ten_danh_muc = ?,
                                mo_ta = ?,
                                trang_thai = ?
                            WHERE id_danh_muc = ?";

                    $stmt = $conn->prepare($sql);
                    $stmt->execute([
                        $tenDanhMuc,
                        $moTa,
                        $trangThai,
                        $idDanhMuc
                    ]);

                    header('Location: categories.php?success=edit');
                    exit;
                }
            } catch (PDOException $ex) {
                $loi = 'Không thể lưu danh mục. Vui lòng kiểm tra lại dữ liệu.';
            }
        }
    }

    // Xử lý xóa danh mục
    if ($hanhDong === 'xoa') {
        $idDanhMuc = (int)($_POST['id_danh_muc'] ?? 0);

        if ($idDanhMuc > 0) {
            try {
                $stmt = $conn->prepare(
                    "DELETE FROM danh_muc WHERE id_danh_muc = ?"
                );
                $stmt->execute([$idDanhMuc]);

                header('Location: categories.php?success=delete');
                exit;
            } catch (PDOException $ex) {
                $loi = 'Không thể xóa danh mục vì danh mục đang được liên kết với sách. Hãy chuyển hoặc gỡ sách khỏi danh mục trước.';
            }
        }
    }
}

// Thông báo sau khi thực hiện
if (isset($_GET['success'])) {
    switch ($_GET['success']) {
        case 'add':
            $thongBao = 'Thêm danh mục thành công!';
            break;
        case 'edit':
            $thongBao = 'Cập nhật danh mục thành công!';
            break;
        case 'delete':
            $thongBao = 'Xóa danh mục thành công!';
            break;
    }
}

// Tìm kiếm
$tuKhoa = trim($_GET['q'] ?? '');

$sqlDieuKien = '';
$params = [];

if ($tuKhoa !== '') {
    $sqlDieuKien = "WHERE dm.ten_danh_muc LIKE ? OR dm.mo_ta LIKE ?";
    $params = ["%$tuKhoa%", "%$tuKhoa%"];
}

// Thống kê danh mục
$thongKe = [
    'tong_danh_muc'   => 0,
    'dang_hoat_dong'  => 0,
    'ngung_hoat_dong' => 0,
];

$stmtThongKe = $conn->query("
    SELECT
        COUNT(*) AS tong_danh_muc,
        COALESCE(SUM(CASE WHEN trang_thai = 1 THEN 1 ELSE 0 END), 0) AS dang_hoat_dong,
        COALESCE(SUM(CASE WHEN trang_thai = 0 THEN 1 ELSE 0 END), 0) AS ngung_hoat_dong
    FROM danh_muc
");
if ($stmtThongKe) {
    $rowThongKe = $stmtThongKe->fetch(PDO::FETCH_ASSOC);
    if ($rowThongKe) {
        $thongKe = $rowThongKe;
    }
}

// Lấy danh sách danh mục và số lượng sách
$sql = "
    SELECT
        dm.id_danh_muc,
        dm.ten_danh_muc,
        dm.mo_ta,
        dm.trang_thai,
        COUNT(s.id_sach) AS so_sach
    FROM danh_muc dm
    LEFT JOIN sach s ON dm.id_danh_muc = s.id_danh_muc
    $sqlDieuKien
    GROUP BY dm.id_danh_muc, dm.ten_danh_muc, dm.mo_ta, dm.trang_thai
    ORDER BY dm.id_danh_muc DESC
";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$danhMucList = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Lấy thông tin danh mục cần sửa
$action = $_GET['action'] ?? '';
$idSua = (int)($_GET['id'] ?? 0);
$danhMucSua = null;

if ($action === 'edit' && $idSua > 0) {
    $stmt = $conn->prepare(
        "SELECT * FROM danh_muc WHERE id_danh_muc = ?"
    );
    $stmt->execute([$idSua]);
    $danhMucSua = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$danhMucSua) {
        $loi = 'Không tìm thấy danh mục cần chỉnh sửa.';
        $action = '';
    }
}

$laTrangThem = ($action === 'add');
$laTrangSua = ($action === 'edit' && $danhMucSua);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý danh mục | BookNest Admin</title>

    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        /* Chỉnh kích thước & chống tràn cho trang quản lý danh mục */
        .admin-main .admin-content {
            margin-left: 0 !important;
            width: 100% !important;
            min-width: 0;
            padding: 0;
        }

        .cat-stats-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 22px;
        }

        .cat-stat-card {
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

        .cat-stat-card .stat-top {
            margin-bottom: 6px;
        }

        .cat-stat-card strong {
            font-size: 24px;
            font-weight: 800;
            line-height: 1.2;
            color: var(--dark);
        }

        .cat-stat-card small {
            margin-top: 4px;
            font-size: 11px;
            color: #999;
        }

        .category-form-card {
            margin-bottom: 22px;
        }

        .category-form .form-group {
            margin-bottom: 14px;
        }

        .category-form label {
            display: block;
            margin-bottom: 6px;
            font-size: 12px;
            font-weight: 700;
            color: var(--dark);
        }

        .category-form input,
        .category-form textarea,
        .category-form select {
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

        .category-form input:focus,
        .category-form textarea:focus,
        .category-form select:focus {
            border-color: var(--orange);
            box-shadow: 0 0 0 3px rgba(243, 146, 22, .09);
        }

        .category-form textarea {
            min-height: 88px;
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

        .cat-table {
            min-width: 680px;
        }

        .cat-table th,
        .cat-table td {
            padding: 10px 12px;
        }

        .category-name {
            font-weight: 700;
            color: var(--dark);
            white-space: nowrap;
        }

        .category-description {
            max-width: 280px;
            color: #666;
            font-size: 12px;
            line-height: 1.45;
            white-space: normal;
        }

        .category-count {
            font-weight: 700;
            color: var(--orange-dark);
            white-space: nowrap;
        }

        .delete-form {
            display: inline-flex;
            margin: 0;
        }

        .btn-delete-submit {
            border: none;
            cursor: pointer;
        }

        @media (max-width: 900px) {
            .cat-stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 550px) {
            .cat-stats-grid {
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
                <h1>Quản lý danh mục</h1>
                <p>Quản lý các danh mục sách trong cửa hàng.</p>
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
            <section class="cat-stats-grid">
                <div class="cat-stat-card">
                    <div class="stat-top">
                        <span>Tổng danh mục</span>
                        <span class="stat-icon orange">
                            <i class="fa-solid fa-layer-group"></i>
                        </span>
                    </div>
                    <strong><?= (int)$thongKe['tong_danh_muc'] ?></strong>
                    <small>Danh mục trong hệ thống</small>
                </div>

                <div class="cat-stat-card">
                    <div class="stat-top">
                        <span>Đang hoạt động</span>
                        <span class="stat-icon green">
                            <i class="fa-solid fa-circle-check"></i>
                        </span>
                    </div>
                    <strong><?= (int)$thongKe['dang_hoat_dong'] ?></strong>
                    <small>Danh mục đang hiển thị</small>
                </div>

                <div class="cat-stat-card">
                    <div class="stat-top">
                        <span>Ngừng hoạt động</span>
                        <span class="stat-icon purple">
                            <i class="fa-solid fa-circle-pause"></i>
                        </span>
                    </div>
                    <strong><?= (int)$thongKe['ngung_hoat_dong'] ?></strong>
                    <small>Danh mục tạm ẩn</small>
                </div>
            </section>

            <!-- FORM THÊM / SỬA -->
            <?php if ($laTrangThem || $laTrangSua): ?>
                <section class="content-card category-form-card">
                    <div class="content-heading">
                        <div>
                            <h2>
                                <i class="fa-solid fa-<?= $laTrangSua ? 'pen' : 'plus' ?>"></i>
                                <?= $laTrangSua ? 'Chỉnh sửa danh mục' : 'Thêm danh mục mới' ?>
                            </h2>
                            <p><?= $laTrangSua ? 'Cập nhật thông tin danh mục đã chọn.' : 'Tạo danh mục mới để phân loại sách.' ?></p>
                        </div>
                    </div>

                    <form method="POST" action="categories.php" class="category-form">
                        <input type="hidden" name="hanh_dong" value="<?= $laTrangSua ? 'sua' : 'them' ?>">

                        <?php if ($laTrangSua): ?>
                            <input type="hidden" name="id_danh_muc" value="<?= (int)$danhMucSua['id_danh_muc'] ?>">
                        <?php endif; ?>

                        <div class="form-group">
                            <label for="ten_danh_muc">Tên danh mục *</label>
                            <input
                                type="text"
                                id="ten_danh_muc"
                                name="ten_danh_muc"
                                required
                                maxlength="255"
                                placeholder="Nhập tên danh mục"
                                value="<?= e($danhMucSua['ten_danh_muc'] ?? '') ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label for="mo_ta">Mô tả</label>
                            <textarea
                                id="mo_ta"
                                name="mo_ta"
                                placeholder="Nhập mô tả cho danh mục..."
                            ><?= e($danhMucSua['mo_ta'] ?? '') ?></textarea>
                        </div>

                        <div class="form-group">
                            <label for="trang_thai">Trạng thái</label>
                            <select id="trang_thai" name="trang_thai">
                                <option value="1" <?= (int)($danhMucSua['trang_thai'] ?? 1) === 1 ? 'selected' : '' ?>>
                                    Đang hoạt động
                                </option>
                                <option value="0" <?= isset($danhMucSua) && (int)$danhMucSua['trang_thai'] === 0 ? 'selected' : '' ?>>
                                    Ngừng hoạt động
                                </option>
                            </select>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn-save">
                                <i class="fa-solid fa-floppy-disk"></i>
                                <?= $laTrangSua ? 'Lưu thay đổi' : 'Thêm danh mục' ?>
                            </button>

                            <a href="categories.php" class="btn-cancel">
                                Hủy
                            </a>
                        </div>
                    </form>
                </section>
            <?php endif; ?>

            <!-- DANH SÁCH DANH MỤC -->
            <section class="content-card">
                <div class="content-heading">
                    <div>
                        <h2>Danh sách danh mục</h2>
                        <p>Danh sách các danh mục hiện có trong hệ thống.</p>
                    </div>

                    <a href="categories.php?action=add" class="btn-add">
                        <i class="fa-solid fa-plus"></i>
                        Thêm danh mục
                    </a>
                </div>

                <!-- TÌM KIẾM -->
                <form method="GET" action="categories.php" class="filter-form">
                    <div class="search-box">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input
                            type="text"
                            name="q"
                            placeholder="Tìm theo tên hoặc mô tả danh mục..."
                            value="<?= e($tuKhoa) ?>"
                        >
                    </div>

                    <button type="submit" class="btn-search">
                        Tìm kiếm
                    </button>

                    <a href="categories.php" class="btn-reset">
                        Làm mới
                    </a>
                </form>

                <div class="book-table-wrapper">
                    <table class="book-table cat-table">
                        <thead>
                            <tr>
                                <th class="check-column">STT</th>
                                <th>TÊN DANH MỤC</th>
                                <th>MÔ TẢ</th>
                                <th>SỐ LƯỢNG SÁCH</th>
                                <th>TRẠNG THÁI</th>
                                <th>THAO TÁC</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (count($danhMucList) > 0): ?>
                                <?php foreach ($danhMucList as $index => $dm): ?>
                                    <tr>
                                        <td class="check-column"><?= $index + 1 ?></td>

                                        <td class="category-name">
                                            <?= e($dm['ten_danh_muc']) ?>
                                        </td>

                                        <td>
                                            <div class="category-description">
                                                <?= $dm['mo_ta'] !== ''
                                                    ? e($dm['mo_ta'])
                                                    : 'Chưa có mô tả' ?>
                                            </div>
                                        </td>

                                        <td>
                                            <span class="category-count">
                                                <?= (int)$dm['so_sach'] ?> sách
                                            </span>
                                        </td>

                                        <td>
                                            <?php if ((int)$dm['trang_thai'] === 1): ?>
                                                <span class="status status-active">
                                                    <i class="fa-solid fa-circle"></i>
                                                    Đang hoạt động
                                                </span>
                                            <?php else: ?>
                                                <span class="status status-inactive">
                                                    <i class="fa-solid fa-circle"></i>
                                                    Ngừng hoạt động
                                                </span>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <div class="action-buttons">
                                                <a
                                                    href="categories.php?action=edit&id=<?= (int)$dm['id_danh_muc'] ?>"
                                                    class="btn-edit"
                                                    title="Chỉnh sửa"
                                                >
                                                    <i class="fa-solid fa-pen"></i>
                                                </a>

                                                <form
                                                    method="POST"
                                                    action="categories.php"
                                                    class="delete-form"
                                                    onsubmit="return confirm('Bạn có chắc chắn muốn xóa danh mục này không?');"
                                                >
                                                    <input type="hidden" name="hanh_dong" value="xoa">
                                                    <input type="hidden" name="id_danh_muc" value="<?= (int)$dm['id_danh_muc'] ?>">

                                                    <button
                                                        type="submit"
                                                        class="btn-delete btn-delete-submit"
                                                        title="Xóa"
                                                    >
                                                        <i class="fa-solid fa-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="empty-message">
                                        <i class="fa-solid fa-folder-open"></i>
                                        <p>Chưa có danh mục nào.</p>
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