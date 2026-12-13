
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// KIỂM TRA QUYỀN QUẢN LÝ
if (
    empty($_SESSION['khach_hang']['id_khach_hang']) ||
    ($_SESSION['khach_hang']['vai_tro'] ?? '') !== 'quan_ly'
) {
    header('Location: ../pages/login.php');
    exit;
}

// HÀM HIỂN THỊ AN TOÀN
if (!function_exists('e')) {
    function e($value): string {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

$tenQuanLy = $_SESSION['khach_hang']['ho_ten'] ?? 'Quản lý';

$thongBao = '';
$loi = '';

$tuKhoa = trim($_GET['q'] ?? '');
$cheDo = $_GET['action'] ?? '';
$idSua = (int)($_GET['id'] ?? 0);

// DỮ LIỆU MẶC ĐỊNH
$tacGia = [
    'ten_tac_gia' => '',
    'ngay_sinh' => '',
    'quoc_tich' => '',
    'tieu_su' => ''
];

// ========================================
// XỬ LÝ THÊM / SỬA / XÓA
// ========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $hanhDong = $_POST['hanh_dong'] ?? '';

    // XÓA TÁC GIẢ
    if ($hanhDong === 'xoa') {

        $idXoa = (int)($_POST['id_tac_gia'] ?? 0);

        if ($idXoa > 0) {
            try {
                $stmt = $conn->prepare(
                    "DELETE FROM tac_gia WHERE id_tac_gia = ?"
                );

                $stmt->execute([$idXoa]);

                header('Location: authors.php?success=deleted');
                exit;

            } catch (PDOException $e) {
                $loi = 'Không thể xóa tác giả này. Có thể tác giả đang được liên kết với sách.';
            }
        } else {
            $loi = 'Mã tác giả không hợp lệ.';
        }
    }

    // THÊM / CẬP NHẬT
    elseif ($hanhDong === 'them' || $hanhDong === 'sua') {

        $ten = trim($_POST['ten_tac_gia'] ?? '');
        $ngaySinh = trim($_POST['ngay_sinh'] ?? '');
        $quocTich = trim($_POST['quoc_tich'] ?? '');
        $tieuSu = trim($_POST['tieu_su'] ?? '');

        $id = (int)($_POST['id_tac_gia'] ?? 0);

        if ($ten === '') {
            $loi = 'Vui lòng nhập tên tác giả.';
        } else {

            try {

                if ($hanhDong === 'them') {

                    $sql = "
                        INSERT INTO tac_gia
                        (ten_tac_gia, ngay_sinh, quoc_tich, tieu_su)
                        VALUES (?, ?, ?, ?)
                    ";

                    $stmt = $conn->prepare($sql);

                    $stmt->execute([
                        $ten,
                        $ngaySinh !== '' ? $ngaySinh : null,
                        $quocTich !== '' ? $quocTich : null,
                        $tieuSu !== '' ? $tieuSu : null
                    ]);

                    header('Location: authors.php?success=added');
                    exit;
                }

                if ($hanhDong === 'sua' && $id > 0) {

                    $sql = "
                        UPDATE tac_gia
                        SET ten_tac_gia = ?,
                            ngay_sinh = ?,
                            quoc_tich = ?,
                            tieu_su = ?
                        WHERE id_tac_gia = ?
                    ";

                    $stmt = $conn->prepare($sql);

                    $stmt->execute([
                        $ten,
                        $ngaySinh !== '' ? $ngaySinh : null,
                        $quocTich !== '' ? $quocTich : null,
                        $tieuSu !== '' ? $tieuSu : null,
                        $id
                    ]);

                    header('Location: authors.php?success=updated');
                    exit;
                }

            } catch (PDOException $e) {
                $loi = 'Không thể lưu thông tin tác giả. Vui lòng kiểm tra lại dữ liệu.';
            }
        }

        // GIỮ DỮ LIỆU KHI CÓ LỖI
        $tacGia = [
            'ten_tac_gia' => $ten,
            'ngay_sinh' => $ngaySinh,
            'quoc_tich' => $quocTich,
            'tieu_su' => $tieuSu
        ];

        if ($hanhDong === 'sua') {
            $cheDo = 'edit';
            $idSua = $id;
        } else {
            $cheDo = 'add';
        }
    }
}

// ========================================
// THÔNG BÁO
// ========================================
if (isset($_GET['success'])) {

    $messages = [
        'added' => 'Thêm tác giả thành công!',
        'updated' => 'Cập nhật tác giả thành công!',
        'deleted' => 'Xóa tác giả thành công!'
    ];

    $thongBao = $messages[$_GET['success']] ?? '';
}

// ========================================
// LẤY DỮ LIỆU TÁC GIẢ CẦN SỬA
// ========================================
if (
    $cheDo === 'edit' &&
    $idSua > 0 &&
    $_SERVER['REQUEST_METHOD'] !== 'POST'
) {

    $stmt = $conn->prepare(
        "SELECT * FROM tac_gia WHERE id_tac_gia = ?"
    );

    $stmt->execute([$idSua]);

    $duLieuSua = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($duLieuSua) {
        $tacGia = $duLieuSua;
    } else {
        $cheDo = '';
    }
}

// ========================================
// THỐNG KÊ
// ========================================
$tongTacGia = (int)$conn->query(
    "SELECT COUNT(*) FROM tac_gia"
)->fetchColumn();

$tongSach = (int)$conn->query(
    "SELECT COUNT(DISTINCT id_sach) FROM sach_tac_gia"
)->fetchColumn();

// ========================================
// DANH SÁCH TÁC GIẢ
// ========================================
$sql = "
    SELECT
        tg.*,
        COUNT(DISTINCT stg.id_sach) AS so_sach
    FROM tac_gia tg
    LEFT JOIN sach_tac_gia stg
        ON tg.id_tac_gia = stg.id_tac_gia
";

$params = [];

if ($tuKhoa !== '') {
    $sql .= "
        WHERE tg.ten_tac_gia LIKE ?
        OR tg.quoc_tich LIKE ?
    ";

    $params[] = "%$tuKhoa%";
    $params[] = "%$tuKhoa%";
}

$sql .= "
    GROUP BY tg.id_tac_gia
    ORDER BY tg.id_tac_gia DESC
";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

$danhSachTacGia = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Quản lý tác giả | BookNest</title>

    <link rel="stylesheet" href="../assets/css/admin.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        .author-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin-bottom: 22px;
        }

        .author-stat-card {
            background: #fff;
            border-radius: 15px;
            padding: 22px;
            box-shadow: 0 3px 15px rgba(0,0,0,.025);
        }

        .author-stat-card p {
            margin: 0 0 12px;
            color: #888;
            font-size: 13px;
        }

        .author-stat-card strong {
            font-size: 28px;
            color: #49301e;
        }

        .author-stat-icon {
            float: right;
            width: 42px;
            height: 42px;
            display: grid;
            place-items: center;
            border-radius: 12px;
            background: #fff0dc;
            color: #d78308;
        }

        .author-form-card {
            background: #fffaf3;
            border: 1px solid #f2dfc4;
            border-radius: 13px;
            padding: 23px;
            margin-bottom: 22px;
        }

        .author-form-card h3 {
            margin: 0 0 20px;
            color: #49301e;
        }

        .author-form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        .author-form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .author-form-group.full {
            grid-column: 1 / -1;
        }

        .author-form-group label {
            font-size: 13px;
            font-weight: 700;
            color: #66513d;
        }

        .author-form-group input,
        .author-form-group textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #e5ddd2;
            border-radius: 8px;
            font-family: inherit;
            outline: none;
            background: #fff;
        }

        .author-form-group input:focus,
        .author-form-group textarea:focus {
            border-color: #f39813;
        }

        .author-form-group textarea {
            min-height: 100px;
            resize: vertical;
        }

        .author-form-actions {
            display: flex;
            gap: 10px;
            margin-top: 18px;
        }

        .author-search-form {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .author-search-form input {
            flex: 1;
            min-width: 0;
            height: 43px;
            padding: 0 14px;
            border: 1px solid #e9e9e9;
            border-radius: 9px;
            outline: none;
        }

        .author-search-form input:focus {
            border-color: #f39813;
        }

        .author-table-wrap {
            width: 100%;
            overflow-x: auto;
            border: 1px solid #eee;
            border-radius: 11px;
        }

        .author-table {
            width: 100%;
            min-width: 760px;
            border-collapse: collapse;
        }

        .author-table th,
        .author-table td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #eee;
            font-size: 13px;
        }

        .author-table th {
            background: #fafaf9;
            color: #888;
            font-size: 11px;
            white-space: nowrap;
        }

        .author-table tbody tr:hover {
            background: #fffaf3;
        }

        .author-table tbody tr:last-child td {
            border-bottom: none;
        }

        .author-name {
            color: #49301e;
            font-weight: 700;
        }

        .author-count {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            background: #fff0dc;
            color: #c47b10;
            font-weight: 700;
            white-space: nowrap;
        }

        .author-action-buttons {
            display: flex;
            gap: 7px;
        }

        .author-action-buttons a,
        .author-action-buttons button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
        }

        .author-edit {
            color: #d78308;
            background: #fff2df;
        }

        .author-delete {
            color: #c84b42;
            background: #fff0ef;
        }

        .author-action-form {
            display: inline;
        }

        .author-message {
            padding: 13px 16px;
            border-radius: 9px;
            margin-bottom: 18px;
            font-size: 13px;
        }

        .author-message.success {
            background: #e8f7ed;
            color: #27834b;
        }

        .author-message.error {
            background: #fff0ef;
            color: #b83d35;
        }

        .author-empty {
            text-align: center;
            color: #999;
            padding: 30px !important;
        }

        .author-empty i {
            display: block;
            margin-bottom: 10px;
            font-size: 25px;
        }

        .author-heading-actions {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        @media(max-width: 900px) {
            .author-stats {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media(max-width: 650px) {
            .author-stats {
                grid-template-columns: 1fr;
            }

            .author-form-grid {
                grid-template-columns: 1fr;
            }

            .author-form-group.full {
                grid-column: auto;
            }

            .author-search-form {
                flex-wrap: wrap;
            }

            .author-search-form input {
                flex-basis: 100%;
            }

            .author-heading-actions {
                flex-wrap: wrap;
            }
        }
    </style>
</head>

<body>

<div class="admin-layout">

    <!-- SIDEBAR -->
   <?php include '../includes/sidebar.php'; ?>

    <!-- MAIN CONTENT -->
    <main class="admin-main">

        <!-- TOPBAR -->
        <header class="admin-topbar">

            <div>
                <span class="topbar-greeting">BOOKNEST ADMIN</span>
                <h1>Quản lý tác giả</h1>
                <p>Quản lý thông tin tác giả và các đầu sách liên quan.</p>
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
        <section class="author-stats">

            <div class="author-stat-card">
                <span class="author-stat-icon">
                    <i class="fa-solid fa-pen-nib"></i>
                </span>
                <p>Tổng số tác giả</p>
                <strong><?= number_format($tongTacGia) ?></strong>
            </div>

            <div class="author-stat-card">
                <span class="author-stat-icon">
                    <i class="fa-solid fa-book"></i>
                </span>
                <p>Tổng số sách đã liên kết</p>
                <strong><?= number_format($tongSach) ?></strong>
            </div>

            <div class="author-stat-card">
                <span class="author-stat-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </span>
                <p>Kết quả tìm kiếm</p>
                <strong><?= number_format(count($danhSachTacGia)) ?></strong>
            </div>

        </section>

        <!-- DANH SÁCH TÁC GIẢ -->
        <section class="content-card">

            <div class="content-heading">

                <div>
                    <h2>Danh sách tác giả</h2>
                    <p>Thông tin tác giả trong hệ thống BookNest.</p>
                </div>

                <div class="author-heading-actions">
                    <?php if ($cheDo === 'add' || $cheDo === 'edit'): ?>
                        <a href="authors.php" class="btn-reset">
                            <i class="fa-solid fa-xmark"></i>
                            Đóng biểu mẫu
                        </a>
                    <?php else: ?>
                        <a href="authors.php?action=add" class="btn-add">
                            <i class="fa-solid fa-plus"></i>
                            Thêm tác giả
                        </a>
                    <?php endif; ?>
                </div>

            </div>

            <!-- THÔNG BÁO -->
            <?php if ($thongBao !== ''): ?>
                <div class="author-message success">
                    <i class="fa-solid fa-circle-check"></i>
                    <?= e($thongBao) ?>
                </div>
            <?php endif; ?>

            <?php if ($loi !== ''): ?>
                <div class="author-message error">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <?= e($loi) ?>
                </div>
            <?php endif; ?>

            <!-- FORM THÊM / SỬA -->
            <?php if ($cheDo === 'add' || $cheDo === 'edit'): ?>

                <div class="author-form-card">

                    <h3>
                        <?= $cheDo === 'edit'
                            ? 'Cập nhật thông tin tác giả'
                            : 'Thêm tác giả mới' ?>
                    </h3>

                    <form method="POST" action="authors.php">

                        <input type="hidden"
                               name="hanh_dong"
                               value="<?= $cheDo === 'edit' ? 'sua' : 'them' ?>">

                        <input type="hidden"
                               name="id_tac_gia"
                               value="<?= (int)$idSua ?>">

                        <div class="author-form-grid">

                            <div class="author-form-group full">
                                <label>Tên tác giả *</label>
                                <input type="text"
                                       name="ten_tac_gia"
                                       required
                                       maxlength="150"
                                       placeholder="Nhập tên tác giả"
                                       value="<?= e($tacGia['ten_tac_gia'] ?? '') ?>">
                            </div>

                            <div class="author-form-group">
                                <label>Ngày sinh</label>
                                <input type="date"
                                       name="ngay_sinh"
                                       value="<?= e($tacGia['ngay_sinh'] ?? '') ?>">
                            </div>

                            <div class="author-form-group">
                                <label>Quốc tịch</label>
                                <input type="text"
                                       name="quoc_tich"
                                       maxlength="100"
                                       placeholder="Ví dụ: Việt Nam"
                                       value="<?= e($tacGia['quoc_tich'] ?? '') ?>">
                            </div>

                            <div class="author-form-group full">
                                <label>Tiểu sử</label>
                                <textarea name="tieu_su"
                                          placeholder="Nhập thông tin giới thiệu về tác giả..."><?= e($tacGia['tieu_su'] ?? '') ?></textarea>
                            </div>

                        </div>

                        <div class="author-form-actions">

                            <button type="submit" class="btn-add">
                                <i class="fa-solid fa-floppy-disk"></i>
                                <?= $cheDo === 'edit'
                                    ? 'Lưu thay đổi'
                                    : 'Thêm tác giả' ?>
                            </button>

                            <a href="authors.php" class="btn-reset">
                                Hủy
                            </a>

                        </div>

                    </form>

                </div>

            <?php endif; ?>

            <!-- TÌM KIẾM -->
            <form method="GET"
                  action="authors.php"
                  class="author-search-form filter-form">

                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>

                    <input type="text"
                           name="q"
                           placeholder="Tìm theo tên tác giả hoặc quốc tịch..."
                           value="<?= e($tuKhoa) ?>">
                </div>

                <button type="submit" class="btn-search">
                    Tìm kiếm
                </button>

                <a href="authors.php" class="btn-reset">
                    Làm mới
                </a>

            </form>

            <!-- BẢNG TÁC GIẢ -->
            <div class="author-table-wrap">

                <table class="author-table">

                    <thead>
                        <tr>
                            <th>STT</th>
                            <th>TÊN TÁC GIẢ</th>
                            <th>NGÀY SINH</th>
                            <th>QUỐC TỊCH</th>
                            <th>SỐ SÁCH</th>
                            <th>THAO TÁC</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($danhSachTacGia) > 0): ?>

                        <?php foreach ($danhSachTacGia as $index => $tg): ?>

                            <tr>

                                <td><?= $index + 1 ?></td>

                                <td class="author-name">
                                    <?= e($tg['ten_tac_gia']) ?>
                                </td>

                                <td>
                                    <?= !empty($tg['ngay_sinh'])
                                        ? date('d/m/Y', strtotime($tg['ngay_sinh']))
                                        : 'Chưa cập nhật' ?>
                                </td>

                                <td>
                                    <?= e($tg['quoc_tich'] ?: 'Chưa cập nhật') ?>
                                </td>

                                <td>
                                    <span class="author-count">
                                        <?= (int)$tg['so_sach'] ?> sách
                                    </span>
                                </td>

                                <td>

                                    <div class="author-action-buttons">

                                        <a class="author-edit"
                                           href="authors.php?action=edit&id=<?= (int)$tg['id_tac_gia'] ?>"
                                           title="Sửa tác giả">
                                            <i class="fa-solid fa-pen"></i>
                                        </a>

                                        <form method="POST"
                                              action="authors.php"
                                              class="author-action-form"
                                              onsubmit="return confirm('Bạn có chắc chắn muốn xóa tác giả này?')">

                                            <input type="hidden"
                                                   name="hanh_dong"
                                                   value="xoa">

                                            <input type="hidden"
                                                   name="id_tac_gia"
                                                   value="<?= (int)$tg['id_tac_gia'] ?>">

                                            <button type="submit"
                                                    class="author-delete"
                                                    title="Xóa tác giả">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="author-empty">
                                <i class="fa-solid fa-pen-nib"></i>
                                Không tìm thấy tác giả nào.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <div style="margin-top:15px; color:#999; font-size:12px;">
                Hiển thị <?= count($danhSachTacGia) ?> tác giả.
            </div>

        </section>

        <footer class="admin-footer">
            BOOKNEST ADMIN PANEL · QUẢN LÝ CỬA HÀNG SÁCH
        </footer>

    </main>

</div>

</body>
</html>
