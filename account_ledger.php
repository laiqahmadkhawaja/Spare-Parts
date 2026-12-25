<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$id = (int)($_GET['id'] ?? 0);
recalculate_account_balance($pdo, $id);

$stmt = $pdo->prepare("SELECT * FROM accounts WHERE id = ?");
$stmt->execute([$id]);
$acc = $stmt->fetch();

if (!$acc) {
    set_flash('danger', 'Account not found.');
    redirect('accounts.php');
}

$entries = [];

// 1. Sales Paid (+)
$st = $pdo->prepare("SELECT s.id, s.invoice_no as ref, s.sale_date as dt, s.paid_amount as amt, COALESCE(c.name, 'Walk-in Cash') as party FROM sales s LEFT JOIN customers c ON s.customer_id=c.id WHERE s.account_id = ? AND s.paid_amount > 0");
$st->execute([$id]);
foreach ($st->fetchAll() as $r) {
    $entries[] = ['date' => $r['dt'], 'type' => 'Sale Receipt', 'ref' => $r['ref'], 'desc' => "From: {$r['party']}", 'in' => (float)$r['amt'], 'out' => 0, 'link' => "pos.php?edit_id={$r['id']}"];
}

// 2. Customer Payments Received (+)
$st = $pdo->prepare("SELECT p.payment_no as ref, p.payment_date as dt, p.amount as amt, c.name as party, p.notes FROM payments p LEFT JOIN customers c ON p.party_id=c.id WHERE p.party_type='customer' AND p.account_id = ?");
$st->execute([$id]);
foreach ($st->fetchAll() as $r) {
    $entries[] = ['date' => $r['dt'], 'type' => 'Customer Khata Receipt', 'ref' => $r['ref'], 'desc' => "{$r['party']}" . ($r['notes'] ? " - {$r['notes']}" : ''), 'in' => (float)$r['amt'], 'out' => 0, 'link' => "payments.php?type=customer"];
}

// 3. Transfers In (+)
$st = $pdo->prepare("SELECT t.transfer_date as dt, t.amount as amt, fa.account_name as from_acc, t.notes FROM account_transfers t JOIN accounts fa ON t.from_account_id=fa.id WHERE t.to_account_id = ?");
$st->execute([$id]);
foreach ($st->fetchAll() as $r) {
    $entries[] = ['date' => $r['dt'], 'type' => 'Transfer In', 'ref' => 'TRF', 'desc' => "From: {$r['from_acc']}" . ($r['notes'] ? " - {$r['notes']}" : ''), 'in' => (float)$r['amt'], 'out' => 0, 'link' => "accounts.php"];
}

// 4. Purchases Paid (-)
$st = $pdo->prepare("SELECT p.id, p.purchase_no as ref, p.purchase_date as dt, p.paid_amount as amt, COALESCE(s.name, 'Cash Supplier') as party FROM purchases p LEFT JOIN suppliers s ON p.supplier_id=s.id WHERE p.account_id = ? AND p.paid_amount > 0");
$st->execute([$id]);
foreach ($st->fetchAll() as $r) {
    $entries[] = ['date' => $r['dt'], 'type' => 'Purchase Payment', 'ref' => $r['ref'], 'desc' => "To: {$r['party']}", 'in' => 0, 'out' => (float)$r['amt'], 'link' => "purchase_form.php?edit_id={$r['id']}"];
}

// 5. Supplier Payments Paid (-)
$st = $pdo->prepare("SELECT p.payment_no as ref, p.payment_date as dt, p.amount as amt, s.name as party, p.notes FROM payments p LEFT JOIN suppliers s ON p.party_id=s.id WHERE p.party_type='supplier' AND p.account_id = ?");
$st->execute([$id]);
foreach ($st->fetchAll() as $r) {
    $entries[] = ['date' => $r['dt'], 'type' => 'Supplier Khata Payment', 'ref' => $r['ref'], 'desc' => "{$r['party']}" . ($r['notes'] ? " - {$r['notes']}" : ''), 'in' => 0, 'out' => (float)$r['amt'], 'link' => "payments.php?type=supplier"];
}

// 6. Expenses (-)
$st = $pdo->prepare("SELECT expense_date as dt, category, title, amount as amt FROM expenses WHERE account_id = ?");
$st->execute([$id]);
foreach ($st->fetchAll() as $r) {
    $entries[] = ['date' => $r['dt'], 'type' => "Expense ({$r['category']})", 'ref' => 'EXP', 'desc' => $r['title'], 'in' => 0, 'out' => (float)$r['amt'], 'link' => "expenses.php"];
}

// 7. Cash Refunds (-)
$st = $pdo->prepare("SELECT id, return_no as ref, return_date as dt, total_amount as amt, notes FROM sale_returns WHERE refund_method='cash_refund' AND account_id = ?");
$st->execute([$id]);
foreach ($st->fetchAll() as $r) {
    $entries[] = ['date' => $r['dt'], 'type' => 'Sale Cash Refund', 'ref' => $r['ref'], 'desc' => $r['notes'] ?: 'Returned cash', 'in' => 0, 'out' => (float)$r['amt'], 'link' => "returns.php"];
}

// 8. Transfers Out (-)
$st = $pdo->prepare("SELECT t.transfer_date as dt, t.amount as amt, ta.account_name as to_acc, t.notes FROM account_transfers t JOIN accounts ta ON t.to_account_id=ta.id WHERE t.from_account_id = ?");
$st->execute([$id]);
foreach ($st->fetchAll() as $r) {
    $entries[] = ['date' => $r['dt'], 'type' => 'Transfer Out', 'ref' => 'TRF', 'desc' => "To: {$r['to_acc']}" . ($r['notes'] ? " - {$r['notes']}" : ''), 'in' => 0, 'out' => (float)$r['amt'], 'link' => "accounts.php"];
}

usort($entries, fn($a, $b) => strcmp($a['date'], $b['date']));

$pageTitle = "Account Statement: {$acc['account_name']}";
include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="accounts.php" class="btn btn-sm btn-outline-secondary">&larr; All Accounts</a>
    <button class="btn btn-sm btn-outline-dark" onclick="window.print()"><i class="bi bi-printer me-1"></i> Print Statement</button>
</div>

<div class="card mb-3">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <span class="badge bg-primary mb-1"><?= e($acc['account_type']) ?></span>
            <h5 class="fw-bold mb-0"><?= e($acc['account_name']) ?></h5>
            <div class="small text-muted"><?= e($acc['account_number']) ?> <?= $acc['notes'] ? "| " . e($acc['notes']) : '' ?></div>
        </div>
        <div class="text-end">
            <div class="small text-muted">Current Balance</div>
            <div class="fs-4 fw-bold <?= $acc['current_balance'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= money($acc['current_balance']) ?></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type & Details</th>
                    <th>Ref #</th>
                    <th class="text-end">In (+)</th>
                    <th class="text-end">Out (-)</th>
                    <th class="text-end">Balance</th>
                </tr>
            </thead>
            <tbody>
                <?php $running = (float)$acc['opening_balance']; ?>
                <tr class="table-light">
                    <td>-</td>
                    <td colspan="2" class="fw-semibold">Opening Balance</td>
                    <td class="text-end">-</td>
                    <td class="text-end">-</td>
                    <td class="text-end fw-bold"><?= money($running) ?></td>
                </tr>
                <?php foreach ($entries as $en):
                    $running += ($en['in'] - $en['out']);
                ?>
                <tr>
                    <td><?= e($en['date']) ?></td>
                    <td>
                        <div class="fw-semibold"><?= e($en['type']) ?></div>
                        <div class="small text-muted"><?= e($en['desc']) ?></div>
                    </td>
                    <td><a href="<?= e($en['link']) ?>" class="text-decoration-none"><?= e($en['ref']) ?></a></td>
                    <td class="text-end text-success fw-semibold"><?= $en['in'] > 0 ? money($en['in']) : '-' ?></td>
                    <td class="text-end text-danger fw-semibold"><?= $en['out'] > 0 ? money($en['out']) : '-' ?></td>
                    <td class="text-end fw-bold"><?= money($running) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
