
<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// Kiểm tra đăng nhập
if (empty($_SESSION['khach_hang']['id_khach_hang'])) {
    header('Location: login.php');
    exit;
}

// Lấy ID khách hàng
$idKhachHang = (int) $_SESSION['khach_hang']['id_khach_hang'];

// Lấy ID đơn hàng từ URL
$idDonHang = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idDonHang || $idDonHang <= 0) {
    exit('Mã đơn hàng không hợp lệ.');
}

// Lấy thông tin đơn hàng và kiểm tra quyền sở hữu
$sql = "SELECT *
        FROM don_hang
        WHERE id_don_hang = ?
        AND id_khach_hang = ?";

$stmt = $conn->prepare($sql);
$stmt->execute([$idDonHang, $idKhachHang]);

$donHang = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$donHang) {
    exit('Không tìm thấy đơn hàng hoặc bạn không có quyền xem đơn hàng này.');
}


// Lấy thông tin đơn hàng, đồng thời kiểm tra quyền sở hữu
$sql = "SELECT *
        FROM don_hang
        WHERE id_don_hang = ?
        AND id_khach_hang = ?";

$stmt = $conn->prepare($sql);
$stmt->execute([
    $idDonHang,
    $idKhachHang
]);

$donHang = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$donHang) {
    exit('Không tìm thấy đơn hàng hoặc bạn không có quyền xem đơn hàng này.');
}

// Lấy danh sách sách trong đơn hàng
$sqlChiTiet = "SELECT
                    ct.id_sach,
                    ct.ten_sach_luc_dat,
                    ct.so_luong,
                    ct.don_gia
               FROM chi_tiet_don_hang ct
               WHERE ct.id_don_hang = ?";

$stmtChiTiet = $conn->prepare($sqlChiTiet);
$stmtChiTiet->execute([$idDonHang]);

$chiTietDonHang = $stmtChiTiet;
function hienThiTien($tien) {
    return number_format((float)$tien, 0, ',', '.') . ' đ';
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chi tiết đơn hàng | BookNest</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #faf7f1;
            color: #3d2b1f;
            margin: 0;
            padding: 30px 15px;
        }

        .order-detail {
            max-width: 900px;
            margin: auto;
            background: white;
            padding: 30px;
            border-radius: 16px;
            border: 1px solid #ead8c5;
        }

        h1 {
            color: #8b542e;
            margin-top: 0;
        }

        .order-info {
            line-height: 1.9;
            margin-bottom: 25px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        th, td {
            padding: 13px 10px;
            border-bottom: 1px solid #eadfd3;
            text-align: left;
        }

        th {
            background: #faf3e9;
        }

        .total {
            text-align: right;
            font-size: 20px;
            font-weight: bold;
            margin-top: 25px;
        }

        .back-button {
            display: inline-block;
            margin-top: 25px;
            padding: 12px 20px;
            background: #8b542e;
            color: white;
            text-decoration: none;
            border-radius: 8px;
        }

        .status {
            color: #a45c20;
            font-weight: bold;
        }
    </style>
</head>

<body>

<div class="order-detail">

    <h1>Chi tiết đơn hàng</h1>

    <div class="order-info">
        <p>
            <strong>Mã đơn hàng:</strong>
            <?= htmlspecialchars($donHang['ma_don_hang'] ?? '') ?>
        </p>

        <p>
            <strong>Ngày đặt:</strong>
            <?= htmlspecialchars($donHang['ngay_dat'] ?? 'Chưa có thông tin') ?>
        </p>

        <p>
            <strong>Trạng thái:</strong>
            <span class="status">
                <?= htmlspecialchars($donHang['trang_thai'] ?? '') ?>
            </span>
        </p>

        <p>
            <strong>Người nhận:</strong>
            <?= htmlspecialchars($donHang['ten_nguoi_nhan'] ?? 'Chưa có thông tin') ?>
        </p>

        <p>
            <strong>Số điện thoại:</strong>
            <?= htmlspecialchars($donHang['so_dien_thoai_nhan'] ?? '') ?>
        </p>

        <p>
            <strong>Địa chỉ nhận:</strong>
            <?= htmlspecialchars($donHang['dia_chi_nhan'] ?? '') ?>
        </p>

        <p>
            <strong>Thanh toán:</strong>
            <?= htmlspecialchars($donHang['phuong_thuc_thanh_toan'] ?? '') ?>
        </p>
    </div>

    <h2>Sản phẩm đã đặt</h2>

    <table>
        <thead>
            <tr>
                <th>Tên sách</th>
                <th>Số lượng</th>
                <th>Đơn giá</th>
                <th>Thành tiền</th>
            </tr>
        </thead>

        <tbody>
    <?php while ($sach = $chiTietDonHang->fetch(PDO::FETCH_ASSOC)): ?>
        <tr>
            <td>
                <?= htmlspecialchars($sach['ten_sach_luc_dat']) ?>
            </td>

            <td><?= (int)$sach['so_luong'] ?></td>

            <td><?= hienThiTien($sach['don_gia']) ?></td>

            <td>
                <?= hienThiTien(
                    $sach['so_luong'] * $sach['don_gia']
                ) ?>
            </td>
        </tr>
    <?php endwhile; ?>
</tbody>
    </table>

    <div class="total">
        Tổng tiền:
        <?= hienThiTien($donHang['tong_tien']) ?>
    </div>

    <a href="profile.php#order-history" class="back-button">
        Quay lại đơn hàng
    </a>

</div>

</body>
</html>
