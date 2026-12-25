<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$pageTitle = 'Profit & Reports';

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');

// Sales & COGS in range
$salesStmt = $pdo->prepare("SELECT COALESCE(SUM(grand_total),0) as revenue, COALESCE(SUM(paid_amount),0) as collected, COUNT(*) as bills FROM sales WHERE sale_date BETWEEN ? AND ?");
$salesStmt->execute([$from, $to]);
$salesData = $salesStmt->fetch();

$cogsStmt = $pdo->prepare("SELECT COALESCE(SUM(si.qty * si.cost_price),0) FROM sale_items si JOIN sales s ON si.sale_id = s.id WHERE s.sale_date BETWEEN ? AND ?");
$cogsStmt->execute([$from, $to]);
$cogs = (float)$cogsStmt->fetchColumn();

$retStmt = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) FROM sale_returns WHERE return_date BETWEEN ? AND ?");
$retStmt->execute([$from, $to]);
$returnsTotal = (float)$retStmt->fetchColumn();

$expStmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN ? AND ?");
$expStmt->execute([$from, $to]);
$expensesTotal = (float)$expStmt->fetchColumn();

$grossProfit = (float)$salesData['revenue'] - $returnsTotal - $cogs;
$netProfit = $grossProfit - $expensesTotal;

// Retail vs Wholesale vs Mechanic
$tierStmt = $pdo->prepare("SELECT sale_type, COUNT(*) as cnt, COALESCE(SUM(grand_total),0) as total FROM sales WHERE sale_date BETWEEN ? AND ? GROUP BY sale_type");
$tierStmt->execute([$from, $to]);
$tiers = $tierStmt->fetchAll();

// Top Selling Parts
$topStmt = $pdo->prepare("SELECT si.product_name, si.part_number, SUM(si.qty) as total_qty, SUM(si.total) as total_sales FROM sale_items si JOIN sales s ON si.sale_id = s.id WHERE s.sale_date BETWEEN ? AND ? GROUP BY si.product_id, si.product_name, si.part_number ORDER BY total_qty DESC LIMIT 10");
$topStmt->execute([$from, $to]);
$topParts = $topStmt->fetchAll();

// Current Stock Valuation
$stockVal = $pdo->query("SELECT COALESCE(SUM(stock_qty * purchase_price),0) as cost_val, COALESCE(SUM(stock_qty * retail_price),0) as retail_val FROM products")->fetch();

// Company-wise Stock Summary
$companyStock = $pdo->query("SELECT COALESCE(c.name, 'Unassigned') as comp_name, COUNT(p.id) as skus, COALESCE(SUM(p.stock_qty),0) as qty, COALESCE(SUM(p.stock_qty * p.purchase_price),0) as cost_val FROM products p LEFT JOIN companies c ON p.company_id = c.id GROUP BY p.company_id, comp_name ORDER BY cost_val DESC")->fetchAll();

// Expense Category-wise Summary in range
$expCatStmt = $pdo->prepare("SELECT category, COUNT(*) as cnt, COALESCE(SUM(amount),0) as total FROM expenses WHERE expense_date BETWEEN ? AND ? GROUP BY category ORDER BY total DESC");
$expCatStmt->execute([$from, $to]);
$expByCat = $expCatStmt->fetchAll();

include 'includes/header.php';
?>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold">From Date</label>
                <input type="date" name="from" value="<?= e($from) ?>" class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">To Date</label>
                <input type="date" name="to" value="<?= e($to) ?>" class="form-control">
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel me-1"></i> Generate Report</button>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card stat-card"><div class="card-body">
            <div class="small text-muted">Total Sales (<?= (int)$salesData['bills'] ?> bills)</div>
            <div class="fs-5 fw-bold text-primary"><?= money($salesData['revenue']) ?></div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card"><div class="card-body">
            <div class="small text-muted">Gross Profit (after COGS)</div>
            <div class="fs-5 fw-bold text-success"><?= money($grossProfit) ?></div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card"><div class="card-body">
            <div class="small text-muted">Total Expenses</div>
            <div class="fs-5 fw-bold text-danger"><?= money($expensesTotal) ?></div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card"><div class="card-body">
            <div class="small text-muted">Net Profit</div>
            <div class="fs-5 fw-bold <?= $netProfit >= 0 ? 'text-success' : 'text-danger' ?>"><?= money($netProfit) ?></div>
        </div></div>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-5">
        <div class="card mb-3">
            <div class="card-header bg-white fw-bold py-3">Sales by Rate Tier</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Type</th><th>Bills</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                        <?php if (!$tiers): ?>
                            <tr><td colspan="3" class="text-center text-muted py-3">No sales in selected range.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($tiers as $t): ?>
                        <tr>
                            <td class="fw-semibold"><?= ucfirst(e($t['sale_type'])) ?></td>
                            <td><?= (int)$t['cnt'] ?></td>
                            <td class="text-end fw-bold"><?= money($t['total']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header bg-white fw-bold py-3">Current Inventory Valuation</div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <span>Stock Value (at Purchase Cost):</span>
                    <strong class="text-primary"><?= money($stockVal['cost_val']) ?></strong>
                </div>
                <div class="d-flex justify-content-between">
                    <span>Stock Value (at Retail Price):</span>
                    <strong class="text-success"><?= money($stockVal['retail_val']) ?></strong>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-7">
        <div class="card h-100">
            <div class="card-header bg-white fw-bold py-3">Top Selling Spare Parts</div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Spare Part</th><th>Part #</th><th class="text-center">Qty Sold</th><th class="text-end">Sales Total</th></tr></thead>
                    <tbody>
                        <?php if (!$topParts): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">No items sold in selected range.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($topParts as $tp): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($tp['product_name']) ?></td>
                            <td class="small text-muted"><?= e($tp['part_number']) ?></td>
                            <td class="text-center"><span class="badge bg-primary"><?= (float)$tp['total_qty'] ?></span></td>
                            <td class="text-end fw-semibold"><?= money($tp['total_sales']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mt-1">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header bg-white fw-bold py-3">Company-wise Stock Summary</div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Company / Brand</th><th class="text-center">Parts</th><th class="text-center">Total Qty</th><th class="text-end">Cost Value</th></tr></thead>
                    <tbody>
                        <?php foreach ($companyStock as $cs): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($cs['comp_name']) ?></td>
                            <td class="text-center"><?= (int)$cs['skus'] ?></td>
                            <td class="text-center"><span class="badge bg-primary"><?= (float)$cs['qty'] ?></span></td>
                            <td class="text-end fw-semibold"><?= money($cs['cost_val']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header bg-white fw-bold py-3">Expenses by Category (Selected Range)</div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Category</th><th class="text-center">Entries</th><th class="text-end">Total Amount</th></tr></thead>
                    <tbody>
                        <?php if (!$expByCat): ?>
                            <tr><td colspan="3" class="text-center text-muted py-3">No expenses in selected range.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($expByCat as $ec): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($ec['category']) ?></td>
                            <td class="text-center"><?= (int)$ec['cnt'] ?></td>
                            <td class="text-end fw-semibold text-danger"><?= money($ec['total']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
