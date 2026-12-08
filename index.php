
<?php
// Khởi tạo session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Kết nối database
require_once __DIR__ . '/config/database.php';

// Lấy từ khóa tìm kiếm và danh mục
$tuKhoa = trim($_GET['q'] ?? '');
$danhMuc = filter_input(INPUT_GET, 'category', FILTER_VALIDATE_INT);

// Khởi tạo dữ liệu
$sachList = [];
$danhMucList = [];
$loiTruyVan = false;

try {
    // Lấy danh sách danh mục
    $sqlDanhMuc = "
        SELECT id_danh_muc, ten_danh_muc
        FROM danh_muc
        ORDER BY ten_danh_muc ASC
    ";

    $stmtDanhMuc = $conn->query($sqlDanhMuc);
    $danhMucList = $stmtDanhMuc->fetchAll(PDO::FETCH_ASSOC);

    // Lấy danh sách sách đang bán
    $sql = "
        SELECT
            s.id_sach,
            s.ma_sach,
            s.ten_sach,
            s.nha_xuat_ban,
            s.gia_ban,
            s.so_luong_ton,
            s.anh_bia,
            s.id_danh_muc,
            d.ten_danh_muc
        FROM sach s
        LEFT JOIN danh_muc d
            ON s.id_danh_muc = d.id_danh_muc
        WHERE s.trang_thai = 'dang_ban'
    ";

    $params = [];

    // Tìm kiếm sách
    if ($tuKhoa !== '') {
        $sql .= "
            AND (
                s.ten_sach LIKE :tu_khoa
                OR s.ma_sach LIKE :ma_sach
                OR s.nha_xuat_ban LIKE :nxb
            )
        ";

        $params[':tu_khoa'] = "%{$tuKhoa}%";
        $params[':ma_sach'] = "%{$tuKhoa}%";
        $params[':nxb'] = "%{$tuKhoa}%";
    }

    // Lọc theo danh mục
    if ($danhMuc !== false && $danhMuc !== null && $danhMuc > 0) {
        $sql .= " AND s.id_danh_muc = :id_danh_muc";
        $params[':id_danh_muc'] = $danhMuc;
    }

    // Sắp xếp sách mới nhất
    $sql .= " ORDER BY s.ngay_tao DESC, s.id_sach DESC";

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);

    $sachList = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log($e->getMessage());
    $loiTruyVan = true;
}

// Hàm bảo vệ dữ liệu khi hiển thị HTML
function e($value): string {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// Định dạng giá tiền
function dinhDangTien($gia): string {
    return number_format((float)$gia, 0, ',', '.') . 'đ';
}

// Xử lý đường dẫn ảnh bìa
function duongDanAnh($anh): string {
    $anh = trim((string)$anh);

    if ($anh === '') {
        return '';
    }

    // Cho phép ảnh từ URL
    if (preg_match('~^https?://~i', $anh)) {
        return $anh;
    }

    $anh = str_replace('\\', '/', $anh);

    // Không cho phép đường dẫn nguy hiểm
    if (
        str_starts_with($anh, '/') ||
        in_array('..', explode('/', $anh), true)
    ) {
        return '';
    }

    return $anh;
}
?>


<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#f8f4ec">
    <meta name="description" content="BookNest - Không gian dành cho những người yêu sách.">
    <title>BookNest - Không gian tri thức</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">
    <script src="assets/js/space.js" defer></script>
</head>

<body>

<header class="site-header">
    <div class="header-inner">

        <a class="brand" href="index.php">
            <span class="brand-symbol">✦</span>
            <span>BookNest<span class="brand-dot">.</span></span>
        </a>

        <nav class="main-nav">
            <a class="nav-active" href="index.php">Khám phá</a>
            <a href="#danh-muc">Danh mục</a>
            <a href="#sach-moi">Thư viện sách</a>
        </nav>

        <div class="header-right">
            <form class="search-form" method="GET" action="index.php">
                <span class="search-icon">⌕</span>

                <input
                    type="search"
                    name="q"
                    value="<?= e($tuKhoa) ?>"
                    placeholder="Tìm sách, tác giả..."
                    aria-label="Tìm kiếm sách"
                >

                <?php if ($danhMuc): ?>
                    <input type="hidden" name="category" value="<?= (int)$danhMuc ?>">
                <?php endif; ?>

                <button type="submit">Tìm kiếm</button>
            </form>

             <?php if (!empty($_SESSION['khach_hang'])): ?>

                <span class="account-name">
                    Xin chào,
                    <?= e($_SESSION['khach_hang']['ho_ten'] ?? 'Khách hàng') ?>
                </span>
                 <a class="account-link" href="pages/profile.php">
        Tài khoản <span>↗</span>
    </a>

                <a class="account-link" href="logout.php">
                    Đăng xuất <span>↗</span>
                </a>

            <?php else: ?>

                <a class="account-link" href="pages/login.php">
                    Đăng nhập <span>↗</span>
                </a>

                <a class="account-link" href="pages/register.php">
                    Đăng ký <span>↗</span>
                </a>

            <?php endif; ?>
        </div>

    </div>
</header>

<main>

    <!-- HERO -->
    <section class="hero hero-booknest" id="kham-pha">

        <div class="hero-inner">

            <div class="hero-copy">

                <div class="eyebrow">
                    <span class="eyebrow-line"></span>
                    <span>THE ART OF READING</span>
                    <span class="eyebrow-star">✦</span>
                </div>

                <h1>
                    Mỗi cuốn sách
                    <span>mở ra một vũ trụ.</span>
                </h1>

                <p class="hero-description">
                    Có những thế giới không cần vé máy bay để khám phá.
                    Chỉ cần mở một trang sách, bạn đã bắt đầu hành trình
                    đến những chân trời mới.
                </p>

                <div class="hero-actions">
                    <a href="#sach-moi" class="button-primary">
                        Khám phá thư viện <span>→</span>
                    </a>

                    <a href="#danh-muc" class="button-secondary">
                        Khám phá danh mục <span>✧</span>
                    </a>
                </div>

                <div class="hero-note">
                    <span class="note-dot"></span>
                    <span>Một không gian dành riêng cho người yêu sách</span>
                </div>

                <div class="hero-stat">
                    <div>
                        <strong><?= count($sachList) ?>+</strong>
                        <span>Đầu sách hiện có</span>
                    </div>
                    <div class="stat-divider"></div>
                    <div>
                        <strong><?= count($danhMucList) ?>+</strong>
                        <span>Danh mục khám phá</span>
                    </div>
                </div>

            </div>

            <div class="hero-visual">
    <div class="image-frame">
        <div class="image-decoration"></div>

        <img
            src="assets/images/header/trangchu/header-booknest.png"
            alt="Quyển sách mở ra thế giới tri thức"
            class="hero-image"
        >

                    <div class="image-caption">
                        <span class="caption-star">✦</span>
                        <div>
                            <strong>A WORLD BETWEEN PAGES</strong>
                            <small>Discover your next story</small>
                        </div>
                    </div>
                </div>

                <div class="floating-label label-top">
                    <span>✧</span> A little magic in every book
                </div>

                <div class="floating-label label-bottom">
                    READ · DREAM · DISCOVER
                </div>
            </div>

        </div>

        <div class="hero-bottom">
            <span>BOOKNEST — YOUR READING DESTINATION</span>
            <a href="#danh-muc">CUỘN XUỐNG KHÁM PHÁ ↓</a>
        </div>

    </section>

    <!-- DỊCH VỤ -->
    <section class="service-strip">

        <div class="service-item">
            <span class="service-icon">♧</span>
            <div>
                <strong>Giao hàng toàn quốc</strong>
                <p>Nhanh chóng và an toàn</p>
            </div>
        </div>

        <div class="service-item">
            <span class="service-icon">♢</span>
            <div>
                <strong>Thanh toán linh hoạt</strong>
                <p>Nhiều phương thức tiện lợi</p>
            </div>
        </div>

        <div class="service-item">
            <span class="service-icon">▤</span>
            <div>
                <strong>Sách chính hãng</strong>
                <p>Nguồn sách đáng tin cậy</p>
            </div>
        </div>

        <div class="service-item">
            <span class="service-icon">♡</span>
            <div>
                <strong>Luôn đồng hành</strong>
                <p>Hỗ trợ khách hàng tận tâm</p>
            </div>
        </div>

    </section>

    <!-- DANH MỤC -->
    <section class="category-section section-shell" id="danh-muc">

        <div class="section-heading">
            <div>
                <span class="section-kicker">EXPLORE BY CATEGORY</span>
                <h2>Chọn thế giới bạn muốn đến</h2>
                <p>Khám phá những chủ đề thú vị được tuyển chọn dành cho bạn.</p>
            </div>

            <span class="section-number">01 / DANH MỤC</span>
        </div>

        <div class="category-list">

            <a
    class="category-card <?= !$danhMuc ? 'category-selected' : '' ?>"
    href="pages/books.php"
>
    <span class="category-icon">✧</span>
    <span>Tất cả sách</span>
    <span class="category-arrow">↗</span>
</a>

            <?php foreach ($danhMucList as $dm): ?>
                <a
                    class="category-card <?= $danhMuc == $dm['id_danh_muc'] ? 'category-selected' : '' ?>"
                    href="index.php?category=<?= (int)$dm['id_danh_muc'] ?>#sach-moi"
                >
                    <span class="category-icon">◇</span>
                    <span><?= e($dm['ten_danh_muc']) ?></span>
                    <span class="category-arrow">↗</span>
                </a>
            <?php endforeach; ?>

        </div>
    </section>

    <!-- THƯ VIỆN SÁCH -->
    <section class="books-section section-shell" id="sach-moi">

        <div class="section-heading">
            <div>
                <span class="section-kicker">THE BOOK COLLECTION</span>

                <h2>
                    <?= $tuKhoa !== '' ? 'Kết quả tìm kiếm' : 'Những trang sách đang chờ bạn' ?>
                </h2>

                <p>
                    Mỗi cuốn sách là một hành trình.
                    Hãy tìm câu chuyện tiếp theo của bạn.
                </p>
            </div>

            <span class="section-number">
                <?= count($sachList) ?> CUỐN SÁCH
            </span>
        </div>

        <?php if ($loiTruyVan): ?>

            <div class="empty-state">
                <span>⚠</span>
                <h3>Không thể tải thư viện</h3>
                <p>Vui lòng kiểm tra kết nối cơ sở dữ liệu và cấu trúc bảng.</p>
            </div>

        <?php elseif (count($sachList) === 0): ?>

            <div class="empty-state">
                <span>✧</span>
                <h3>Chưa có cuốn sách nào</h3>

                <p>
                    <?php if ($tuKhoa !== ''): ?>
                        Không tìm thấy sách phù hợp với từ khóa
                        “<?= e($tuKhoa) ?>”.
                    <?php else: ?>
                        Hiện chưa có sách đang bán.
                        Khi quản lý thêm sách, chúng sẽ tự động xuất hiện tại đây.
                    <?php endif; ?>
                </p>

                <?php if ($tuKhoa !== '' || $danhMuc): ?>
                    <a href="index.php#sach-moi" class="button-primary">
                        Xem tất cả sách →
                    </a>
                <?php endif; ?>
            </div>

        <?php else: ?>

            <div class="book-grid">

                <?php foreach ($sachList as $sach): ?>
                    <?php
                        $anhBia = duongDanAnh($sach['anh_bia'] ?? '');
                        $conHang = (int)$sach['so_luong_ton'] > 0;
                        $linkSach = 'pages/book-detail.php?id=' . (int)$sach['id_sach'];
                    ?>

                    <article class="book-card">

                        <a href="<?= e($linkSach) ?>" class="book-cover">

                            <?php if ($anhBia !== ''): ?>
                                <img
                                    src="<?= e($anhBia) ?>"
                                    alt="<?= e($sach['ten_sach']) ?>"
                                    loading="lazy"
                                    onerror="this.hidden=true;this.nextElementSibling.hidden=false;"
                                >
                            <?php endif; ?>

                            <div class="cover-placeholder" <?= $anhBia !== '' ? 'hidden' : '' ?>>
                                <span>✧</span>
                                <strong><?= e($sach['ten_sach']) ?></strong>
                                <small>BOOKNEST COLLECTION</small>
                            </div>

                            <span class="cover-overlay">Xem chi tiết ↗</span>
                        </a>

                        <div class="book-info">

                            <span class="book-category">
                                <?= e($sach['ten_danh_muc'] ?: 'Chưa phân loại') ?>
                            </span>

                            <h3>
                                <a href="<?= e($linkSach) ?>">
                                    <?= e($sach['ten_sach']) ?>
                                </a>
                            </h3>

                            <p class="publisher">
                                <?= e($sach['nha_xuat_ban'] ?: 'Đang cập nhật nhà xuất bản') ?>
                            </p>

                            <div class="book-bottom">
                                <strong class="book-price">
                                    <?= dinhDangTien($sach['gia_ban']) ?>
                                </strong>

                                <span class="stock-status <?= !$conHang ? 'out-stock' : '' ?>">
                                    <?= $conHang ? '● Còn hàng' : '● Hết hàng' ?>
                                </span>
                            </div>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

    <!-- BANNER -->
    <section class="reading-banner section-shell">

        <div class="banner-decoration">✦</div>

        <div class="banner-content">
            <span class="section-kicker">A NEW CHAPTER BEGINS</span>
            <h2>Đôi khi, một cuốn sách<br>có thể thay đổi cả thế giới của bạn.</h2>
            <p>Hãy để BookNest đồng hành cùng hành trình khám phá tri thức.</p>
        </div>

        <a href="#sach-moi" class="button-primary">
            Tìm cuốn sách của bạn <span>→</span>
        </a>

    </section>

</main>

<footer class="site-footer">

    <a class="brand footer-brand" href="index.php">
        <span class="brand-symbol">✦</span>
        <span>BookNest<span class="brand-dot">.</span></span>
    </a>

    <p>Nơi mỗi trang sách mở ra một chân trời mới.</p>

    <span class="footer-copy">© <?= date('Y') ?> BOOKNEST. ALL RIGHTS RESERVED.</span>

</footer>

</body>
</html>
