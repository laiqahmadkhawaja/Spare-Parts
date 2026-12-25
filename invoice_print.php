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
$format = ($_GET['format'] ?? 'thermal') === 'a4' ? 'a4' : 'thermal';
$pageTitle = 'Receipt ' . $sale['invoice_no'];
include 'includes/header.php';
?>

<style>
.receipt-paper,
.receipt-paper * {
    color: #000000 !important;
    border-color: #000000 !important;
    font-variant-numeric: tabular-nums;
}

.receipt-paper {
    background: #ffffff !important;
    margin: 0 auto;
    padding: 12px 14px;
    border: 1px solid #000000;
    font-family: 'Consolas', 'Courier New', monospace;
    font-size: 12px;
    line-height: 1.35;
}

.receipt-paper.thermal {
    width: 80mm;
    max-width: 100%;
}

.receipt-paper.a4 {
    width: 100%;
    max-width: 740px;
    padding: 24px 28px;
    font-family: 'Segoe UI', Arial, sans-serif;
    font-size: 13px;
}

.r-center { text-align: center; }
.r-right { text-align: right; }
.r-bold { font-weight: 700; }

.r-shop-name {
    font-size: 16px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    margin-bottom: 2px;
}

.receipt-paper.a4 .r-shop-name {
    font-size: 20px;
}

.r-divider {
    border-top: 1px dashed #000000;
    margin: 8px 0;
}

.r-divider-solid {
    border-top: 1.5px solid #000000;
    margin: 6px 0;
}

.r-meta-table,
.r-items-table,
.r-totals-table {
    width: 100%;
    border-collapse: collapse;
}

.r-meta-table td {
    padding: 1.5px 0;
    vertical-align: top;
    font-size: 11.5px;
}

.r-items-table th {
    border-top: 1.5px solid #000000;
    border-bottom: 1.5px solid #000000;
    padding: 4px 2px;
    font-size: 11px;
    text-transform: uppercase;
    font-weight: 700;
    background: transparent !important;
}

.r-items-table td {
    padding: 5px 2px;
    border-bottom: 1px dashed #000000;
    vertical-align: top;
    font-size: 11.5px;
}

.r-items-table tr:last-child td {
    border-bottom: none;
}

.r-part-code {
    font-size: 10px;
    display: block;
}

.r-totals-table td {
    padding: 2px 0;
    font-size: 12px;
}

.r-grand-row td {
    border-top: 1.5px solid #000000;
    border-bottom: 1.5px solid #000000;
    padding: 5px 0;
    font-size: 14px;
    font-weight: 800;
}

@media print {
    @page {
        margin: 2mm;
    }
    body, .sp-content {
        background: #ffffff !important;
        padding: 0 !important;
        margin: 0 !important;
    }
    .receipt-paper {
        border: none !important;
        box-shadow: none !important;
        margin: 0 auto !important;
        padding: 2mm !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .receipt-paper.thermal {
        width: 76mm !important;
    }
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <a href="sales.php" class="btn btn-outline-secondary btn-sm">&larr; Back to Bills</a>
    <div class="d-flex flex-wrap gap-2">
        <div class="btn-group btn-group-sm">
            <a href="invoice_print.php?id=<?= $sale['id'] ?>&format=thermal" class="btn btn-<?= $format === 'thermal' ? 'dark' : 'outline-dark' ?>">
                <i class="bi bi-receipt me-1"></i>Thermal 80mm
            </a>
            <a href="invoice_print.php?id=<?= $sale['id'] ?>&format=a4" class="btn btn-<?= $format === 'a4' ? 'dark' : 'outline-dark' ?>">
                <i class="bi bi-file-earmark-text me-1"></i>A4 Size
            </a>
        </div>
        <a href="pos.php?edit_id=<?= $sale['id'] ?>" class="btn btn-outline-primary btn-sm"><i class="bi bi-pencil me-1"></i> Edit Bill</a>
        <button onclick="window.print()" class="btn btn-dark btn-sm fw-semibold"><i class="bi bi-printer me-1"></i> Print Receipt</button>
    </div>
</div>

<div class="receipt-paper <?= $format ?> shadow-sm">
    <!-- Shop Header -->
    <div class="r-center">
        <div class="r-shop-name"><?= e($settings['shop_name']) ?></div>
        <?php if ($settings['shop_tagline']): ?>
            <div style="font-size:11px;"><?= e($settings['shop_tagline']) ?></div>
        <?php endif; ?>
        <?php if ($settings['shop_address']): ?>
            <div style="font-size:11px;"><?= e($settings['shop_address']) ?></div>
        <?php endif; ?>
        <?php if ($settings['shop_phone']): ?>
            <div style="font-size:11px;" class="r-bold">Tel: <?= e($settings['shop_phone']) ?></div>
        <?php endif; ?>
    </div>

    <div class="r-divider"></div>

    <!-- Invoice & Customer Info -->
    <table class="r-meta-table">
        <tr>
            <td><span class="r-bold">Bill #:</span> <?= e($sale['invoice_no']) ?></td>
            <td class="r-right" style="white-space:nowrap;"><span class="r-bold">Date:</span> <?= e($sale['sale_date']) ?></td>
        </tr>
        <tr>
            <td><span class="r-bold">Customer:</span> <?= e($sale['cust_name'] ?: 'Walk-in Cash') ?></td>
            <td class="r-right" style="white-space:nowrap;"><span class="r-bold">Type:</span> <?= ucfirst(e($sale['sale_type'])) ?></td>
        </tr>
        <?php if ($sale['shop_name'] || $sale['cust_phone']): ?>
        <tr>
            <td><?= e($sale['shop_name']) ?></td>
            <td class="r-right" style="white-space:nowrap;"><?= $sale['cust_phone'] ? 'Ph: ' . e($sale['cust_phone']) : '' ?></td>
        </tr>
        <?php endif; ?>
    </table>

    <div class="r-divider"></div>

    <!-- Items Table -->
    <table class="r-items-table">
        <thead>
            <tr>
                <th style="text-align:left;">Part / Item</th>
                <th style="text-align:right; width:36px;">Qty</th>
                <th style="text-align:right; width:56px;">Rate</th>
                <th style="text-align:right; width:64px;">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $i => $it): ?>
            <tr>
                <td>
                    <span class="r-bold"><?= ($i + 1) ?>. <?= e($it['product_name']) ?></span>
                    <?php if ($it['part_number']): ?>
                        <span class="r-part-code">Part#: <?= e($it['part_number']) ?></span>
                    <?php endif; ?>
                </td>
                <td class="r-right"><?= (float)$it['qty'] ?></td>
                <td class="r-right"><?= number_format((float)$it['rate'], 0) ?></td>
                <td class="r-right r-bold"><?= number_format((float)$it['total'], 0) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="r-divider-solid"></div>

    <!-- Totals Section -->
    <table class="r-totals-table">
        <tr>
            <td>Subtotal (<?= count($items) ?> items):</td>
            <td class="r-right r-bold"><?= money($sale['subtotal']) ?></td>
        </tr>
        <?php if ($sale['discount'] > 0): ?>
        <tr>
            <td>Discount:</td>
            <td class="r-right">- <?= money($sale['discount']) ?></td>
        </tr>
        <?php endif; ?>
        <?php if ($sale['extra_charges'] > 0): ?>
        <tr>
            <td>Fitting / Extra Charges:</td>
            <td class="r-right"><?= money($sale['extra_charges']) ?></td>
        </tr>
        <?php endif; ?>
        <tr class="r-grand-row">
            <td><?= $sale['customer_id'] ? 'GRAND TOTAL:' : 'BILL AMOUNT:' ?></td>
            <td class="r-right"><?= money($sale['grand_total']) ?></td>
        </tr>
        <tr>
            <td class="r-bold" style="padding-top:4px;">Paid Amount (<?= e($sale['payment_method']) ?>):</td>
            <td class="r-right r-bold" style="padding-top:4px;"><?= money($sale['paid_amount']) ?></td>
        </tr>
        <?php if ($sale['customer_id']): ?>
        <tr>
            <td>Bill Balance Due:</td>
            <td class="r-right r-bold"><?= money($sale['due_amount']) ?></td>
        </tr>
        <tr>
            <td class="r-bold">Total Customer Khata:</td>
            <td class="r-right r-bold"><?= money($sale['cust_balance']) ?></td>
        </tr>
        <?php endif; ?>
    </table>

    <?php if ($sale['notes']): ?>
        <div class="r-divider"></div>
        <div style="font-size:11px;"><span class="r-bold">Note:</span> <?= e($sale['notes']) ?></div>
    <?php endif; ?>

    <div class="r-divider"></div>

    <!-- Footer -->
    <div class="r-center" style="font-size:10.5px;">
        <div><?= e($settings['invoice_footer']) ?></div>
        <div class="r-bold" style="margin-top:4px;">*** THANK YOU ***</div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
