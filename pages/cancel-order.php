
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

if (empty($_SESSION['khach_hang']['id_khach_hang'])) {
    header('Location: login.php');
    exit;
}

$idKhachHang = (int) $_SESSION['khach_hang']['id_khach_hang'];
$idDonHang = filter_input(INPUT_POST, 'id_don_hang', FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$idDonHang) {
    header('Location: profile.php');
    exit;
}

try {
    $conn->beginTransaction();

    // Khóa đơn hàng để tránh hủy đồng thời nhiều lần
    $stmt = $conn->prepare(
        "SELECT id_don_hang, trang_thai
         FROM don_hang
         WHERE id_don_hang = :id
           AND id_khach_hang = :khach
         FOR UPDATE"
    );

    $stmt->execute([
        ':id' => $idDonHang,
        ':khach' => $idKhachHang
    ]);

    $donHang = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$donHang) {
        throw new Exception('Không tìm thấy đơn hàng.');
    }

    if ($donHang['trang_thai'] !== 'cho_xac_nhan') {
        throw new Exception('Đơn hàng này không thể hủy.');
    }

    // Lấy chi tiết đơn hàng
    $stmt = $conn->prepare(
        "SELECT id_sach, so_luong
         FROM chi_tiet_don_hang
         WHERE id_don_hang = :id"
    );

    $stmt->execute([':id' => $idDonHang]);
    $chiTiet = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$chiTiet) {
        throw new Exception('Không tìm thấy sản phẩm trong đơn hàng.');
    }

    // Hoàn lại số lượng sách vào kho
    $hoanKho = $conn->prepare(
        "UPDATE sach
         SET so_luong_ton = so_luong_ton + :so_luong
         WHERE id_sach = :id_sach"
    );

    foreach ($chiTiet as $item) {
        $hoanKho->execute([
            ':so_luong' => (int)$item['so_luong'],
            ':id_sach' => (int)$item['id_sach']
        ]);

        if ($hoanKho->rowCount() !== 1) {
            throw new Exception('Không thể hoàn lại tồn kho.');
        }
    }

    // Cập nhật trạng thái đơn hàng
    $stmt = $conn->prepare(
        "UPDATE don_hang
         SET trang_thai = 'da_huy'
         WHERE id_don_hang = :id
           AND id_khach_hang = :khach
           AND trang_thai = 'cho_xac_nhan'"
    );

    $stmt->execute([
        ':id' => $idDonHang,
        ':khach' => $idKhachHang
    ]);

    if ($stmt->rowCount() !== 1) {
        throw new Exception('Không thể cập nhật trạng thái đơn hàng.');
    }

    $conn->commit();

    $_SESSION['thong_bao_don_hang'] = 'Hủy đơn hàng thành công!';

} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log($e->getMessage());
    $_SESSION['thong_bao_don_hang'] = $e->getMessage();
}

header('Location: profile.php');
exit;
