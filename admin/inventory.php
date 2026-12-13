<?php
session_start();

require_once __DIR__ . '/../config/database.php';

// Kiểm tra quyền quản lý
if (
    empty($_SESSION['khach_hang']['id_khach_hang']) ||
    ($_SESSION['khach_hang']['vai_tro'] ?? '') !== 'quan_ly'
) {
    header('Location: ../pages/login.php');
    exit;
}

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$tenQuanLy = $_SESSION['khach_hang']['ho_ten'] ?? 'Quản lý';
$thongBao = '';
$loi = '';

// Xử lý cập nhật kho
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cap_nhat_kho'])) {
    $idSach = filter_input(INPUT_POST, 'id_sach', FILTER_VALIDATE_INT);
    $soLuongMoi = filter_input(INPUT_POST, 'so_luong_ton', FILTER_VALIDATE_INT);

    if (!$idSach || $soLuongMoi === false || $soLuongMoi === null || $soLuongMoi < 0) {
        $loi = 'Thông tin số lượng không hợp lệ. Vui lòng kiểm tra lại.';
    } else {
        try {
            $sql = "UPDATE sach
                    SET so_luong_ton = :so_luong
                    WHERE id_sach = :id_sach";

            $stmt = $conn->prepare($sql);
            $stmt->execute([
                ':so_luong' => $soLuongMoi,
                ':id_sach' => $idSach
            ]);

            if ($stmt->rowCount() > 0) {
                $thongBao = 'Cập nhật số lượng tồn kho thành công!';
            } else {
                $check = $conn->prepare(
                    "SELECT id_sach FROM sach WHERE id_sach = :id"
                );
                $check->execute([':id' => $idSach]);

                if ($check->fetch()) {
                    $thongBao = 'Số lượng tồn kho được giữ nguyên.';
                } else {
                    $loi = 'Không tìm thấy sách cần cập nhật.';
                }
            }
        } catch (PDOException $ex) {
            $loi = 'Không thể cập nhật kho sách. Vui lòng thử lại.';
        }
    }
}

// Từ khóa tìm kiếm
$tuKhoa = trim($_GET['q'] ?? '');
$boLoc = $_GET['filter'] ?? 'tat_ca';

$dieuKien = [];
$thamSo = [];

if ($tuKhoa !== '') {
    $dieuKien[] = "(s.ma_sach LIKE :tu_khoa OR s.ten_sach LIKE :tu_khoa)";
    $thamSo[':tu_khoa'] = '%' . $tuKhoa . '%';
}

if ($boLoc === 'con_hang') {
    $dieuKien[] = 's.so_luong_ton > 10';
} elseif ($boLoc === 'sap_het') {
    $dieuKien[] = 's.so_luong_ton BETWEEN 1 AND 10';
} elseif ($boLoc === 'het_hang') {
    $dieuKien[] = 's.so_luong_ton = 0';
}

$where = count($dieuKien) > 0
    ? 'WHERE ' . implode(' AND ', $dieuKien)
    : '';

try {
    $sqlThongKe = "
        SELECT
            COUNT(*) AS tong_dau_sach,
            COALESCE(SUM(so_luong_ton), 0) AS tong_so_luong,
            COALESCE(SUM(CASE WHEN so_luong_ton = 0 THEN 1 ELSE 0 END), 0) AS het_hang,
            COALESCE(SUM(CASE WHEN so_luong_ton BETWEEN 1 AND 10 THEN 1 ELSE 0 END), 0) AS sap_het
        FROM sach
    ";

    $thongKe = $conn->query($sqlThongKe)->fetch(PDO::FETCH_ASSOC);

    $sqlSach = "
        SELECT
            s.id_sach,
            s.ma_sach,
            s.ten_sach,
            s.gia_ban,
            s.so_luong_ton,
            s.anh_bia,
            s.trang_thai,
            d.ten_danh_muc
        FROM sach s
        LEFT JOIN danh_muc d ON s.id_danh_muc = d.id_danh_muc
        $where
        ORDER BY s.so_luong_ton ASC, s.ten_sach ASC
    ";

    $stmtSach = $conn->prepare($sqlSach);
    $stmtSach->execute($thamSo);
    $sachList = $stmtSach->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    $thongKe = [
        'tong_dau_sach' => 0,
        'tong_so_luong' => 0,
        'het_hang' => 0,
        'sap_het' => 0
    ];
    $sachList = [];
    $loi = 'Không thể tải dữ liệu kho sách. Vui lòng kiểm tra cấu trúc cơ sở dữ liệu.';
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý kho sách - BookNest</title>

    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        .admin-main .admin-content {
            margin-left: 0 !important;
            width: 100% !important;
            min-width: 0;
            padding: 0;
        }

        .inventory-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 22px;
        }

        .inventory-stat {
            min-height: 112px;
            padding: 16px 18px;
            border: 1px solid #ededeb;
            border-radius: 13px;
            background: #fff;
            box-shadow: 0 4px 18px rgba(30, 30, 30, .045);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .inventory-stat .stat-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 6px;
        }

        .inventory-stat .stat-name {
            color: #777;
            font-size: 12px;
            font-weight: 600;
        }

        .inventory-stat .stat-number {
            color: var(--dark);
            font-size: 24px;
            font-weight: 800;
            line-height: 1.2;
        }

        .inventory-stat .stat-icon {
            width: 34px;
            height: 34px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 9px;
            font-size: 14px;
        }

        .inventory-stat .orange {
            background: #fff0dc;
            color: var(--orange-dark);
        }

        .inventory-stat .green {
            background: #e8f6ed;
            color: #26965c;
        }

        .inventory-stat .red {
            background: #fff0ee;
            color: #d9534f;
        }

        .inventory-stat .yellow {
            background: #fff4d9;
            color: #c98a08;
        }

        .inventory-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 19px;
        }

        .inventory-search {
            display: flex;
            align-items: center;
            gap: 10px;
            flex: 1 1 420px;
            min-width: 0;
        }

        .inventory-search .search-box {
            flex: 1 1 220px;
            min-width: 0;
        }

        .inventory-search select {
            height: 42px;
            padding: 0 12px;
            border: 1px solid #e9e9e9;
            border-radius: 8px;
            outline: none;
            background: #fff;
            color: #555;
            font-size: 12px;
        }

        .inventory-search select:focus {
            border-color: var(--orange);
        }

        .inventory-search button {
            height: 42px;
            padding: 0 17px;
            border: none;
            border-radius: 8px;
            background: var(--orange);
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
        }

        .inventory-search button:hover {
            background: var(--orange-dark);
        }

        .inv-table {
            min-width: 820px;
        }

        .stock-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 10.5px;
            font-weight: 700;
            white-space: nowrap;
        }

        .stock-good {
            color: #27834d;
            background: #e9f7ed;
        }

        .stock-low {
            color: #9a6900;
            background: #fff2d4;
        }

        .stock-empty {
            color: #c34d45;
            background: #fff0ee;
        }

        .stock-form {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .stock-form input {
            width: 72px;
            height: 34px;
            padding: 0 8px;
            border: 1px solid #e5e5e2;
            border-radius: 7px;
            text-align: center;
            color: #333;
            font-size: 12px;
            font-weight: 700;
            outline: none;
        }

        .stock-form input:focus {
            border-color: var(--orange);
        }

        .stock-form button {
            width: 34px;
            height: 34px;
            flex-shrink: 0;
            border: none;
            border-radius: 7px;
            background: var(--orange);
            color: #fff;
            font-size: 12px;
            cursor: pointer;
            transition: background .2s;
        }

        .stock-form button:hover {
            background: var(--orange-dark);
        }

        .notice {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 12px 15px;
            border-radius: 10px;
            margin-bottom: 18px;
            font-size: 12.5px;
            font-weight: 600;
        }

        .notice-success {
            color: #267344;
            background: #e9f7ed;
            border: 1px solid #c9ebd4;
        }

        .notice-error {
            color: #ae2929;
            background: #fff0ee;
            border: 1px solid #fad2cd;
        }

        .inventory-note {
            color: #888;
            font-size: 11.5px;
            margin-top: 14px;
            line-height: 1.55;
        }

        .book-name {
            font-weight: 700;
            color: var(--dark);
        }

        @media (max-width: 1100px) {
            .inventory-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 600px) {
            .inventory-stats {
                grid-template-columns: 1fr;
            }

            .inventory-search {
                flex-wrap: wrap;
                flex-basis: 100%;
            }

            .inventory-search .search-box {
                flex-basis: 100%;
            }

            .inventory-search select,
            .inventory-search button {
                flex: 1;
            }
        }
    </style>
</head>

<body>

<div class="admin-layout">

    <!-- SIDEBAR -->
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <!-- MAIN CONTENT -->
    <main class="admin-main">

        <header class="admin-topbar">
            <div>
                <span class="topbar-greeting">BOOKNEST ADMIN</span>
                <h1>Quản lý kho sách</h1>
                <p>Theo dõi và điều chỉnh số lượng sách tồn kho.</p>
            </div>

            <div class="topbar-right">
                <a href="../index.php" class="topbar-home">
                    <i class="fa-solid fa-house"></i>
                    Xem website
                </a>

                <div class="topbar-avatar" title="<?= e($tenQuanLy) ?>">
                    <i class="fa-solid fa-user"></i>
                </div>
            </div>
        </header>

        <div class="admin-content">

            <?php if ($thongBao !== ''): ?>
                <div class="notice notice-success">
                    <i class="fa-solid fa-circle-check"></i>
                    <span><?= e($thongBao) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($loi !== ''): ?>
                <div class="notice notice-error">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <span><?= e($loi) ?></span>
                </div>
            <?php endif; ?>

            <!-- THỐNG KÊ -->
            <section class="inventory-stats">

                <div class="inventory-stat">
                    <div class="stat-head">
                        <span class="stat-name">Tổng đầu sách</span>
                        <span class="stat-icon orange">
                            <i class="fa-solid fa-book"></i>
                        </span>
                    </div>
                    <div class="stat-number">
                        <?= number_format((int)($thongKe['tong_dau_sach'] ?? 0)) ?>
                    </div>
                </div>

                <div class="inventory-stat">
                    <div class="stat-head">
                        <span class="stat-name">Tổng số lượng tồn</span>
                        <span class="stat-icon green">
                            <i class="fa-solid fa-boxes-stacked"></i>
                        </span>
                    </div>
                    <div class="stat-number">
                        <?= number_format((int)($thongKe['tong_so_luong'] ?? 0)) ?>
                    </div>
                </div>

                <div class="inventory-stat">
                    <div class="stat-head">
                        <span class="stat-name">Sách sắp hết</span>
                        <span class="stat-icon yellow">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </span>
                    </div>
                    <div class="stat-number">
                        <?= number_format((int)($thongKe['sap_het'] ?? 0)) ?>
                    </div>
                </div>

                <div class="inventory-stat">
                    <div class="stat-head">
                        <span class="stat-name">Sách đã hết hàng</span>
                        <span class="stat-icon red">
                            <i class="fa-solid fa-circle-xmark"></i>
                        </span>
                    </div>
                    <div class="stat-number">
                        <?= number_format((int)($thongKe['het_hang'] ?? 0)) ?>
                    </div>
                </div>

            </section>

            <!-- DANH SÁCH KHO -->
            <section class="content-card">

                <div class="content-heading">
                    <div>
                        <h2>Danh sách tồn kho</h2>
                        <p>Theo dõi số lượng từng đầu sách.</p>
                    </div>
                </div>

                <!-- TÌM KIẾM VÀ LỌC -->
                <form method="GET" class="inventory-toolbar">

                    <div class="inventory-search">
                        <div class="search-box">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input
                                type="text"
                                name="q"
                                placeholder="Tìm theo mã sách hoặc tên sách..."
                                value="<?= e($tuKhoa) ?>"
                            >
                        </div>

                        <select name="filter">
                            <option value="tat_ca" <?= $boLoc === 'tat_ca' ? 'selected' : '' ?>>
                                Tất cả
                            </option>
                            <option value="con_hang" <?= $boLoc === 'con_hang' ? 'selected' : '' ?>>
                                Còn hàng
                            </option>
                            <option value="sap_het" <?= $boLoc === 'sap_het' ? 'selected' : '' ?>>
                                Sắp hết
                            </option>
                            <option value="het_hang" <?= $boLoc === 'het_hang' ? 'selected' : '' ?>>
                                Hết hàng
                            </option>
                        </select>

                        <button type="submit">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            Tìm
                        </button>
                    </div>

                    <a href="inventory.php" class="btn-reset">
                        <i class="fa-solid fa-rotate-left"></i>
                        Làm mới
                    </a>

                </form>

                <div class="book-table-wrapper">
                    <table class="book-table inv-table">
                        <thead>
                            <tr>
                                <th class="check-column">STT</th>
                                <th>MÃ SÁCH</th>
                                <th>TÊN SÁCH</th>
                                <th>DANH MỤC</th>
                                <th>GIÁ BÁN</th>
                                <th>TỒN KHO</th>
                                <th>TÌNH TRẠNG</th>
                                <th>ĐIỀU CHỈNH KHO</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (count($sachList) > 0): ?>

                            <?php foreach ($sachList as $index => $sach): ?>

                                <?php
                                $tonKho = (int)$sach['so_luong_ton'];

                                if ($tonKho === 0) {
                                    $classTon = 'stock-empty';
                                    $nhanTon = 'Hết hàng';
                                } elseif ($tonKho <= 10) {
                                    $classTon = 'stock-low';
                                    $nhanTon = 'Sắp hết';
                                } else {
                                    $classTon = 'stock-good';
                                    $nhanTon = 'Còn hàng';
                                }
                                ?>

                                <tr>
                                    <td class="check-column"><?= $index + 1 ?></td>

                                    <td><span class="book-code"><?= e($sach['ma_sach']) ?></span></td>

                                    <td>
                                        <span class="book-name">
                                            <?= e($sach['ten_sach']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= e($sach['ten_danh_muc'] ?? 'Chưa phân loại') ?>
                                    </td>

                                    <td class="price-cell">
                                        <?= number_format((float)$sach['gia_ban'], 0, ',', '.') ?> đ
                                    </td>

                                    <td>
                                        <span class="stock-number"><?= number_format($tonKho) ?></span>
                                    </td>

                                    <td>
                                        <span class="stock-badge <?= $classTon ?>">
                                            <?= $nhanTon ?>
                                        </span>
                                    </td>

                                    <td>
                                        <form method="POST" class="stock-form">
                                            <input
                                                type="hidden"
                                                name="id_sach"
                                                value="<?= (int)$sach['id_sach'] ?>"
                                            >

                                            <input
                                                type="number"
                                                name="so_luong_ton"
                                                min="0"
                                                value="<?= $tonKho ?>"
                                                required
                                                aria-label="Số lượng tồn kho mới"
                                            >

                                            <button
                                                type="submit"
                                                name="cap_nhat_kho"
                                                title="Cập nhật số lượng"
                                            >
                                                <i class="fa-solid fa-floppy-disk"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="8" class="empty-message">
                                    <i class="fa-solid fa-box-open"></i>
                                    <p>Không tìm thấy sách phù hợp.</p>
                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>
                    </table>
                </div>

                <p class="inventory-note">
                    <i class="fa-solid fa-circle-info"></i>
                    Sách có tồn kho từ 1 đến 10 cuốn được cảnh báo là sắp hết.
                    Sách có tồn kho bằng 0 được hiển thị là hết hàng.
                </p>

            </section>

        </div>

        <footer class="admin-footer">
            BOOKNEST ADMIN PANEL · QUẢN LÝ CỬA HÀNG SÁCH
        </footer>

    </main>

</div>

</body>
</html>