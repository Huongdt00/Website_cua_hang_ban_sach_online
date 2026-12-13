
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

// Lấy ID sách
$idSach = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idSach || $idSach <= 0) {
    exit('ID sách không hợp lệ.');
}

// Lấy thông tin sách hiện tại
$stmt = $conn->prepare("SELECT * FROM sach WHERE id_sach = ?");
$stmt->execute([$idSach]);
$sach = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$sach) {
    exit('Không tìm thấy sách.');
}

// Lấy danh sách danh mục
$stmtDanhMuc = $conn->query("
    SELECT id_danh_muc, ten_danh_muc
    FROM danh_muc
    WHERE trang_thai = 1
    ORDER BY ten_danh_muc
");
$danhMucList = $stmtDanhMuc->fetchAll(PDO::FETCH_ASSOC);

$loi = '';
$thanhCong = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tenSach = trim($_POST['ten_sach'] ?? '');
    $idDanhMuc = (int)($_POST['id_danh_muc'] ?? 0);
    $nhaXuatBan = trim($_POST['nha_xuat_ban'] ?? '');
    $namXuatBan = trim($_POST['nam_xuat_ban'] ?? '');
    $isbn = trim($_POST['isbn'] ?? '');
    $moTa = trim($_POST['mo_ta'] ?? '');
    $giaBan = $_POST['gia_ban'] ?? '';
    $soLuongTon = $_POST['so_luong_ton'] ?? '';
    $trangThai = $_POST['trang_thai'] ?? '';

    // Giữ ảnh cũ nếu không tải ảnh mới
    $anhBia = $sach['anh_bia'];

    if (
        $tenSach === '' ||
        $idDanhMuc <= 0 ||
        !is_numeric($giaBan) ||
        $giaBan < 0 ||
        filter_var($soLuongTon, FILTER_VALIDATE_INT) === false ||
        $soLuongTon < 0 ||
        !in_array($trangThai, ['dang_ban', 'ngung_ban'], true)
    ) {
        $loi = 'Vui lòng kiểm tra lại các thông tin bắt buộc.';
    } else {
        // Kiểm tra danh mục
        $stmtCheck = $conn->prepare("
            SELECT COUNT(*)
            FROM danh_muc
            WHERE id_danh_muc = ? AND trang_thai = 1
        ");
        $stmtCheck->execute([$idDanhMuc]);

        if (!$stmtCheck->fetchColumn()) {
            $loi = 'Danh mục không hợp lệ hoặc đã ngừng hoạt động.';
        }
    }

    // Xử lý ảnh mới nếu người dùng chọn ảnh
    if ($loi === '' && isset($_FILES['anh_bia']) &&
        $_FILES['anh_bia']['error'] !== UPLOAD_ERR_NO_FILE) {

        if ($_FILES['anh_bia']['error'] !== UPLOAD_ERR_OK) {
            $loi = 'Tải ảnh lên không thành công.';
        } elseif ($_FILES['anh_bia']['size'] > 5 * 1024 * 1024) {
            $loi = 'Ảnh không được vượt quá 5MB.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($_FILES['anh_bia']['tmp_name']);

            $duoiFile = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($duoiFile[$mime])) {
                $loi = 'Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.';
            } else {
                $thuMuc = __DIR__ . '/../assets/images/books/';

                if (!is_dir($thuMuc)) {
                    mkdir($thuMuc, 0777, true);
                }

                $tenFile = 'book_' . bin2hex(random_bytes(8))
                         . '.' . $duoiFile[$mime];

                if (move_uploaded_file(
                    $_FILES['anh_bia']['tmp_name'],
                    $thuMuc . $tenFile
                )) {
                    $anhBia = 'assets/images/books/' . $tenFile;
                } else {
                    $loi = 'Không thể lưu ảnh vào thư mục.';
                }
            }
        }
    }

    // Cập nhật dữ liệu
    if ($loi === '') {
        try {
            $sql = "
                UPDATE sach SET
                    ten_sach = ?,
                    id_danh_muc = ?,
                    nha_xuat_ban = ?,
                    nam_xuat_ban = ?,
                    isbn = ?,
                    mo_ta = ?,
                    gia_ban = ?,
                    so_luong_ton = ?,
                    anh_bia = ?,
                    trang_thai = ?
                WHERE id_sach = ?
            ";

            $stmtUpdate = $conn->prepare($sql);
            $stmtUpdate->execute([
                $tenSach,
                $idDanhMuc,
                $nhaXuatBan !== '' ? $nhaXuatBan : null,
                $namXuatBan !== '' ? $namXuatBan : null,
                $isbn !== '' ? $isbn : null,
                $moTa !== '' ? $moTa : null,
                $giaBan,
                $soLuongTon,
                $anhBia,
                $trangThai,
                $idSach
            ]);

            header('Location: books.php?updated=1');
            exit;
        } catch (PDOException $e) {
            $loi = 'Không thể cập nhật sách. Vui lòng kiểm tra dữ liệu và cấu trúc bảng.';
        }
    }
}

// Giá trị hiển thị lại sau khi gửi biểu mẫu
function giaTri($key, $sach) {
    return htmlspecialchars(
        $_POST[$key] ?? $sach[$key] ?? '',
        ENT_QUOTES,
        'UTF-8'
    );
}

$trangThaiHienTai = $_POST['trang_thai'] ?? $sach['trang_thai'];
$danhMucHienTai = (int)($_POST['id_danh_muc'] ?? $sach['id_danh_muc']);
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sửa thông tin sách - BookNest</title>
    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .edit-container {
            max-width: 900px;
            margin: 35px auto;
            padding: 30px;
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 4px 18px rgba(0,0,0,.07);
        }

        .edit-container h1 {
            color: #49301e;
            margin-bottom: 25px;
        }

        .edit-form {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .form-group.full {
            grid-column: 1 / -1;
        }

        .form-group label {
            font-weight: 600;
            color: #49301e;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            padding: 11px;
            border: 1px solid #ddd;
            border-radius: 7px;
            font: inherit;
        }

        .form-group textarea {
            min-height: 110px;
            resize: vertical;
        }

        .current-image {
            width: 110px;
            height: 140px;
            object-fit: cover;
            border-radius: 7px;
            border: 1px solid #ddd;
        }

        .form-actions {
            grid-column: 1 / -1;
            display: flex;
            gap: 12px;
            margin-top: 10px;
        }

        .btn-save, .btn-cancel {
            padding: 11px 20px;
            border: 0;
            border-radius: 7px;
            text-decoration: none;
            cursor: pointer;
            font-weight: 600;
        }

        .btn-save {
            background: #8b5e34;
            color: white;
        }

        .btn-cancel {
            background: #eee;
            color: #49301e;
        }

        .error-message {
            padding: 12px;
            margin-bottom: 18px;
            color: #a12626;
            background: #ffeded;
            border-radius: 7px;
        }

        @media (max-width: 650px) {
            .edit-form {
                grid-template-columns: 1fr;
            }

            .form-group.full,
            .form-actions {
                grid-column: auto;
            }

            .edit-container {
                margin: 15px;
                padding: 20px;
            }
        }
    </style>
</head>

<body>
<div class="edit-container">
    <h1>Sửa thông tin sách</h1>

    <?php if ($loi !== ''): ?>
        <div class="error-message">
            <?= htmlspecialchars($loi, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" class="edit-form">

        <div class="form-group">
            <label>Mã sách</label>
            <input type="text"
                   value="<?= htmlspecialchars($sach['ma_sach'], ENT_QUOTES, 'UTF-8') ?>"
                   disabled>
        </div>

        <div class="form-group">
            <label>Tên sách *</label>
            <input type="text" name="ten_sach"
                   value="<?= giaTri('ten_sach', $sach) ?>" required>
        </div>

        <div class="form-group">
            <label>Danh mục *</label>
            <select name="id_danh_muc" required>
                <option value="">-- Chọn danh mục --</option>
                <?php foreach ($danhMucList as $dm): ?>
                    <option value="<?= (int)$dm['id_danh_muc'] ?>"
                        <?= $danhMucHienTai === (int)$dm['id_danh_muc'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($dm['ten_danh_muc'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label>Nhà xuất bản</label>
            <input type="text" name="nha_xuat_ban"
                   value="<?= giaTri('nha_xuat_ban', $sach) ?>">
        </div>

        <div class="form-group">
            <label>Năm xuất bản</label>
            <input type="number" name="nam_xuat_ban"
                   value="<?= giaTri('nam_xuat_ban', $sach) ?>">
        </div>

        <div class="form-group">
            <label>ISBN</label>
            <input type="text" name="isbn"
                   value="<?= giaTri('isbn', $sach) ?>">
        </div>

        <div class="form-group">
            <label>Giá bán *</label>
            <input type="number" name="gia_ban" min="0" step="1000"
                   value="<?= giaTri('gia_ban', $sach) ?>" required>
        </div>

        <div class="form-group">
            <label>Số lượng tồn *</label>
            <input type="number" name="so_luong_ton" min="0"
                   value="<?= giaTri('so_luong_ton', $sach) ?>" required>
        </div>

        <div class="form-group">
            <label>Trạng thái</label>
            <select name="trang_thai">
                <option value="dang_ban"
                    <?= $trangThaiHienTai === 'dang_ban' ? 'selected' : '' ?>>
                    Đang bán
                </option>
                <option value="ngung_ban"
                    <?= $trangThaiHienTai === 'ngung_ban' ? 'selected' : '' ?>>
                    Ngừng bán
                </option>
            </select>
        </div>

        <div class="form-group full">
            <label>Mô tả sách</label>
            <textarea name="mo_ta"><?= giaTri('mo_ta', $sach) ?></textarea>
        </div>

        <div class="form-group full">
            <label>Ảnh bìa hiện tại</label>

            <?php if (!empty($sach['anh_bia'])): ?>
                <img class="current-image"
                     src="../<?= htmlspecialchars($sach['anh_bia'], ENT_QUOTES, 'UTF-8') ?>"
                     alt="Ảnh bìa sách">
            <?php else: ?>
                <p>Chưa có ảnh bìa.</p>
            <?php endif; ?>
        </div>

        <div class="form-group full">
            <label>Chọn ảnh bìa mới (nếu muốn thay đổi)</label>
            <input type="file" name="anh_bia"
                   accept=".jpg,.jpeg,.png,.webp">
            <small>Định dạng JPG, PNG, WEBP; tối đa 5MB.</small>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn-save">Lưu thay đổi</button>
            <a href="books.php" class="btn-cancel">Quay lại</a>
        </div>

    </form>
</div>
</body>
</html>
