
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// Lấy danh sách danh mục
try {
    $sql = "SELECT * FROM danh_muc ORDER BY id_danh_muc ASC";
    $stmt = $conn->prepare($sql);
    $stmt->execute();

    $danhMucs = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log($e->getMessage());
    $danhMucs = [];
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Danh mục sách | BookNest</title>

    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/categories.css">
</head>

<body>

    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="categories-page">

        <section class="categories-hero">

            <div class="categories-heading">
                <span class="eyebrow">EXPLORE BY CATEGORY</span>

                <h1>Chọn thế giới bạn muốn đến</h1>

                <p>
                    Khám phá những chủ đề thú vị được tuyển chọn dành cho bạn.
                </p>
            </div>

            <div class="category-list">

                <!-- Tất cả sách -->
                <a href="books.php" class="category-card active">

                    <span class="category-icon">✧</span>

                    <span class="category-name">
                        Tất cả sách
                    </span>

                    <span class="category-arrow">↗</span>

                </a>

                <!-- Danh sách danh mục từ database -->
                <?php foreach ($danhMucs as $dm): ?>

                    <a
                        href="books.php?id_danh_muc=<?= (int)$dm['id_danh_muc'] ?>"
                        class="category-card"
                    >

                        <span class="category-icon">◇</span>

                        <span class="category-name">
                            <?= htmlspecialchars(
                                $dm['ten_danh_muc'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </span>

                        <span class="category-arrow">↗</span>

                    </a>

                <?php endforeach; ?>

                <?php if (empty($danhMucs)): ?>
                    <p class="category-empty">
                        Hiện chưa có danh mục sách nào.
                    </p>
                <?php endif; ?>

            </div>

        </section>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
