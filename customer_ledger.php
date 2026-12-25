<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->execute([$id]);
$cust = $stmt->fetch();

if (!$cust) {
    set_flash('danger', 'Customer not found.');
    redirect('customers.php');
}

// Handle Quick Receive Payment from Khata page
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['receive_payment'])) {
    $amount = (float)$_POST['amount'];
    $date = $_POST['payment_date'] ?: date('Y-m-d');
    $method = trim($_POST['payment_method'] ?? 'Cash');
    $accountId = !empty($_POST['account_id']) ? (int)$_POST['account_id'] : null;
    $notes = trim($_POST['notes'] ?? '');

    if ($amount > 0) {
        $payNo = generate_code($pdo, 'payments', 'payment_no', 'PAY');
        $pdo->prepare("INSERT INTO payments (payment_no, party_type, party_id, payment_date, amount, payment_method, account_id, notes) VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$payNo, 'customer', $id, $date, $amount, $method, $accountId, $notes]);
        recalculate_customer_balance($pdo, $id);
        if ($accountId) recalculate_account_balance($pdo, $accountId);
        set_flash('success', "Payment {$payNo} recorded.");
    }
    redirect("customer_ledger.php?id={$id}");
}

// Build chronological Khata entries
$entries = [];

// Sales
$sales = $pdo->prepare("SELECT id, invoice_no as ref, sale_date as dt, grand_total, paid_amount, notes FROM sales WHERE customer_id = ?");
$sales->execute([$id]);
foreach ($sales->fetchAll() as $s) {
    $entries[] = [
        'date' => $s['dt'],
        'type' => 'Sale Bill',
        'ref' => $s['ref'],
        'desc' => "Bill Total: " . money($s['grand_total']) . ($s['paid_amount'] > 0 ? " | Paid at counter: " . money($s['paid_amount']) : ''),
        'debit' => (float)$s['grand_total'],
        'credit' => (float)$s['paid_amount'],
        'link' => "pos.php?edit_id={$s['id']}"
    ];
}

// Payments
$pays = $pdo->prepare("SELECT id, payment_no as ref, payment_date as dt, amount, payment_method, notes FROM payments WHERE party_type='customer' AND party_id=?");
$pays->execute([$id]);
foreach ($pays->fetchAll() as $p) {
    $entries[] = [
        'date' => $p['dt'],
        'type' => 'Payment Received',
        'ref' => $p['ref'],
        'desc' => $p['payment_method'] . ($p['notes'] ? " - {$p['notes']}" : ''),
        'debit' => 0,
        'credit' => (float)$p['amount'],
        'link' => "payments.php?type=customer"
    ];
}

// Returns (credit_khata)
$rets = $pdo->prepare("SELECT id, return_no as ref, return_date as dt, total_amount, notes FROM sale_returns WHERE customer_id = ? AND refund_method = 'credit_khata'");
$rets->execute([$id]);
foreach ($rets->fetchAll() as $r) {
    $entries[] = [
        'date' => $r['dt'],
        'type' => 'Sale Return',
        'ref' => $r['ref'],
        'desc' => $r['notes'] ?: 'Returned items credited to Khata',
        'debit' => 0,
        'credit' => (float)$r['total_amount'],
        'link' => "sale_return.php?edit_id={$r['id']}"
    ];
}

usort($entries, fn($a, $b) => strcmp($a['date'], $b['date']));

$pageTitle = "Khata: {$cust['name']}";
include 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <a href="customers.php" class="btn btn-sm btn-outline-secondary">&larr; All Customers</a>
    <div class="d-flex gap-2">
        <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#payModal"><i class="bi bi-cash-coin me-1"></i> Receive Payment</button>
        <button class="btn btn-sm btn-outline-dark" onclick="window.print()"><i class="bi bi-printer me-1"></i> Print Khata</button>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="fw-bold mb-1"><?= e($cust['name']) ?> <?= $cust['shop_name'] ? "<small class='text-muted'>({$cust['shop_name']})</small>" : '' ?></h5>
            <div class="small text-muted"><?= e($cust['phone']) ?> | <?= e($cust['address']) ?> | Type: <?= ucfirst(e($cust['customer_type'])) ?></div>
        </div>
        <div class="text-end">
            <div class="small text-muted">Current Balance (Udhaar)</div>
            <div class="fs-4 fw-bold <?= $cust['current_balance'] > 0 ? 'text-danger' : 'text-success' ?>"><?= money($cust['current_balance']) ?></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Particulars / Type</th>
                    <th>Ref #</th>
                    <th class="text-end">Debit (Bill +)</th>
                    <th class="text-end">Credit (Paid -)</th>
                    <th class="text-end">Running Balance</th>
                </tr>
            </thead>
            <tbody>
                <?php $running = (float)$cust['opening_balance']; ?>
                <tr class="table-light">
                    <td>-</td>
                    <td colspan="2" class="fw-semibold">Opening Balance</td>
                    <td class="text-end">-</td>
                    <td class="text-end">-</td>
                    <td class="text-end fw-bold"><?= money($running) ?></td>
                </tr>
                <?php foreach ($entries as $en):
                    $running += ($en['debit'] - $en['credit']);
                ?>
                <tr>
                    <td><?= e($en['date']) ?></td>
                    <td>
                        <div class="fw-semibold"><?= e($en['type']) ?></div>
                        <div class="small text-muted"><?= e($en['desc']) ?></div>
                    </td>
                    <td><a href="<?= e($en['link']) ?>" class="text-decoration-none"><?= e($en['ref']) ?></a></td>
                    <td class="text-end text-danger"><?= $en['debit'] > 0 ? money($en['debit']) : '-' ?></td>
                    <td class="text-end text-success"><?= $en['credit'] > 0 ? money($en['credit']) : '-' ?></td>
                    <td class="text-end fw-bold"><?= money($running) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Receive Payment Modal -->
<div class="modal fade" id="payModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Receive Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="receive_payment" value="1">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Amount *</label>
                    <input type="number" step="0.01" name="amount" class="form-control" required value="<?= max(0, (float)$cust['current_balance']) ?>">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Date</label>
                    <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Method</label>
                    <select name="payment_method" id="clPayMethod" class="form-select" onchange="syncAccountByPaymentMethod(this.value, 'clAccountId')">
                        <?php foreach (get_payment_methods(false) as $pm): ?>
                            <option value="<?= $pm ?>"><?= $pm ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Account</label>
                    <select name="account_id" id="clAccountId" class="form-select" required>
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
                <button type="submit" class="btn btn-success w-100">Save Payment</button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
