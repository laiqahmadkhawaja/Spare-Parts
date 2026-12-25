<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$pageTitle = 'Payments (Customer & Supplier)';

if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $stmt = $pdo->prepare("SELECT * FROM payments WHERE id = ?");
    $stmt->execute([$id]);
    $pay = $stmt->fetch();
    if ($pay) {
        $pdo->prepare("DELETE FROM payments WHERE id = ?")->execute([$id]);
        if ($pay['party_type'] === 'customer') {
            recalculate_customer_balance($pdo, (int)$pay['party_id']);
        } else {
            recalculate_supplier_balance($pdo, (int)$pay['party_id']);
        }
        if (!empty($pay['account_id'])) {
            recalculate_account_balance($pdo, (int)$pay['account_id']);
        }
        set_flash('success', "Payment {$pay['payment_no']} deleted and Khata updated.");
    }
    redirect('payments.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_payment'])) {
    $id = (int)($_POST['id'] ?? 0);
    $partyType = $_POST['party_type'] === 'supplier' ? 'supplier' : 'customer';
    $partyId = (int)$_POST['party_id'];
    $date = $_POST['payment_date'] ?: date('Y-m-d');
    $amount = (float)$_POST['amount'];
    $method = trim($_POST['payment_method'] ?? 'Cash');
    $accountId = !empty($_POST['account_id']) ? (int)$_POST['account_id'] : null;
    $refNo = trim($_POST['reference_no'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    if ($partyId > 0 && $amount > 0) {
        $oldAccountId = null;
        if ($id > 0) {
            $old = $pdo->prepare("SELECT party_type, party_id, account_id FROM payments WHERE id = ?");
            $old->execute([$id]);
            $oldRow = $old->fetch();
            $oldAccountId = !empty($oldRow['account_id']) ? (int)$oldRow['account_id'] : null;

            $pdo->prepare("UPDATE payments SET party_type=?, party_id=?, payment_date=?, amount=?, payment_method=?, account_id=?, reference_no=?, notes=? WHERE id=?")
                ->execute([$partyType, $partyId, $date, $amount, $method, $accountId, $refNo, $notes, $id]);

            if ($oldRow) {
                $oldRow['party_type'] === 'customer'
                    ? recalculate_customer_balance($pdo, (int)$oldRow['party_id'])
                    : recalculate_supplier_balance($pdo, (int)$oldRow['party_id']);
            }
            set_flash('success', 'Payment updated & Khata recalculated.');
        } else {
            $payNo = generate_code($pdo, 'payments', 'payment_no', 'PAY');
            $pdo->prepare("INSERT INTO payments (payment_no, party_type, party_id, payment_date, amount, payment_method, account_id, reference_no, notes) VALUES (?,?,?,?,?,?,?,?,?)")
                ->execute([$payNo, $partyType, $partyId, $date, $amount, $method, $accountId, $refNo, $notes]);
            set_flash('success', "Payment {$payNo} recorded.");
        }

        if ($partyType === 'customer') {
            recalculate_customer_balance($pdo, $partyId);
        } else {
            recalculate_supplier_balance($pdo, $partyId);
        }
        if ($oldAccountId && $oldAccountId !== $accountId) {
            recalculate_account_balance($pdo, $oldAccountId);
        }
        if ($accountId) {
            recalculate_account_balance($pdo, $accountId);
        }
    }
    redirect('payments.php');
}

$typeFilter = $_GET['type'] ?? '';
$where = $typeFilter ? "WHERE p.party_type = " . $pdo->quote($typeFilter) : "";

$payments = $pdo->query("SELECT p.*, 
    CASE WHEN p.party_type='customer' THEN c.name ELSE s.name END as party_name
    FROM payments p
    LEFT JOIN customers c ON p.party_type='customer' AND p.party_id = c.id
    LEFT JOIN suppliers s ON p.party_type='supplier' AND p.party_id = s.id
    {$where}
    ORDER BY p.id DESC")->fetchAll();

$customers = $pdo->query("SELECT id, name, current_balance FROM customers ORDER BY name")->fetchAll();
$suppliers = $pdo->query("SELECT id, name, current_balance FROM suppliers ORDER BY name")->fetchAll();
$accounts = get_accounts($pdo);

include 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="btn-group btn-group-sm">
        <a href="payments.php" class="btn btn-<?= $typeFilter === '' ? 'primary' : 'outline-primary' ?>">All</a>
        <a href="payments.php?type=customer" class="btn btn-<?= $typeFilter === 'customer' ? 'primary' : 'outline-primary' ?>">Customer Receipts</a>
        <a href="payments.php?type=supplier" class="btn btn-<?= $typeFilter === 'supplier' ? 'primary' : 'outline-primary' ?>">Supplier Payments</a>
    </div>
    <button class="btn btn-success btn-sm" onclick="openPayModal()"><i class="bi bi-plus-lg me-1"></i> Record Payment</button>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Payment #</th>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Party Name</th>
                    <th>Method</th>
                    <th>Amount</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$payments): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No payment entries yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($payments as $p): ?>
                <tr>
                    <td class="fw-bold"><?= e($p['payment_no']) ?></td>
                    <td><?= e($p['payment_date']) ?></td>
                    <td>
                        <span class="badge bg-<?= $p['party_type'] === 'customer' ? 'success' : 'warning text-dark' ?>">
                            <?= $p['party_type'] === 'customer' ? 'Received (Customer)' : 'Paid (Supplier)' ?>
                        </span>
                    </td>
                    <td class="fw-semibold"><?= e($p['party_name']) ?></td>
                    <td><?= e($p['payment_method']) ?></td>
                    <td class="fw-bold"><?= money($p['amount']) ?></td>
                    <td class="text-end text-nowrap">
                        <button class="btn btn-sm btn-outline-primary" onclick='openPayModal(<?= json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
                        <a href="payments.php?delete=<?= $p['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this payment? Khata balance will be updated.')"><i class="bi bi-trash"></i></a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="payModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="payModalTitle">Record Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="save_payment" value="1">
                <input type="hidden" name="id" id="payId" value="0">
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Payment Type</label>
                        <select name="party_type" id="payPartyType" class="form-select" onchange="togglePartyList()">
                            <option value="customer">Customer (Receive Cash)</option>
                            <option value="supplier">Supplier (Pay Cash)</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Select Party *</label>
                        <select name="party_id" id="payPartyId" class="form-select" required></select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Amount *</label>
                        <input type="number" step="0.01" name="amount" id="payAmount" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Date</label>
                        <input type="date" name="payment_date" id="payDate" class="form-control" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Payment Method</label>
                        <select name="payment_method" id="payMethod" class="form-select" onchange="syncAccountByPaymentMethod(this.value, 'payAccountId')">
                            <?php foreach (get_payment_methods(false) as $pm): ?>
                                <option value="<?= $pm ?>"><?= $pm ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Account (Cash / JazzCash / Bank)</label>
                        <select name="account_id" id="payAccountId" class="form-select" required>
                            <?php foreach ($accounts as $acc): ?>
                                <option value="<?= $acc['id'] ?>" data-type="<?= e($acc['account_type']) ?>"><?= e($acc['account_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Reference #</label>
                        <input type="text" name="reference_no" id="payRef" class="form-control" placeholder="Cheque / Trx ID">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Notes</label>
                        <input type="text" name="notes" id="payNotes" class="form-control">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success">Save Payment</button>
            </div>
        </form>
    </div>
</div>

<script>
const customersList = <?= json_encode($customers) ?>;
const suppliersList = <?= json_encode($suppliers) ?>;

function togglePartyList(selectedId = null) {
    const type = document.getElementById('payPartyType').value;
    const sel = document.getElementById('payPartyId');
    const list = type === 'customer' ? customersList : suppliersList;
    sel.innerHTML = '';
    list.forEach(item => {
        const opt = document.createElement('option');
        opt.value = item.id;
        opt.text = `${item.name} (Bal: ${item.current_balance})`;
        if (selectedId && parseInt(selectedId) === parseInt(item.id)) opt.selected = true;
        sel.appendChild(opt);
    });
}

function openPayModal(p = null) {
    document.getElementById('payModalTitle').innerText = p ? 'Edit Payment' : 'Record Payment';
    document.getElementById('payId').value = p ? p.id : 0;
    document.getElementById('payPartyType').value = p ? p.party_type : '<?= $typeFilter === "supplier" ? "supplier" : "customer" ?>';
    togglePartyList(p ? p.party_id : null);
    document.getElementById('payAmount').value = p ? p.amount : '';
    document.getElementById('payDate').value = p ? p.payment_date : '<?= date('Y-m-d') ?>';
    document.getElementById('payMethod').value = p ? p.payment_method : 'Cash';
    if (p && p.account_id) {
        document.getElementById('payAccountId').value = p.account_id;
    } else {
        syncAccountByPaymentMethod(document.getElementById('payMethod').value, 'payAccountId');
    }
    document.getElementById('payRef').value = p ? (p.reference_no || '') : '';
    document.getElementById('payNotes').value = p ? (p.notes || '') : '';
    new bootstrap.Modal(document.getElementById('payModal')).show();
}
</script>

<?php include 'includes/footer.php'; ?>
