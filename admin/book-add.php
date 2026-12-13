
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

$loi = '';
$thanhCong = false;

// Lấy danh mục đang hoạt động
$stmtDanhMuc = $conn->query(
    "SELECT id_danh_muc, ten_danh_muc
     FROM danh_muc
     WHERE trang_thai = 1
     ORDER BY ten_danh_muc"
);
$danhMucList = $stmtDanhMuc->fetchAll(PDO::FETCH_ASSOC);

// Xử lý thêm sách
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Tạo mã sách tự động
$stmtMa = $conn->query("
    SELECT MAX(id_sach) AS id_lon_nhat
    FROM sach
");

$idLonNhat = (int) $stmtMa->fetchColumn();
$maSach = 'BOOK' . str_pad($idLonNhat + 1, 4, '0', STR_PAD_LEFT);
    $tenSach = trim($_POST['ten_sach'] ?? '');
    $idDanhMuc = $_POST['id_danh_muc'] ?? '';
    $nhaXuatBan = trim($_POST['nha_xuat_ban'] ?? '');
    $namXuatBan = trim($_POST['nam_xuat_ban'] ?? '');
    $isbn = trim($_POST['isbn'] ?? '');
    $moTa = trim($_POST['mo_ta'] ?? '');
    $giaBan = $_POST['gia_ban'] ?? '';
    $soLuongTon = $_POST['so_luong_ton'] ?? '';
    $trangThai = $_POST['trang_thai'] ?? 'dang_ban';

    // Kiểm tra dữ liệu
    if (
        $maSach === '' ||
        $tenSach === '' ||
        $idDanhMuc === '' ||
        $giaBan === '' ||
        $soLuongTon === ''
    ) {
        $loi = 'Vui lòng nhập đầy đủ các thông tin bắt buộc.';
    } elseif (
        !ctype_digit((string)$idDanhMuc) ||
        !is_numeric($giaBan) ||
        (float)$giaBan < 0 ||
        !ctype_digit((string)$soLuongTon)
    ) {
        $loi = 'Danh mục, giá bán hoặc số lượng không hợp lệ.';
    } elseif (
        !in_array($trangThai, ['dang_ban', 'ngung_ban'], true)
    ) {
        $loi = 'Trạng thái sách không hợp lệ.';
    } else {

        // Kiểm tra danh mục tồn tại
        $checkDanhMuc = $conn->prepare(
            "SELECT COUNT(*) FROM danh_muc
             WHERE id_danh_muc = ? AND trang_thai = 1"
        );
        $checkDanhMuc->execute([(int)$idDanhMuc]);

        if (!$checkDanhMuc->fetchColumn()) {
            $loi = 'Danh mục không tồn tại hoặc đã ngừng hoạt động.';
        }

        // Kiểm tra mã sách trùng
        if ($loi === '') {
            $checkMa = $conn->prepare(
                "SELECT COUNT(*) FROM sach WHERE ma_sach = ?"
            );
            $checkMa->execute([$maSach]);

            if ($checkMa->fetchColumn() > 0) {
                $loi = 'Mã sách đã tồn tại. Vui lòng nhập mã khác.';
            }
        }

        // Xử lý ảnh bìa
        $duongDanAnh = null;
        $tepAnhDaTai = false;

        if ($loi === '' && isset($_FILES['anh_bia']) &&
            $_FILES['anh_bia']['error'] !== UPLOAD_ERR_NO_FILE) {

            if ($_FILES['anh_bia']['error'] !== UPLOAD_ERR_OK) {
                $loi = 'Không thể tải ảnh lên. Vui lòng thử lại.';
            } else {
                $tepTam = $_FILES['anh_bia']['tmp_name'];
                $kichThuoc = $_FILES['anh_bia']['size'];

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $loaiAnh = $finfo->file($tepTam);

                $dinhDangAnh = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ];

                if (!isset($dinhDangAnh[$loaiAnh])) {
                    $loi = 'Ảnh phải có định dạng JPG, PNG hoặc WEBP.';
                } elseif ($kichThuoc > 5 * 1024 * 1024) {
                    $loi = 'Ảnh không được vượt quá 5MB.';
                } else {
                    $thuMuc = __DIR__ . '/../assets/images/books/';

                    if (!is_dir($thuMuc) &&
                        !mkdir($thuMuc, 0755, true)) {
                        $loi = 'Không thể tạo thư mục lưu ảnh.';
                    } else {
                        $tenAnh = bin2hex(random_bytes(16)) .
                            '.' . $dinhDangAnh[$loaiAnh];

                        if (move_uploaded_file(
                            $tepTam,
                            $thuMuc . $tenAnh
                        )) {
                            $duongDanAnh = 'assets/images/books/' . $tenAnh;
                            $tepAnhDaTai = true;
                        } else {
                            $loi = 'Không thể lưu ảnh bìa.';
                        }
                    }
                }
            }
        }

        // Lưu sách vào database
        if ($loi === '') {
            try {
                $sql = "INSERT INTO sach (
                            ma_sach,
                            ten_sach,
                            id_danh_muc,
                            nha_xuat_ban,
                            nam_xuat_ban,
                            isbn,
                            mo_ta,
                            gia_ban,
                            so_luong_ton,
                            anh_bia,
                            trang_thai
                        ) VALUES (
                            :ma_sach,
                            :ten_sach,
                            :id_danh_muc,
                            :nha_xuat_ban,
                            :nam_xuat_ban,
                            :isbn,
                            :mo_ta,
                            :gia_ban,
                            :so_luong_ton,
                            :anh_bia,
                            :trang_thai
                        )";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    'ma_sach' => $maSach,
                    'ten_sach' => $tenSach,
                    'id_danh_muc' => (int)$idDanhMuc,
                    'nha_xuat_ban' => $nhaXuatBan !== '' ? $nhaXuatBan : null,
                    'nam_xuat_ban' => $namXuatBan !== '' ? (int)$namXuatBan : null,
                    'isbn' => $isbn !== '' ? $isbn : null,
                    'mo_ta' => $moTa !== '' ? $moTa : null,
                    'gia_ban' => (float)$giaBan,
                    'so_luong_ton' => (int)$soLuongTon,
                    'anh_bia' => $duongDanAnh,
                    'trang_thai' => $trangThai
                ]);

                header('Location: books.php?added=1');
                exit;

            } catch (PDOException $e) {
                if ($tepAnhDaTai && $duongDanAnh) {
                    $duongDanVatLy = __DIR__ . '/../' . $duongDanAnh;
                    if (is_file($duongDanVatLy)) {
                        unlink($duongDanVatLy);
                    }
                }

                error_log($e->getMessage());
                $loi = 'Không thể thêm sách. Hãy kiểm tra lại dữ liệu và cấu trúc database.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thêm sách mới | BookNest</title>
    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .book-form-card {
            max-width: 950px;
            margin: 30px auto;
            padding: 30px;
            background: #fff;
            border: 1px solid #eadcc9;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(80,55,30,.05);
        }

        .book-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .book-field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .book-field.full {
            grid-column: 1 / -1;
        }

        .book-field label {
            font-weight: 600;
            color: #68452e;
        }

        .book-field input,
        .book-field select,
        .book-field textarea {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #e5d8c9;
            border-radius: 8px;
            font: inherit;
        }

        .book-field textarea {
            min-height: 120px;
            resize: vertical;
        }

        .form-buttons {
            display: flex;
            justify-content: flex-end;
            gap: 12px;
            margin-top: 25px;
        }

        .form-buttons a,
        .form-buttons button {
            padding: 12px 20px;
            border: 0;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            cursor: pointer;
        }

        .save-book {
            background: #89532f;
            color: white;
        }

        .cancel-book {
            background: #eee8df;
            color: #68452e;
        }

        .form-error {
            padding: 13px;
            margin-bottom: 20px;
            border-radius: 8px;
            background: #fde8e6;
            color: #a32e27;
        }

        @media(max-width: 650px) {
            .book-form-grid {
                grid-template-columns: 1fr;
            }

            .book-field.full {
                grid-column: auto;
            }

            .book-form-card {
                padding: 18px;
            }
        }
    </style>
</head>

<body>

<div class="admin-container">

    <div class="admin-header">
        <div>
            <h1>Thêm sách mới</h1>
            <p>Nhập thông tin sách vào cửa hàng BookNest</p>
        </div>

        <div class="admin-actions">
            <a href="books.php" class="btn-home">← Quay lại danh sách</a>
            <a href="../index.php" class="btn-home">Về trang chủ</a>
        </div>
    </div>

    <div class="book-form-card">

        <?php if ($loi !== ''): ?>
            <div class="form-error">
                <?= htmlspecialchars($loi, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">

            <div class="book-form-grid">

                <div class="book-field">
                    <label for="ma_sach">Mã sách *</label>
                    <input type="text" id="ma_sach" name="ma_sach"
                           value="<?= htmlspecialchars($_POST['ma_sach'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                           required>
                </div>

                <div class="book-field">
                    <label for="ten_sach">Tên sách *</label>
                    <input type="text" id="ten_sach" name="ten_sach"
                           value="<?= htmlspecialchars($_POST['ten_sach'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                           required>
                </div>

                <div class="book-field">
                    <label for="id_danh_muc">Danh mục *</label>
                    <select id="id_danh_muc" name="id_danh_muc" required>
                        <option value="">-- Chọn danh mục --</option>

                        <?php foreach ($danhMucList as $dm): ?>
                            <option value="<?= (int)$dm['id_danh_muc'] ?>"
                                <?= (($_POST['id_danh_muc'] ?? '') == $dm['id_danh_muc']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($dm['ten_danh_muc'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="book-field">
                    <label for="nha_xuat_ban">Nhà xuất bản</label>
                    <input type="text" id="nha_xuat_ban" name="nha_xuat_ban"
                           value="<?= htmlspecialchars($_POST['nha_xuat_ban'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="book-field">
                    <label for="nam_xuat_ban">Năm xuất bản</label>
                    <input type="number" id="nam_xuat_ban" name="nam_xuat_ban"
                           min="1" max="2100"
                           value="<?= htmlspecialchars($_POST['nam_xuat_ban'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="book-field">
                    <label for="isbn">ISBN</label>
                    <input type="text" id="isbn" name="isbn"
                           value="<?= htmlspecialchars($_POST['isbn'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="book-field">
                    <label for="gia_ban">Giá bán (VNĐ) *</label>
                    <input type="number" id="gia_ban" name="gia_ban"
                           min="0" step="1000"
                           value="<?= htmlspecialchars($_POST['gia_ban'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                           required>
                </div>

                <div class="book-field">
                    <label for="so_luong_ton">Số lượng tồn kho *</label>
                    <input type="number" id="so_luong_ton" name="so_luong_ton"
                           min="0" step="1"
                           value="<?= htmlspecialchars($_POST['so_luong_ton'] ?? '0', ENT_QUOTES, 'UTF-8') ?>"
                           required>
                </div>

                <div class="book-field">
                    <label for="trang_thai">Trạng thái</label>
                    <select id="trang_thai" name="trang_thai">
                        <option value="dang_ban">Đang bán</option>
                        <option value="ngung_ban">Ngừng bán</option>
                    </select>
                </div>

                <div class="book-field">
                    <label for="anh_bia">Ảnh bìa sách</label>
                    <input type="file" id="anh_bia" name="anh_bia"
                           accept=".jpg,.jpeg,.png,.webp">
                </div>

                <div class="book-field full">
                    <label for="mo_ta">Mô tả sách</label>
                    <textarea id="mo_ta" name="mo_ta"><?= htmlspecialchars($_POST['mo_ta'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>

            </div>

            <div class="form-buttons">
                <a href="books.php" class="cancel-book">Hủy</a>
                <button type="submit" class="save-book">Lưu sách</button>
            </div>

        </form>

    </div>

</div>

</body>
</html>
