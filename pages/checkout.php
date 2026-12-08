
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

function e_checkout($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$loi = '';
$thongBao = '';

// Kiểm tra đăng nhập
if (empty($_SESSION['khach_hang']['id_khach_hang'])) {
    header('Location: login.php');
    exit;
}

$idKhachHang = (int) $_SESSION['khach_hang']['id_khach_hang'];

// Lấy thông tin khách hàng
$stmt = $conn->prepare(
    "SELECT ho_ten, email, so_dien_thoai, dia_chi
     FROM khach_hang
     WHERE id_khach_hang = :id"
);
$stmt->execute([':id' => $idKhachHang]);
$khachHang = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$khachHang) {
    die('Không tìm thấy thông tin khách hàng.');
}

// Lấy giỏ hàng của khách
$stmt = $conn->prepare(
    "SELECT id_gio_hang
     FROM gio_hang
     WHERE id_khach_hang = :id
     LIMIT 1"
);
$stmt->execute([':id' => $idKhachHang]);
$gioHangDB = $stmt->fetch(PDO::FETCH_ASSOC);

$idGioHang = $gioHangDB ? (int)$gioHangDB['id_gio_hang'] : 0;

// Lấy sách trong giỏ
$gioHang = [];

if ($idGioHang > 0) {
    $sql = "
        SELECT
            ct.id_sach,
            ct.so_luong,
            s.ten_sach,
            s.gia_ban,
            s.anh_bia,
            s.so_luong_ton
        FROM chi_tiet_gio_hang ct
        INNER JOIN sach s ON ct.id_sach = s.id_sach
        WHERE ct.id_gio_hang = :id
    ";

    $stmt = $conn->prepare($sql);
    $stmt->execute([':id' => $idGioHang]);
    $gioHang = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

if (empty($gioHang)) {
    header('Location: cart.php');
    exit;
}

// Tính tổng tiền
$tongSoLuong = 0;
$tongTien = 0;
// Thông tin tài khoản ngân hàng BookNest
$tenNganHang = 'TPBank';
$soTaiKhoan = '0786931268';
$chuTaiKhoan = 'DANG THIEN HUONG';

// Nội dung chuyển khoản
$noiDungChuyenKhoan = 'BOOKNEST KH' . $idKhachHang;

// Tạo mã QR VietQR
$qrUrl = 'https://img.vietqr.io/image/TPB-'
    . $soTaiKhoan
    . '-compact2.png?'
    . http_build_query([
        'amount' => (int)$tongTien,
        'addInfo' => $noiDungChuyenKhoan,
        'accountName' => $chuTaiKhoan
    ]);
foreach ($gioHang as $item) {
    $tongSoLuong += (int)$item['so_luong'];
    $tongTien += (float)$item['gia_ban'] * (int)$item['so_luong'];
}

// Xử lý đặt hàng
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dat_hang'])) {
    $hoTen = trim($_POST['ho_ten'] ?? '');
    $soDienThoai = trim($_POST['so_dien_thoai'] ?? '');
    $diaChi = trim($_POST['dia_chi'] ?? '');
    $phuongThuc = $_POST['phuong_thuc'] ?? 'tien_mat';
    $ghiChu = trim($_POST['ghi_chu'] ?? '');

    $phuongThucHopLe = ['tien_mat', 'chuyen_khoan', 'vi_dien_tu'];

    if ($hoTen === '' || $soDienThoai === '' || $diaChi === '') {
        $loi = 'Vui lòng nhập đầy đủ thông tin nhận hàng.';
    } elseif (!preg_match('/^[0-9+\s().-]{9,15}$/', $soDienThoai)) {
        $loi = 'Số điện thoại không hợp lệ.';
    } elseif (!in_array($phuongThuc, $phuongThucHopLe, true)) {
        $loi = 'Phương thức thanh toán không hợp lệ.';
    } else {
        try {
            $conn->beginTransaction();

            // Kiểm tra tồn kho lại trước khi đặt hàng
            foreach ($gioHang as $item) {
                if ((int)$item['so_luong'] > (int)$item['so_luong_ton']) {
                    throw new Exception(
                        'Sách "' . $item['ten_sach'] . '" không đủ số lượng tồn kho.'
                    );
                }
            }

            // Tạo mã đơn hàng
            $maDonHang = 'BN' . date('YmdHis') . random_int(100, 999);

            // Tạo đơn hàng
            $stmt = $conn->prepare(
                "INSERT INTO don_hang
                (
                    ma_don_hang,
                    id_khach_hang,
                    dia_chi_nhan,
                    so_dien_thoai_nhan,
                    phuong_thuc_thanh_toan,
                    trang_thai,
                    tong_tien,
                    ghi_chu
                )
                VALUES
                (
                    :ma,
                    :id_khach_hang,
                    :dia_chi,
                    :so_dien_thoai,
                    :phuong_thuc,
                    'cho_xac_nhan',
                    :tong_tien,
                    :ghi_chu
                )"
            );

            $stmt->execute([
                ':ma' => $maDonHang,
                ':id_khach_hang' => $idKhachHang,
                ':dia_chi' => $diaChi,
                ':so_dien_thoai' => $soDienThoai,
                ':phuong_thuc' => $phuongThuc,
                ':tong_tien' => $tongTien,
                ':ghi_chu' => $ghiChu !== '' ? $ghiChu : null
            ]);

            $idDonHang = (int)$conn->lastInsertId();

            // Lưu từng sách vào chi tiết đơn hàng và trừ tồn kho
            $insertDetail = $conn->prepare(
                "INSERT INTO chi_tiet_don_hang
                (id_don_hang, id_sach, ten_sach_luc_dat, so_luong, don_gia)
                VALUES
                (:id_don_hang, :id_sach, :ten_sach, :so_luong, :don_gia)"
            );

            $updateStock = $conn->prepare(
                "UPDATE sach
                 SET so_luong_ton = so_luong_ton - :so_luong
                 WHERE id_sach = :id_sach
                   AND so_luong_ton >= :so_luong"
            );

            foreach ($gioHang as $item) {
                $insertDetail->execute([
                    ':id_don_hang' => $idDonHang,
                    ':id_sach' => $item['id_sach'],
                    ':ten_sach' => $item['ten_sach'],
                    ':so_luong' => $item['so_luong'],
                    ':don_gia' => $item['gia_ban']
                ]);

                $updateStock->execute([
                    ':so_luong' => $item['so_luong'],
                    ':id_sach' => $item['id_sach']
                ]);

                if ($updateStock->rowCount() !== 1) {
                    throw new Exception('Tồn kho đã thay đổi. Vui lòng thử lại.');
                }
            }

            // Xóa các sản phẩm khỏi giỏ sau khi đặt thành công
            $stmt = $conn->prepare(
                "DELETE FROM chi_tiet_gio_hang
                 WHERE id_gio_hang = :id"
            );
            $stmt->execute([':id' => $idGioHang]);

            $conn->commit();

            $_SESSION['ma_don_hang_vua_dat'] = $maDonHang;

// Lưu thông tin thanh toán để hiển thị ở trang thành công
$_SESSION['thanh_toan'] = [
    'phuong_thuc' => $phuongThuc,
    'tong_tien' => $tongTien,
    'ma_don_hang' => $maDonHang
];

header('Location: order-success.php');
exit;

        } catch (Throwable $ex) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            error_log($ex->getMessage());
            $loi = $ex->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thanh toán | BookNest</title>

    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/checkout.css">
</head>
<body>

<?php require_once __DIR__ . '/../includes/header.php'; ?>

<main class="checkout-page">
    <div class="checkout-container">

        <div class="checkout-heading">
            <span>BOOKNEST CHECKOUT</span>
            <h1>Thanh toán đơn hàng</h1>
            <p>Hoàn tất thông tin để những cuốn sách sớm đến tay bạn.</p>
        </div>

        <?php if ($loi): ?>
            <div class="checkout-alert">
                <?= e_checkout($loi) ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="checkout-layout">

            <section class="checkout-form">

                <h2>Thông tin nhận hàng</h2>

                <label for="ho_ten">Họ và tên người nhận</label>
                <input
                    type="text"
                    id="ho_ten"
                    name="ho_ten"
                    maxlength="100"
                    value="<?= e_checkout($_POST['ho_ten'] ?? $khachHang['ho_ten']) ?>"
                    required
                >

                <label for="so_dien_thoai">Số điện thoại</label>
                <input
                    type="tel"
                    id="so_dien_thoai"
                    name="so_dien_thoai"
                    maxlength="15"
                    value="<?= e_checkout($_POST['so_dien_thoai'] ?? $khachHang['so_dien_thoai']) ?>"
                    required
                >

                <label for="dia_chi">Địa chỉ nhận hàng</label>
                <textarea
                    id="dia_chi"
                    name="dia_chi"
                    rows="3"
                    maxlength="255"
                    required
                ><?= e_checkout($_POST['dia_chi'] ?? $khachHang['dia_chi']) ?></textarea>

                <h2>Phương thức thanh toán</h2>

                <label class="payment-option">
                    <input type="radio" name="phuong_thuc"
                           value="tien_mat"
                        <?= ($_POST['phuong_thuc'] ?? 'tien_mat') === 'tien_mat' ? 'checked' : '' ?>>
                    Thanh toán khi nhận hàng (COD)
                </label>

                <div class="bank-transfer-box" id="bankTransferBox"
     style="display: none;">

    <h3>Thông tin chuyển khoản</h3>

    <div class="bank-transfer-content">

        <div class="bank-info">
            <p><strong>Ngân hàng:</strong> TPBank</p>
            <p><strong>Số tài khoản:</strong> 0786931268</p>
            <p><strong>Chủ tài khoản:</strong> ĐẶNG THIÊN HƯƠNG</p>

            <p>
                <strong>Số tiền:</strong>
                <span class="bank-amount">
                    <?= number_format($tongTien, 0, ',', '.') ?> đ
                </span>
            </p>

            <p><strong>Nội dung chuyển khoản:</strong></p>

            <div class="transfer-content">
                <span id="transferText">
                    <?= e_checkout($noiDungChuyenKhoan) ?>
                </span>

                <button type="button" onclick="copyTransferContent()">
                    Sao chép
                </button>
            </div>
        </div>

        <div class="bank-qr">
            <img src="<?= e_checkout($qrUrl) ?>"
                 alt="Mã QR thanh toán BookNest">

            <p>Quét mã QR bằng ứng dụng ngân hàng</p>
        </div>

    </div>

    <p class="bank-warning">
        Vui lòng chuyển khoản đúng số tiền và nội dung ở trên.
        Đơn hàng chỉ được xác nhận thanh toán sau khi BookNest kiểm tra giao dịch.
    </p>

</div>

                <label class="payment-option">
                    <input type="radio" name="phuong_thuc"
                           value="chuyen_khoan"
                        <?= ($_POST['phuong_thuc'] ?? '') === 'chuyen_khoan' ? 'checked' : '' ?>>
                    Chuyển khoản ngân hàng
                </label>

                <label class="payment-option">
                    <input type="radio" name="phuong_thuc"
                           value="vi_dien_tu"
                        <?= ($_POST['phuong_thuc'] ?? '') === 'vi_dien_tu' ? 'checked' : '' ?>>
                    Ví điện tử
                </label>

                <label for="ghi_chu">Ghi chú đơn hàng</label>
                <textarea
                    id="ghi_chu"
                    name="ghi_chu"
                    rows="3"
                    placeholder="Ghi chú thêm nếu có..."
                ><?= e_checkout($_POST['ghi_chu'] ?? '') ?></textarea>

            </section>

            <aside class="checkout-summary">

                <h2>Đơn hàng của bạn</h2>

                <?php foreach ($gioHang as $item): ?>
                    <div class="checkout-product">
                        <div>
                            <strong><?= e_checkout($item['ten_sach']) ?></strong>
                            <small>Số lượng: <?= (int)$item['so_luong'] ?></small>
                        </div>
                        <strong>
                            <?= number_format(
                                (float)$item['gia_ban'] * (int)$item['so_luong'],
                                0, ',', '.'
                            ) ?> đ
                        </strong>
                    </div>
                <?php endforeach; ?>

                <div class="checkout-total-row">
                    <span>Tổng số lượng</span>
                    <strong><?= $tongSoLuong ?></strong>
                </div>

                <div class="checkout-total-row final-total">
                    <span>Tổng thanh toán</span>
                    <strong><?= number_format($tongTien, 0, ',', '.') ?> đ</strong>
                </div>

                <button type="submit" name="dat_hang" class="place-order-button">
                    Xác nhận đặt hàng ↗
                </button>

                <a href="cart.php" class="back-cart">← Quay lại giỏ hàng</a>

            </aside>

        </form>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>


<script>
const paymentRadios = document.querySelectorAll(
    'input[name="phuong_thuc"]'
);

const bankTransferBox = document.getElementById('bankTransferBox');

function toggleBankTransfer() {
    const selected = document.querySelector(
        'input[name="phuong_thuc"]:checked'
    );

    bankTransferBox.style.display =
        selected && selected.value === 'chuyen_khoan'
            ? 'block'
            : 'none';
}

paymentRadios.forEach(radio => {
    radio.addEventListener('change', toggleBankTransfer);
});

// Hiển thị đúng trạng thái khi tải lại trang
toggleBankTransfer();

function copyTransferContent() {
    const content = document.getElementById('transferText').innerText;

    navigator.clipboard.writeText(content).then(() => {
        alert('Đã sao chép nội dung chuyển khoản!');
    });
}
</script>
</body>
</html>
