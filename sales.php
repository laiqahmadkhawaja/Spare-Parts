<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$pageTitle = 'Sales / Bills History';

// Handle Delete Bill (Restores stock & recalculates customer Khata)
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $stmt = $pdo->prepare("SELECT * FROM sales WHERE id = ?");
    $stmt->execute([$id]);
    $sale = $stmt->fetch();

    if ($sale) {
        $pdo->beginTransaction();
        $items = $pdo->prepare("SELECT product_id, qty FROM sale_items WHERE sale_id = ?");
        $items->execute([$id]);
        $restore = $pdo->prepare("UPDATE products SET stock_qty = stock_qty + ? WHERE id = ?");
        foreach ($items->fetchAll() as $it) {
            if ($it['product_id']) {
                $restore->execute([(float)$it['qty'], (int)$it['product_id']]);
            }
        }
        $pdo->prepare("DELETE FROM sales WHERE id = ?")->execute([$id]);
        if ($sale['customer_id']) {
            recalculate_customer_balance($pdo, (int)$sale['customer_id']);
        }
        if (!empty($sale['account_id'])) {
            recalculate_account_balance($pdo, (int)$sale['account_id']);
        }
        $pdo->commit();
        set_flash('success', "Bill {$sale['invoice_no']} deleted and stock/Khata restored.");
    }
    redirect('sales.php');
}

$search = trim($_GET['q'] ?? '');
$type = $_GET['type'] ?? '';
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';

$where = [];
$params = [];
if ($search !== '') {
    $where[] = "(s.invoice_no LIKE ? OR c.name LIKE ? OR c.shop_name LIKE ?)";
    $like = "%{$search}%";
    $params = array_merge($params, [$like, $like, $like]);
}
if ($type !== '') {
    $where[] = "s.sale_type = ?";
    $params[] = $type;
}
if ($from !== '') {
    $where[] = "s.sale_date >= ?";
    $params[] = $from;
}
if ($to !== '') {
    $where[] = "s.sale_date <= ?";
    $params[] = $to;
}

$sql = "SELECT s.*, COALESCE(c.name, 'Walk-in Cash Customer') as customer_name, c.shop_name FROM sales s LEFT JOIN customers c ON s.customer_id = c.id";
if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY s.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$sales = $stmt->fetchAll();

include 'includes/header.php';
?>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Search Bill # / Customer</label>
                <input type="text" name="q" value="<?= e($search) ?>" class="form-control" placeholder="INV-1001 or Customer name">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Sale Type</label>
                <select name="type" class="form-select">
                    <option value="">All Types</option>
                    <option value="retail" <?= $type === 'retail' ? 'selected' : '' ?>>Retail</option>
                    <option value="wholesale" <?= $type === 'wholesale' ? 'selected' : '' ?>>Wholesale</option>
                    <option value="mechanic" <?= $type === 'mechanic' ? 'selected' : '' ?>>Mechanic</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">From Date</label>
                <input type="date" name="from" value="<?= e($from) ?>" class="form-control">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">To Date</label>
                <input type="date" name="to" value="<?= e($to) ?>" class="form-control">
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary w-100">Filter</button>
                <a href="sales.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Bill #</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Type</th>
                    <th>Grand Total</th>
                    <th>Paid</th>
                    <th>Due (Udhaar)</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$sales): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No bills found.</td></tr>
                <?php endif; ?>
                <?php foreach ($sales as $s): ?>
                <tr>
                    <td class="fw-bold"><?= e($s['invoice_no']) ?></td>
                    <td><?= e($s['sale_date']) ?></td>
                    <td>
                        <?= e($s['customer_name']) ?>
                        <?php if ($s['shop_name']): ?><div class="small text-muted"><?= e($s['shop_name']) ?></div><?php endif; ?>
                    </td>
                    <td><span class="badge bg-<?= $s['sale_type'] === 'retail' ? 'secondary' : ($s['sale_type'] === 'wholesale' ? 'primary' : 'info') ?>"><?= ucfirst(e($s['sale_type'])) ?></span></td>
                    <td class="fw-bold"><?= money($s['grand_total']) ?></td>
                    <td class="text-success"><?= money($s['paid_amount']) ?></td>
                    <td>
                        <?php if ($s['due_amount'] > 0): ?>
                            <span class="badge bg-danger"><?= money($s['due_amount']) ?></span>
                        <?php else: ?>
                            <span class="badge bg-success-subtle text-success">Cleared</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="invoice_print.php?id=<?= $s['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Print Bill"><i class="bi bi-printer"></i></a>
                        <a href="pos.php?edit_id=<?= $s['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit Bill"><i class="bi bi-pencil"></i></a>
                        <a href="sale_return.php?sale_id=<?= $s['id'] ?>" class="btn btn-sm btn-outline-warning" title="Return Items"><i class="bi bi-arrow-return-left"></i></a>
                        <a href="sales.php?delete=<?= $s['id'] ?>" class="btn btn-sm btn-outline-danger" title="Delete Bill"
                           onclick="return confirm('Delete this bill? Stock and Customer Khata will be automatically restored.')"><i class="bi bi-trash"></i></a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
