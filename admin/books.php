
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
    exit('Bạn không có quyền truy cập trang quản lý.');
}

$tuKhoa = trim($_GET['q'] ?? '');
$trangThai = $_GET['trang_thai'] ?? '';

$sql = "SELECT s.*, d.ten_danh_muc
        FROM sach s
        LEFT JOIN danh_muc d
        ON s.id_danh_muc = d.id_danh_muc
        WHERE 1 = 1";

$params = [];

if ($tuKhoa !== '') {
    $sql .= " AND (s.ten_sach LIKE ? OR s.ma_sach LIKE ?)";
    $params[] = "%$tuKhoa%";
    $params[] = "%$tuKhoa%";
}

if (in_array($trangThai, ['dang_ban', 'ngung_ban'], true)) {
    $sql .= " AND s.trang_thai = ?";
    $params[] = $trangThai;
}

$sql .= " ORDER BY s.id_sach DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$danhSachSach = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý sách | BookNest</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body>

<div class="admin-container">

    <div class="admin-header">
        <div>
            <h1>Quản lý sách</h1>
            <p>Quản lý danh sách sách trong cửa hàng BookNest</p>
        </div>

        <a href="book-add.php" class="btn-add">
            + Thêm sách mới
        </a>
    </div>

    <form method="GET" class="filter-form">
        <input
            type="text"
            name="q"
            placeholder="Tìm theo tên sách hoặc mã sách..."
            value="<?= htmlspecialchars($tuKhoa) ?>"
        >

        <select name="trang_thai">
            <option value="">Tất cả trạng thái</option>
            <option value="dang_ban"
                <?= $trangThai === 'dang_ban' ? 'selected' : '' ?>>
                Đang bán
            </option>
            <option value="ngung_ban"
                <?= $trangThai === 'ngung_ban' ? 'selected' : '' ?>>
                Ngừng bán
            </option>
        </select>

        <button type="submit" class="btn-search">Tìm kiếm</button>
        <a href="books.php" class="btn-reset">Làm mới</a>
    </form>

    <div class="book-table-wrapper">
        <table class="book-table">
            <thead>
                <tr>
                    <th>Ảnh bìa</th>
                    <th>Mã sách</th>
                    <th>Tên sách</th>
                    <th>Danh mục</th>
                    <th>Giá bán</th>
                    <th>Tồn kho</th>
                    <th>Trạng thái</th>
                    <th>Thao tác</th>
                </tr>
            </thead>

            <tbody>
            <?php if (count($danhSachSach) > 0): ?>

                <?php foreach ($danhSachSach as $sach): ?>
                    <tr>
                        <td>
                            <?php if (!empty($sach['anh_bia'])): ?>
                                <img
                                    src="../<?= htmlspecialchars($sach['anh_bia']) ?>"
                                    class="book-cover"
                                    alt="Ảnh bìa sách"
                                >
                            <?php else: ?>
                                <span class="no-image">Chưa có ảnh</span>
                            <?php endif; ?>
                        </td>

                        <td><?= htmlspecialchars($sach['ma_sach']) ?></td>

                        <td><?= htmlspecialchars($sach['ten_sach']) ?></td>

                        <td>
                            <?= htmlspecialchars($sach['ten_danh_muc'] ?? 'Chưa phân loại') ?>
                        </td>

                        <td>
                            <?= number_format($sach['gia_ban'], 0, ',', '.') ?> đ
                        </td>

                        <td><?= (int)$sach['so_luong_ton'] ?></td>

                        <td>
                            <span class="status <?= $sach['trang_thai'] ?>">
                                <?= $sach['trang_thai'] === 'dang_ban'
                                    ? 'Đang bán'
                                    : 'Ngừng bán' ?>
                            </span>
                        </td>

                        <td class="action-buttons">
                            <a href="book-edit.php?id=<?= (int)$sach['id_sach'] ?>"
                               class="btn-edit">
                                Sửa
                            </a>

                            <a href="book-delete.php?id=<?= (int)$sach['id_sach'] ?>"
                               class="btn-delete"
                               onclick="return confirm('Bạn có chắc chắn muốn xóa sách này?')">
                                Xóa
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>

            <?php else: ?>
                <tr>
                    <td colspan="8" class="empty-message">
                        Không tìm thấy sách nào.
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <p class="total-books">
        Tổng số sách: <strong><?= count($danhSachSach) ?></strong>
    </p>

</div>

</body>
</html>
