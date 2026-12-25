<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM suppliers WHERE id = ?");
$stmt->execute([$id]);
$sup = $stmt->fetch();

if (!$sup) {
    set_flash('danger', 'Supplier not found.');
    redirect('suppliers.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pay_supplier'])) {
    $amount = (float)$_POST['amount'];
    $date = $_POST['payment_date'] ?: date('Y-m-d');
    $method = trim($_POST['payment_method'] ?? 'Cash');
    $accountId = !empty($_POST['account_id']) ? (int)$_POST['account_id'] : null;
    $notes = trim($_POST['notes'] ?? '');

    if ($amount > 0) {
        $payNo = generate_code($pdo, 'payments', 'payment_no', 'PAY');
        $pdo->prepare("INSERT INTO payments (payment_no, party_type, party_id, payment_date, amount, payment_method, account_id, notes) VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$payNo, 'supplier', $id, $date, $amount, $method, $accountId, $notes]);
        recalculate_supplier_balance($pdo, $id);
        if ($accountId) recalculate_account_balance($pdo, $accountId);
        set_flash('success', "Payment {$payNo} recorded.");
    }
    redirect("supplier_ledger.php?id={$id}");
}

$entries = [];
$purs = $pdo->prepare("SELECT id, purchase_no as ref, purchase_date as dt, grand_total, paid_amount FROM purchases WHERE supplier_id = ?");
$purs->execute([$id]);
foreach ($purs->fetchAll() as $p) {
    $entries[] = [
        'date' => $p['dt'],
        'type' => 'Purchase Bill',
        'ref' => $p['ref'],
        'desc' => "Bill Total: " . money($p['grand_total']) . ($p['paid_amount'] > 0 ? " | Paid: " . money($p['paid_amount']) : ''),
        'credit' => (float)$p['grand_total'],
        'debit' => (float)$p['paid_amount'],
        'link' => "purchase_form.php?edit_id={$p['id']}"
    ];
}

$pays = $pdo->prepare("SELECT id, payment_no as ref, payment_date as dt, amount, payment_method, notes FROM payments WHERE party_type='supplier' AND party_id=?");
$pays->execute([$id]);
foreach ($pays->fetchAll() as $p) {
    $entries[] = [
        'date' => $p['dt'],
        'type' => 'Payment Paid',
        'ref' => $p['ref'],
        'desc' => $p['payment_method'] . ($p['notes'] ? " - {$p['notes']}" : ''),
        'credit' => 0,
        'debit' => (float)$p['amount'],
        'link' => "payments.php?type=supplier"
    ];
}

usort($entries, fn($a, $b) => strcmp($a['date'], $b['date']));

$pageTitle = "Supplier Khata: {$sup['name']}";
include 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <a href="suppliers.php" class="btn btn-sm btn-outline-secondary">&larr; All Suppliers</a>
    <div class="d-flex gap-2">
        <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#paySupModal"><i class="bi bi-cash-coin me-1"></i> Pay Supplier</button>
        <button class="btn btn-sm btn-outline-dark" onclick="window.print()"><i class="bi bi-printer me-1"></i> Print Khata</button>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="fw-bold mb-1"><?= e($sup['name']) ?> <?= $sup['company_name'] ? "<small class='text-muted'>({$sup['company_name']})</small>" : '' ?></h5>
            <div class="small text-muted"><?= e($sup['phone']) ?> | <?= e($sup['address']) ?></div>
        </div>
        <div class="text-end">
            <div class="small text-muted">Payable Balance</div>
            <div class="fs-4 fw-bold <?= $sup['current_balance'] > 0 ? 'text-danger' : 'text-success' ?>"><?= money($sup['current_balance']) ?></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Particulars</th>
                    <th>Ref #</th>
                    <th class="text-end">Purchase (+)</th>
                    <th class="text-end">Paid (-)</th>
                    <th class="text-end">Running Payable</th>
                </tr>
            </thead>
            <tbody>
                <?php $running = (float)$sup['opening_balance']; ?>
                <tr class="table-light">
                    <td>-</td>
                    <td colspan="2" class="fw-semibold">Opening Balance</td>
                    <td class="text-end">-</td>
                    <td class="text-end">-</td>
                    <td class="text-end fw-bold"><?= money($running) ?></td>
                </tr>
                <?php foreach ($entries as $en):
                    $running += ($en['credit'] - $en['debit']);
                ?>
                <tr>
                    <td><?= e($en['date']) ?></td>
                    <td>
                        <div class="fw-semibold"><?= e($en['type']) ?></div>
                        <div class="small text-muted"><?= e($en['desc']) ?></div>
                    </td>
                    <td><a href="<?= e($en['link']) ?>" class="text-decoration-none"><?= e($en['ref']) ?></a></td>
                    <td class="text-end text-danger"><?= $en['credit'] > 0 ? money($en['credit']) : '-' ?></td>
                    <td class="text-end text-success"><?= $en['debit'] > 0 ? money($en['debit']) : '-' ?></td>
                    <td class="text-end fw-bold"><?= money($running) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="paySupModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Pay Supplier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="pay_supplier" value="1">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Amount *</label>
                    <input type="number" step="0.01" name="amount" class="form-control" required value="<?= max(0, (float)$sup['current_balance']) ?>">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Date</label>
                    <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Method</label>
                    <select name="payment_method" id="slPayMethod" class="form-select" onchange="syncAccountByPaymentMethod(this.value, 'slAccountId')">
                        <?php foreach (get_payment_methods(false) as $pm): ?>
                            <option value="<?= $pm ?>"><?= $pm ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Account</label>
                    <select name="account_id" id="slAccountId" class="form-select" required>
                        <?php foreach (get_accounts($pdo) as $acc): ?>
                            <option value="<?= $acc['id'] ?>" data-type="<?= e($acc['account_type']) ?>"><?= e($acc['account_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Notes</label>
                    <input type="text" name="notes" class="form-control" placeholder="Optional">
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary w-100">Save Payment</button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
