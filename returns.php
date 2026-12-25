<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$pageTitle = 'Sales Returns';

// Handle Delete Return (Removes returned qty from stock & recalculates Khata)
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $stmt = $pdo->prepare("SELECT * FROM sale_returns WHERE id = ?");
    $stmt->execute([$id]);
    $ret = $stmt->fetch();

    if ($ret) {
        $pdo->beginTransaction();
        $items = $pdo->prepare("SELECT product_id, qty FROM sale_return_items WHERE return_id = ?");
        $items->execute([$id]);
        $deduct = $pdo->prepare("UPDATE products SET stock_qty = stock_qty - ? WHERE id = ?");
        foreach ($items->fetchAll() as $it) {
            if ($it['product_id']) {
                $deduct->execute([(float)$it['qty'], (int)$it['product_id']]);
            }
        }
        $pdo->prepare("DELETE FROM sale_returns WHERE id = ?")->execute([$id]);
        if ($ret['customer_id']) {
            recalculate_customer_balance($pdo, (int)$ret['customer_id']);
        }
        if (!empty($ret['account_id'])) {
            recalculate_account_balance($pdo, (int)$ret['account_id']);
        }
        $pdo->commit();
        set_flash('success', "Return {$ret['return_no']} deleted and stock/Khata reversed.");
    }
    redirect('returns.php');
}

$returns = $pdo->query("SELECT sr.*, COALESCE(c.name, 'Walk-in Cash Customer') as customer_name, s.invoice_no FROM sale_returns sr LEFT JOIN customers c ON sr.customer_id = c.id LEFT JOIN sales s ON sr.sale_id = s.id ORDER BY sr.id DESC")->fetchAll();

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="text-muted small">All customer part returns</div>
    <a href="sale_return.php" class="btn btn-warning btn-sm fw-semibold"><i class="bi bi-arrow-return-left me-1"></i> New Sale Return</a>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Return #</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Ref Bill #</th>
                    <th>Method</th>
                    <th>Total Amount</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$returns): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No sales returns recorded yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($returns as $r): ?>
                <tr>
                    <td class="fw-bold"><?= e($r['return_no']) ?></td>
                    <td><?= e($r['return_date']) ?></td>
                    <td><?= e($r['customer_name']) ?></td>
                    <td><?= e($r['invoice_no'] ?: '-') ?></td>
                    <td><span class="badge bg-<?= $r['refund_method'] === 'credit_khata' ? 'info' : 'secondary' ?>"><?= $r['refund_method'] === 'credit_khata' ? 'Khata Credit' : 'Cash Refund' ?></span></td>
                    <td class="fw-bold text-danger"><?= money($r['total_amount']) ?></td>
                    <td class="text-end">
                        <a href="sale_return.php?edit_id=<?= $r['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit Return"><i class="bi bi-pencil"></i></a>
                        <a href="returns.php?delete=<?= $r['id'] ?>" class="btn btn-sm btn-outline-danger" title="Delete Return"
                           onclick="return confirm('Delete this return entry? Stock & Khata will be reversed.')"><i class="bi bi-trash"></i></a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
