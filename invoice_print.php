<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT s.*, c.name as cust_name, c.shop_name, c.phone as cust_phone, c.address as cust_address, c.current_balance as cust_balance FROM sales s LEFT JOIN customers c ON s.customer_id = c.id WHERE s.id = ?");
$stmt->execute([$id]);
$sale = $stmt->fetch();

if (!$sale) {
    set_flash('danger', 'Invoice not found.');
    redirect('sales.php');
}

$itemsStmt = $pdo->prepare("SELECT * FROM sale_items WHERE sale_id = ?");
$itemsStmt->execute([$id]);
$items = $itemsStmt->fetchAll();

$settings = get_settings($pdo);
$pageTitle = 'Invoice ' . $sale['invoice_no'];
include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="sales.php" class="btn btn-outline-secondary btn-sm">&larr; Back to Bills</a>
    <div class="d-flex gap-2">
        <a href="pos.php?edit_id=<?= $sale['id'] ?>" class="btn btn-outline-primary btn-sm"><i class="bi bi-pencil me-1"></i> Edit Bill</a>
        <button onclick="window.print()" class="btn btn-success btn-sm"><i class="bi bi-printer me-1"></i> Print Invoice</button>
    </div>
</div>

<div class="card mx-auto" style="max-width: 760px;">
    <div class="card-body p-4">
        <div class="text-center border-bottom pb-3 mb-3">
            <h4 class="fw-bold mb-1"><?= e($settings['shop_name']) ?></h4>
            <div class="text-muted small"><?= e($settings['shop_tagline']) ?></div>
            <div class="small"><?= e($settings['shop_address']) ?> | Tel: <?= e($settings['shop_phone']) ?></div>
        </div>

        <div class="row mb-3 small">
            <div class="col-6">
                <div><strong>Bill To:</strong> <?= e($sale['cust_name'] ?: 'Walk-in Cash Customer') ?></div>
                <?php if ($sale['shop_name']): ?><div><?= e($sale['shop_name']) ?></div><?php endif; ?>
                <?php if ($sale['cust_phone']): ?><div>Phone: <?= e($sale['cust_phone']) ?></div><?php endif; ?>
            </div>
            <div class="col-6 text-end">
                <div><strong>Invoice #:</strong> <?= e($sale['invoice_no']) ?></div>
                <div><strong>Date:</strong> <?= e($sale['sale_date']) ?></div>
                <div><strong>Rate Type:</strong> <?= ucfirst(e($sale['sale_type'])) ?></div>
            </div>
        </div>

        <table class="table table-bordered table-sm align-middle mb-3">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Spare Part / OEM #</th>
                    <th class="text-center">Qty</th>
                    <th class="text-end">Rate</th>
                    <th class="text-end">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $i => $it): ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td>
                        <div class="fw-semibold"><?= e($it['product_name']) ?></div>
                        <?php if ($it['part_number']): ?><small class="text-muted"><?= e($it['part_number']) ?></small><?php endif; ?>
                    </td>
                    <td class="text-center"><?= (float)$it['qty'] ?></td>
                    <td class="text-end"><?= money($it['rate']) ?></td>
                    <td class="text-end fw-semibold"><?= money($it['total']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="row justify-content-end">
            <div class="col-sm-6">
                <table class="table table-sm table-borderless mb-0">
                    <tr><td>Subtotal:</td><td class="text-end"><?= money($sale['subtotal']) ?></td></tr>
                    <?php if ($sale['discount'] > 0): ?>
                    <tr><td>Discount:</td><td class="text-end text-danger">- <?= money($sale['discount']) ?></td></tr>
                    <?php endif; ?>
                    <?php if ($sale['extra_charges'] > 0): ?>
                    <tr><td>Fitting / Extra:</td><td class="text-end"><?= money($sale['extra_charges']) ?></td></tr>
                    <?php endif; ?>
                    <tr class="border-top fw-bold fs-6"><td>Grand Total:</td><td class="text-end"><?= money($sale['grand_total']) ?></td></tr>
                    <tr><td>Paid (<?= e($sale['payment_method']) ?>):</td><td class="text-end text-success"><?= money($sale['paid_amount']) ?></td></tr>
                    <tr class="border-top"><td>Bill Due:</td><td class="text-end fw-bold text-danger"><?= money($sale['due_amount']) ?></td></tr>
                    <?php if ($sale['customer_id']): ?>
                    <tr><td>Total Customer Khata:</td><td class="text-end fw-bold"><?= money($sale['cust_balance']) ?></td></tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>

        <?php if ($sale['notes']): ?>
            <div class="mt-2 small text-muted"><strong>Note:</strong> <?= e($sale['notes']) ?></div>
        <?php endif; ?>

        <div class="text-center border-top pt-3 mt-4 small text-muted">
            <?= e($settings['invoice_footer']) ?>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
