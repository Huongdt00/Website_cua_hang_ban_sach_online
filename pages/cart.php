<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

function e_cart($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$thongBao = '';
$loi = '';

if (empty($_SESSION['khach_hang']['id_khach_hang'])) {
    header('Location: login.php');
    exit;
}

$idKhachHang = (int)$_SESSION['khach_hang']['id_khach_hang'];

// Lấy giỏ hàng của khách hàng
$stmt = $conn->prepare(
    "SELECT id_gio_hang
     FROM gio_hang
     WHERE id_khach_hang = :id
     LIMIT 1"
);
$stmt->execute([':id' => $idKhachHang]);
$gioHangDB = $stmt->fetch(PDO::FETCH_ASSOC);

$idGioHang = $gioHangDB ? (int)$gioHangDB['id_gio_hang'] : 0;

// Xử lý cập nhật hoặc xóa sản phẩm
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $idSach = filter_input(INPUT_POST, 'id_sach', FILTER_VALIDATE_INT);

    if ($idGioHang > 0 && $idSach > 0) {

        // Xóa sách khỏi giỏ
        if ($action === 'remove') {
            $stmt = $conn->prepare(
                "DELETE FROM chi_tiet_gio_hang
                 WHERE id_gio_hang = :id_gio_hang
                   AND id_sach = :id_sach"
            );

            $stmt->execute([
                ':id_gio_hang' => $idGioHang,
                ':id_sach' => $idSach
            ]);

            $_SESSION['thong_bao_cart'] = 'Đã xóa sách khỏi giỏ hàng.';

        // Cập nhật số lượng
        } elseif ($action === 'update') {
            $soLuong = filter_input(INPUT_POST, 'so_luong', FILTER_VALIDATE_INT);

            $stmt = $conn->prepare(
                "SELECT so_luong_ton
                 FROM sach
                 WHERE id_sach = :id"
            );
            $stmt->execute([':id' => $idSach]);
            $sachTonKho = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$soLuong || $soLuong < 1) {
                $_SESSION['thong_bao_cart'] = 'Số lượng không hợp lệ.';

            } elseif (!$sachTonKho || $soLuong > (int)$sachTonKho['so_luong_ton']) {
                $_SESSION['thong_bao_cart'] = 'Số lượng vượt quá tồn kho.';

            } else {
                $stmt = $conn->prepare(
                    "UPDATE chi_tiet_gio_hang
                     SET so_luong = :so_luong
                     WHERE id_gio_hang = :id_gio_hang
                       AND id_sach = :id_sach"
                );

                $stmt->execute([
                    ':so_luong' => $soLuong,
                    ':id_gio_hang' => $idGioHang,
                    ':id_sach' => $idSach
                ]);

                $_SESSION['thong_bao_cart'] = 'Đã cập nhật giỏ hàng.';
            }
        }

        // Cập nhật thời gian giỏ hàng
        $stmt = $conn->prepare(
            "UPDATE gio_hang
             SET ngay_cap_nhat = NOW()
             WHERE id_gio_hang = :id"
        );
        $stmt->execute([':id' => $idGioHang]);
    }

    header('Location: cart.php');
    exit;
}

// Hiển thị thông báo
if (!empty($_SESSION['thong_bao_cart'])) {
    $thongBao = $_SESSION['thong_bao_cart'];
    unset($_SESSION['thong_bao_cart']);
}

// Lấy danh sách sách trong giỏ hàng từ MySQL
$gioHang = [];

if ($idGioHang > 0) {
    $sql = "
        SELECT
            ct.id_sach,
            ct.so_luong,
            s.ten_sach,
            s.gia_ban,
            s.anh_bia
        FROM chi_tiet_gio_hang ct
        INNER JOIN sach s ON ct.id_sach = s.id_sach
        WHERE ct.id_gio_hang = :id
        ORDER BY ct.id_sach DESC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->execute([':id' => $idGioHang]);
    $danhSach = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($danhSach as $item) {
        $gioHang[$item['id_sach']] = $item;
    }
}

// Tính tổng số lượng và tổng tiền
$tongSoLuong = 0;
$tongTien = 0;

foreach ($gioHang as $item) {
    $soLuong = (int)$item['so_luong'];
    $gia = (float)$item['gia_ban'];

    $tongSoLuong += $soLuong;
    $tongTien += $gia * $soLuong;
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Giỏ hàng | BookNest</title>

    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/cart.css">
</head>

<body>

<?php require_once __DIR__ . '/../includes/header.php'; ?>

<main class="cart-page">

    <div class="cart-container">

        <div class="cart-heading">
            <span class="cart-eyebrow">YOUR BOOK COLLECTION</span>
            <h1>Giỏ hàng của bạn</h1>
            <p>Những cuốn sách bạn yêu thích đang chờ được khám phá.</p>
        </div>

        <?php if ($thongBao): ?>
            <div class="cart-alert">
                <?= e_cart($thongBao) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($gioHang)): ?>

            <div class="cart-layout">

                <section class="cart-items">

                    <div class="cart-items-heading">
                        <h2>Sản phẩm trong giỏ</h2>
                        <span><?= $tongSoLuong ?> sản phẩm</span>
                    </div>

                    <?php foreach ($gioHang as $id => $item): ?>

                        <article class="cart-item">

                            <a
                                href="book-detail.php?id=<?= (int)$id ?>"
                                class="cart-book-image"
                            >
                                <?php if (!empty($item['anh_bia'])): ?>
                                    <img
                                        src="../<?= e_cart($item['anh_bia']) ?>"
                                        alt="<?= e_cart($item['ten_sach']) ?>"
                                        onerror="this.style.display='none'; this.nextElementSibling.hidden=false;"
                                    >
                                    <div class="cart-placeholder" hidden>BookNest</div>
                                <?php else: ?>
                                    <div class="cart-placeholder">BookNest</div>
                                <?php endif; ?>
                            </a>

                            <div class="cart-item-info">

                                <span class="cart-item-label">BOOKNEST COLLECTION</span>

                                <h3><?= e_cart($item['ten_sach']) ?></h3>

                                <p class="cart-item-price">
                                    <?= number_format((float)$item['gia_ban'], 0, ',', '.') ?> đ
                                </p>

                                <div class="cart-item-actions">

                                    <form method="POST" class="quantity-form">
                                        <input type="hidden" name="id_sach" value="<?= (int)$id ?>">
                                        <input type="hidden" name="action" value="update">

                                        <label for="qty-<?= (int)$id ?>">Số lượng</label>

                                        <input
                                            type="number"
                                            id="qty-<?= (int)$id ?>"
                                            name="so_luong"
                                            value="<?= (int)$item['so_luong'] ?>"
                                            min="1"
                                            required
                                        >

                                        <button type="submit">Cập nhật</button>
                                    </form>

                                    <form method="POST" class="remove-form">
                                        <input type="hidden" name="id_sach" value="<?= (int)$id ?>">
                                        <input type="hidden" name="action" value="remove">

                                        <button type="submit" class="remove-button">
                                            Xóa sách
                                        </button>
                                    </form>

                                </div>

                            </div>

                            <div class="cart-item-total">
                                <span>Thành tiền</span>
                                <strong>
                                    <?= number_format(
                                        (float)$item['gia_ban'] * (int)$item['so_luong'],
                                        0,
                                        ',',
                                        '.'
                                    ) ?> đ
                                </strong>
                            </div>

                        </article>

                    <?php endforeach; ?>

                    <a href="books.php" class="continue-shopping">
                        ← Tiếp tục mua sắm
                    </a>

                </section>

                <aside class="cart-summary">

                    <span class="cart-eyebrow">ORDER SUMMARY</span>
                    <h2>Tóm tắt đơn hàng</h2>

                    <div class="summary-row">
                        <span>Số lượng sản phẩm</span>
                        <strong><?= $tongSoLuong ?></strong>
                    </div>

                    <div class="summary-row">
                        <span>Tạm tính</span>
                        <strong><?= number_format($tongTien, 0, ',', '.') ?> đ</strong>
                    </div>

                    <div class="summary-row">
                        <span>Phí vận chuyển</span>
                        <strong>Được tính khi đặt hàng</strong>
                    </div>

                    <div class="summary-divider"></div>

                    <div class="summary-total">
                        <span>Tổng tiền</span>
                        <strong><?= number_format($tongTien, 0, ',', '.') ?> đ</strong>
                    </div>

                    <a href="checkout.php" class="checkout-button">
                        Tiến hành đặt hàng ↗
                    </a>

                    <p class="summary-note">
                        ✦ Cảm ơn bạn đã lựa chọn BookNest.
                        Chúc bạn có những trải nghiệm đọc sách tuyệt vời!
                    </p>

                </aside>

            </div>

        <?php else: ?>

            <section class="empty-cart">

                <div class="empty-cart-icon">✦</div>

                <h2>Giỏ hàng đang trống</h2>

                <p>
                    Có vẻ như bạn chưa chọn cuốn sách nào.
                    Hãy khám phá thư viện và tìm cho mình một cuốn sách yêu thích nhé!
                </p>

                <a href="books.php" class="checkout-button">
                    Khám phá sách ngay ↗
                </a>

            </section>

        <?php endif; ?>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
