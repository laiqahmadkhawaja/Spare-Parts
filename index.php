<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$pageTitle = 'Dashboard';
$today = date('Y-m-d');

// Today's Sales
$todaySales = $pdo->query("SELECT COALESCE(SUM(grand_total),0) as total, COALESCE(SUM(paid_amount),0) as paid, COUNT(*) as cnt FROM sales WHERE sale_date = '$today'")->fetch();
$retailToday = $pdo->query("SELECT COALESCE(SUM(grand_total),0) FROM sales WHERE sale_date = '$today' AND sale_type = 'retail'")->fetchColumn();
$wholesaleToday = $pdo->query("SELECT COALESCE(SUM(grand_total),0) FROM sales WHERE sale_date = '$today' AND sale_type IN ('wholesale','mechanic')")->fetchColumn();

// Today's Expenses
$todayExpenses = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date = '$today'")->fetchColumn();

// Total Customer Receivable (Khata) & Supplier Payable
$totalReceivable = $pdo->query("SELECT COALESCE(SUM(current_balance),0) FROM customers WHERE current_balance > 0")->fetchColumn();
$totalPayable = $pdo->query("SELECT COALESCE(SUM(current_balance),0) FROM suppliers WHERE current_balance > 0")->fetchColumn();

// Inventory Summary
$totalParts = $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
$lowStockParts = $pdo->query("SELECT p.*, c.name as category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE p.stock_qty <= p.min_stock_alert ORDER BY p.stock_qty ASC LIMIT 8")->fetchAll();
$lowStockCount = $pdo->query("SELECT COUNT(*) FROM products WHERE stock_qty <= min_stock_alert")->fetchColumn();

// Recent Sales
$recentSales = $pdo->query("SELECT s.*, COALESCE(c.name, 'Walk-in Cash Customer') as customer_name FROM sales s LEFT JOIN customers c ON s.customer_id = c.id ORDER BY s.id DESC LIMIT 6")->fetchAll();

// Accounts Summary
recalculate_all_accounts($pdo);
$accountsSummary = get_accounts($pdo);

include 'includes/header.php';
?>

<!-- Quick Action Buttons (Mobile & Desktop Friendly) -->
<div class="row g-2 mb-3">
    <div class="col-6 col-md-3">
        <a href="pos.php" class="btn btn-primary w-100 py-2 fw-semibold shadow-sm">
            <i class="bi bi-cart-plus me-1"></i> New POS Bill
        </a>
    </div>
    <div class="col-6 col-md-3">
        <a href="product_form.php" class="btn btn-outline-primary w-100 py-2 fw-semibold bg-white">
            <i class="bi bi-plus-square me-1"></i> Add Spare Part
        </a>
    </div>
    <div class="col-6 col-md-3">
        <a href="payments.php?type=customer" class="btn btn-outline-success w-100 py-2 fw-semibold bg-white">
            <i class="bi bi-cash-stack me-1"></i> Receive Khata
        </a>
    </div>
    <div class="col-6 col-md-3">
        <a href="expenses.php" class="btn btn-outline-danger w-100 py-2 fw-semibold bg-white">
            <i class="bi bi-wallet2 me-1"></i> Add Expense
        </a>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-primary bg-opacity-10 text-primary">
                    <i class="bi bi-receipt-cutoff"></i>
                </div>
                <div>
                    <div class="text-muted small">Today's Sales (<?= (int)$todaySales['cnt'] ?>)</div>
                    <div class="fs-5 fw-bold"><?= money($todaySales['total']) ?></div>
                    <div class="small text-muted">R: <?= money($retailToday) ?> | W: <?= money($wholesaleToday) ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-warning bg-opacity-10 text-warning">
                    <i class="bi bi-people-fill"></i>
                </div>
                <div>
                    <div class="text-muted small">Customer Udhaar (Khata)</div>
                    <div class="fs-5 fw-bold text-danger"><?= money($totalReceivable) ?></div>
                    <a href="customers.php" class="small text-decoration-none">View Khata &rarr;</a>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-info bg-opacity-10 text-info">
                    <i class="bi bi-building-check"></i>
                </div>
                <div>
                    <div class="text-muted small">Supplier Payable</div>
                    <div class="fs-5 fw-bold"><?= money($totalPayable) ?></div>
                    <a href="suppliers.php" class="small text-decoration-none">View Suppliers &rarr;</a>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-danger bg-opacity-10 text-danger">
                    <i class="bi bi-exclamation-triangle"></i>
                </div>
                <div>
                    <div class="text-muted small">Low Stock / Today Exp</div>
                    <div class="fs-5 fw-bold"><?= (int)$lowStockCount ?> Parts</div>
                    <div class="small text-muted">Exp: <?= money($todayExpenses) ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Accounts Balance Strip -->
<div class="row g-2 mb-4">
    <?php foreach ($accountsSummary as $acc): ?>
    <div class="col-6 col-md-3">
        <a href="account_ledger.php?id=<?= $acc['id'] ?>" class="card stat-card text-decoration-none text-dark h-100">
            <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted"><?= e($acc['account_name']) ?></div>
                    <div class="fw-bold <?= $acc['current_balance'] >= 0 ? 'text-primary' : 'text-danger' ?>"><?= money($acc['current_balance']) ?></div>
                </div>
                <span class="badge bg-light text-dark border"><?= e($acc['account_type']) ?></span>
            </div>
        </a>
    </div>
    <?php endforeach; ?>
</div>

<div class="row g-3">
    <!-- Recent Sales -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                <h6 class="mb-0 fw-bold"><i class="bi bi-clock-history me-1 text-primary"></i> Recent Bills</h6>
                <a href="sales.php" class="btn btn-sm btn-light">All Bills</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Bill #</th>
                            <th>Customer</th>
                            <th>Type</th>
                            <th>Total</th>
                            <th>Due</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$recentSales): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No sales yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($recentSales as $s): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($s['invoice_no']) ?><br><small class="text-muted"><?= e($s['sale_date']) ?></small></td>
                            <td><?= e($s['customer_name']) ?></td>
                            <td><span class="badge bg-<?= $s['sale_type'] === 'retail' ? 'secondary' : ($s['sale_type'] === 'wholesale' ? 'primary' : 'info') ?>"><?= ucfirst(e($s['sale_type'])) ?></span></td>
                            <td class="fw-semibold"><?= money($s['grand_total']) ?></td>
                            <td>
                                <?php if ($s['due_amount'] > 0): ?>
                                    <span class="text-danger fw-semibold"><?= money($s['due_amount']) ?></span>
                                <?php else: ?>
                                    <span class="badge bg-success-subtle text-success">Paid</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="invoice_print.php?id=<?= $s['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Print"><i class="bi bi-printer"></i></a>
                                <a href="pos.php?edit_id=<?= $s['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit Bill"><i class="bi bi-pencil"></i></a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Low Stock Alerts -->
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                <h6 class="mb-0 fw-bold text-danger"><i class="bi bi-bell-fill me-1"></i> Low Stock Alerts (<?= (int)$lowStockCount ?>)</h6>
                <a href="products.php?low_stock=1" class="btn btn-sm btn-light">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Part / OEM #</th>
                            <th>Rack</th>
                            <th>Stock</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$lowStockParts): ?>
                            <tr><td colspan="3" class="text-center text-success py-4"><i class="bi bi-check-circle me-1"></i> All spare parts are well stocked!</td></tr>
                        <?php endif; ?>
                        <?php foreach ($lowStockParts as $p): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold small"><?= e($p['name']) ?></div>
                                <div class="text-muted" style="font-size:0.75rem;"><?= e($p['part_number']) ?> | <?= e($p['brand']) ?></div>
                            </td>
                            <td><span class="badge badge-rack"><?= e($p['rack_location'] ?: '-') ?></span></td>
                            <td>
                                <span class="badge bg-danger"><?= (float)$p['stock_qty'] ?> <?= e($p['unit']) ?></span>
                                <div class="text-muted" style="font-size:0.7rem;">Min: <?= (float)$p['min_stock_alert'] ?></div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
