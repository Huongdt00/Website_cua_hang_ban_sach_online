
<?php
$currentPage = basename($_SERVER['PHP_SELF']);
?>

<aside class="sidebar">

    <!-- LOGO -->
    <div class="sidebar-logo">
        <span class="logo-icon">📖</span>
        <span>BOOKNEST<span class="logo-dot">.</span></span>
    </div>

    <!-- MENU QUẢN LÝ -->
    <div class="sidebar-heading">MENU QUẢN LÝ</div>

    <nav class="sidebar-menu">

        <a href="/admin/dashboard.php"
           class="<?= $currentPage == 'dashboard.php' ? 'active' : '' ?>">
            <i>◉</i> Tổng quan
        </a>

        <a href="/admin/books.php"
           class="<?= $currentPage == 'books.php' ? 'active' : '' ?>">
            <i>▤</i> Quản lý sách
        </a>

        <a href="/admin/categories.php"
           class="<?= $currentPage == 'categories.php' ? 'active' : '' ?>">
            <i>▱</i> Quản lý danh mục
        </a>

        <a href="/admin/authors.php"
           class="<?= $currentPage == 'authors.php' ? 'active' : '' ?>">
            <i>✎</i> Quản lý tác giả
        </a>

        <a href="/admin/customers.php"
           class="<?= $currentPage == 'customers.php' ? 'active' : '' ?>">
            <i>♟</i> Quản lý khách hàng
        </a>

        <a href="/admin/orders.php"
           class="<?= $currentPage == 'orders.php' ? 'active' : '' ?>">
            <i>▤</i> Đơn hàng & thanh toán
        </a>

        <a href="/admin/inventory.php"
           class="<?= $currentPage == 'inventory.php' ? 'active' : '' ?>">
            <i>▦</i> Quản lý kho sách
        </a>

        <a href="/admin/suppliers.php"
           class="<?= $currentPage == 'suppliers.php' ? 'active' : '' ?>">
            <i>🚚</i> Nhập hàng & nhà cung cấp
        </a>

    </nav>

    <!-- HỆ THỐNG -->
    <div class="sidebar-heading">HỆ THỐNG</div>

    <nav class="sidebar-menu">
        <a href="/admin/reports.php"
           class="<?= $currentPage == 'reports.php' ? 'active' : '' ?>">
            <i>▥</i> Báo cáo thống kê
        </a>
    </nav>

    <!-- TÀI KHOẢN -->
    <div class="sidebar-bottom">

        <div class="admin-info">
            <div class="admin-avatar">👤</div>
            <div>
                <strong>Đặng Thiên Hương</strong>
                <small>Quản trị viên</small>
            </div>
        </div>

        <a href="/admin/logout.php" class="logout-link">
            ↪ Đăng xuất
        </a>

    </div>

</aside>
