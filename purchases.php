<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$pageTitle = 'Purchases (Stock-In)';

if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $stmt = $pdo->prepare("SELECT * FROM purchases WHERE id = ?");
    $stmt->execute([$id]);
    $pur = $stmt->fetch();

    if ($pur) {
        $pdo->beginTransaction();
        $items = $pdo->prepare("SELECT product_id, qty FROM purchase_items WHERE purchase_id = ?");
        $items->execute([$id]);
        $deduct = $pdo->prepare("UPDATE products SET stock_qty = stock_qty - ? WHERE id = ?");
        foreach ($items->fetchAll() as $it) {
            if ($it['product_id']) {
                $deduct->execute([(float)$it['qty'], (int)$it['product_id']]);
            }
        }
        $pdo->prepare("DELETE FROM purchases WHERE id = ?")->execute([$id]);
        if ($pur['supplier_id']) {
            recalculate_supplier_balance($pdo, (int)$pur['supplier_id']);
        }
        if (!empty($pur['account_id'])) {
            recalculate_account_balance($pdo, (int)$pur['account_id']);
        }
        $pdo->commit();
        set_flash('success', "Purchase {$pur['purchase_no']} deleted and stock/Supplier Khata reversed.");
    }
    redirect('purchases.php');
}

$purchases = $pdo->query("SELECT p.*, COALESCE(s.name, 'Cash Supplier') as supplier_name, s.company_name FROM purchases p LEFT JOIN suppliers s ON p.supplier_id = s.id ORDER BY p.id DESC")->fetchAll();

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="text-muted small">All stock-in purchase invoices</div>
    <a href="purchase_form.php" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i> New Purchase (Stock-In)</a>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Purchase #</th>
                    <th>Date</th>
                    <th>Supplier</th>
                    <th>Grand Total</th>
                    <th>Paid</th>
                    <th>Due (Payable)</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$purchases): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No purchases recorded yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($purchases as $p): ?>
                <tr>
                    <td class="fw-bold"><?= e($p['purchase_no']) ?></td>
                    <td><?= e($p['purchase_date']) ?></td>
                    <td>
                        <?= e($p['supplier_name']) ?>
                        <?php if ($p['company_name']): ?><div class="small text-muted"><?= e($p['company_name']) ?></div><?php endif; ?>
                    </td>
                    <td class="fw-bold"><?= money($p['grand_total']) ?></td>
                    <td class="text-success"><?= money($p['paid_amount']) ?></td>
                    <td>
                        <?php if ($p['due_amount'] > 0): ?>
                            <span class="badge bg-danger"><?= money($p['due_amount']) ?></span>
                        <?php else: ?>
                            <span class="badge bg-success-subtle text-success">Paid</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="purchase_form.php?edit_id=<?= $p['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit Purchase"><i class="bi bi-pencil"></i></a>
                        <a href="purchases.php?delete=<?= $p['id'] ?>" class="btn btn-sm btn-outline-danger" title="Delete Purchase"
                           onclick="return confirm('Delete this purchase? Stock & Supplier Khata will be reversed.')"><i class="bi bi-trash"></i></a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
