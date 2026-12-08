
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// Lấy toàn bộ sách
$sql = "SELECT * FROM sach ORDER BY id_sach DESC";
$stmt = $conn->prepare($sql);
$stmt->execute();
$dsSach = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tất cả sách | BookNest</title>

    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/books.css">
</head>

<body>

<?php require_once __DIR__ . '/../includes/header.php'; ?>

<main class="section-shell all-books-page">

    <section class="books-section">

        <div class="section-heading">
            <div>
                <span class="section-kicker">THE BOOK COLLECTION</span>
                <h2>Tất cả sách</h2>
                <p>Khám phá những cuốn sách đang chờ bạn.</p>
            </div>

            <span class="section-number">
                <?= count($dsSach) ?> CUỐN SÁCH
            </span>
        </div>

        <?php if (!empty($dsSach)): ?>

            <div class="book-grid">

                <?php foreach ($dsSach as $sach): ?>

                    <article class="book-card">

                        <a href="book-detail.php?id=<?= (int)$sach['id_sach'] ?>"
                           class="book-cover">

                            <?php if (!empty($sach['anh_bia'])): ?>

                                <img
                                    src="../<?= htmlspecialchars($sach['anh_bia'], ENT_QUOTES, 'UTF-8') ?>"
                                    alt="<?= htmlspecialchars($sach['ten_sach'], ENT_QUOTES, 'UTF-8') ?>"
                                    onerror="this.style.display='none'; this.nextElementSibling.hidden=false;"
                                >

                                <div class="cover-placeholder" hidden>
                                    <span>✦</span>
                                    <strong>BookNest</strong>
                                    <small>THE BOOK COLLECTION</small>
                                </div>

                            <?php else: ?>

                                <div class="cover-placeholder">
                                    <span>✦</span>
                                    <strong>BookNest</strong>
                                    <small>THE BOOK COLLECTION</small>
                                </div>

                            <?php endif; ?>

                            <div class="cover-overlay">Xem chi tiết sách ↗</div>

                        </a>

                        <div class="book-info">

                            <span class="book-category">BOOKNEST COLLECTION</span>

                            <h3>
                                <a href="book-detail.php?id=<?= (int)$sach['id_sach'] ?>">
                                    <?= htmlspecialchars($sach['ten_sach'], ENT_QUOTES, 'UTF-8') ?>
                                </a>
                            </h3>

                            <p class="publisher">
                                <?= htmlspecialchars(
                                    $sach['tac_gia'] ?? 'Chưa cập nhật tác giả',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </p>

                            <div class="book-bottom">

                                <strong class="book-price">
                                    <?= number_format((float)$sach['gia_ban'], 0, ',', '.') ?> đ
                                </strong>

                                <a href="book-detail.php?id=<?= (int)$sach['id_sach'] ?>">
                                    Xem sách ↗
                                </a>

                            </div>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="empty-state">
                <span>✧</span>
                <h3>Thư viện đang chờ những cuốn sách đầu tiên</h3>
                <p>Hiện tại chưa có sách nào. Bạn hãy quay lại sau nhé!</p>
            </div>

        <?php endif; ?>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
