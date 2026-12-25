<?php
$settings = get_settings($pdo);
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? 'Dashboard') ?> - <?= e($settings['shop_name']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>

<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleSidebar()"></div>

<aside class="sp-sidebar" id="spSidebar">
    <div class="brand d-flex align-items-center justify-content-between">
        <div>
            <i class="bi bi-gear-wide-connected text-warning me-2"></i>
            <span>SpareParts POS</span>
        </div>
        <button class="btn btn-sm text-white d-lg-none" onclick="toggleSidebar()"><i class="bi bi-x-lg"></i></button>
    </div>

    <nav class="nav flex-column pb-4">
        <div class="nav-section">Main</div>
        <a class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>" href="index.php">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
        <a class="nav-link <?= $currentPage === 'pos.php' ? 'active' : '' ?>" href="pos.php">
            <i class="bi bi-cart-check-fill text-warning"></i> Point of Sale (POS)
        </a>

        <div class="nav-section">Sales & Returns</div>
        <a class="nav-link <?= $currentPage === 'sales.php' ? 'active' : '' ?>" href="sales.php">
            <i class="bi bi-receipt"></i> Sales / Bills
        </a>
        <a class="nav-link <?= in_array($currentPage, ['returns.php', 'sale_return.php']) ? 'active' : '' ?>" href="returns.php">
            <i class="bi bi-arrow-return-left"></i> Sales Returns
        </a>

        <div class="nav-section">Inventory</div>
        <a class="nav-link <?= in_array($currentPage, ['products.php', 'product_form.php']) ? 'active' : '' ?>" href="products.php">
            <i class="bi bi-box-seam"></i> Spare Parts Stock
        </a>
        <a class="nav-link <?= $currentPage === 'companies.php' ? 'active' : '' ?>" href="companies.php">
            <i class="bi bi-award"></i> Companies / Brands
        </a>
        <a class="nav-link <?= $currentPage === 'categories.php' ? 'active' : '' ?>" href="categories.php">
            <i class="bi bi-tags"></i> Categories
        </a>
        <a class="nav-link <?= in_array($currentPage, ['purchases.php', 'purchase_form.php']) ? 'active' : '' ?>" href="purchases.php">
            <i class="bi bi-truck"></i> Purchases (Stock-In)
        </a>

        <div class="nav-section">Khata & Accounts</div>
        <a class="nav-link <?= in_array($currentPage, ['accounts.php', 'account_ledger.php']) ? 'active' : '' ?>" href="accounts.php">
            <i class="bi bi-bank"></i> Accounts (Cash / Bank)
        </a>
        <a class="nav-link <?= in_array($currentPage, ['customers.php', 'customer_ledger.php']) ? 'active' : '' ?>" href="customers.php">
            <i class="bi bi-people"></i> Customer Khata
        </a>
        <a class="nav-link <?= in_array($currentPage, ['suppliers.php', 'supplier_ledger.php']) ? 'active' : '' ?>" href="suppliers.php">
            <i class="bi bi-building"></i> Supplier Khata
        </a>
        <a class="nav-link <?= $currentPage === 'payments.php' ? 'active' : '' ?>" href="payments.php">
            <i class="bi bi-cash-coin"></i> Payments (In/Out)
        </a>
        <a class="nav-link <?= $currentPage === 'expenses.php' ? 'active' : '' ?>" href="expenses.php">
            <i class="bi bi-wallet2"></i> Shop Expenses
        </a>

        <div class="nav-section">Analytics & Setup</div>
        <a class="nav-link <?= $currentPage === 'reports.php' ? 'active' : '' ?>" href="reports.php">
            <i class="bi bi-bar-chart-line"></i> Profit & Reports
        </a>
        <a class="nav-link <?= $currentPage === 'settings.php' ? 'active' : '' ?>" href="settings.php">
            <i class="bi bi-sliders"></i> Shop Settings
        </a>
        <a class="nav-link <?= $currentPage === 'users.php' ? 'active' : '' ?>" href="users.php">
            <i class="bi bi-shield-lock"></i> Users & Passwords
        </a>
        <a class="nav-link text-danger mt-2" href="logout.php">
            <i class="bi bi-box-arrow-right"></i> Logout
        </a>
    </nav>
</aside>

<div class="sp-main">
    <header class="sp-topbar d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-outline-secondary btn-sm d-lg-none" onclick="toggleSidebar()">
                <i class="bi bi-list fs-5"></i>
            </button>
            <div>
                <h5 class="mb-0 fw-bold text-dark"><?= e($pageTitle ?? 'Dashboard') ?></h5>
                <small class="text-muted d-none d-sm-inline"><?= e($settings['shop_name']) ?></small>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="small text-muted d-none d-md-inline">
                <i class="bi bi-person-circle me-1"></i><?= e($_SESSION['user_name'] ?? 'Admin') ?>
            </span>
            <a href="pos.php" class="btn btn-primary btn-sm fw-semibold">
                <i class="bi bi-plus-circle me-1"></i> <span class="d-none d-sm-inline">New POS</span> Bill
            </a>
            <a href="logout.php" class="btn btn-outline-danger btn-sm" title="Logout">
                <i class="bi bi-box-arrow-right"></i>
            </a>
        </div>
    </header>

    <main class="sp-content">
        <?php render_flash(); ?>
