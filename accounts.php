<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

// Ensure balances are up to date on first visit after migration
recalculate_all_accounts($pdo);

$pageTitle = 'Accounts (Cash, JazzCash, EasyPaisa, Bank)';

// Delete Account
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $pdo->prepare("DELETE FROM accounts WHERE id = ?")->execute([$id]);
    set_flash('success', 'Account deleted.');
    redirect('accounts.php');
}

// Delete Transfer
if (isset($_GET['del_transfer'])) {
    $tid = (int)$_GET['del_transfer'];
    $stmt = $pdo->prepare("SELECT from_account_id, to_account_id FROM account_transfers WHERE id = ?");
    $stmt->execute([$tid]);
    $tr = $stmt->fetch();
    if ($tr) {
        $pdo->prepare("DELETE FROM account_transfers WHERE id = ?")->execute([$tid]);
        recalculate_account_balance($pdo, (int)$tr['from_account_id']);
        recalculate_account_balance($pdo, (int)$tr['to_account_id']);
        set_flash('success', 'Transfer deleted and balances updated.');
    }
    redirect('accounts.php');
}

// Save Account (Add / Edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_account'])) {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['account_name']);
    $type = in_array($_POST['account_type'], ['Cash','JazzCash','EasyPaisa','Bank']) ? $_POST['account_type'] : 'Cash';
    $number = trim($_POST['account_number'] ?? '');
    $opening = (float)($_POST['opening_balance'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');

    if ($name !== '') {
        if ($id > 0) {
            $pdo->prepare("UPDATE accounts SET account_name=?, account_type=?, account_number=?, opening_balance=?, notes=? WHERE id=?")
                ->execute([$name, $type, $number, $opening, $notes, $id]);
            recalculate_account_balance($pdo, $id);
            set_flash('success', 'Account updated successfully.');
        } else {
            $pdo->prepare("INSERT INTO accounts (account_name, account_type, account_number, opening_balance, current_balance, notes) VALUES (?,?,?,?,?,?)")
                ->execute([$name, $type, $number, $opening, $opening, $notes]);
            set_flash('success', 'Account added successfully.');
        }
    }
    redirect('accounts.php');
}

// Save Transfer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_transfer'])) {
    $fromId = (int)$_POST['from_account_id'];
    $toId = (int)$_POST['to_account_id'];
    $amount = (float)$_POST['amount'];
    $date = $_POST['transfer_date'] ?: date('Y-m-d');
    $notes = trim($_POST['notes'] ?? '');

    if ($fromId && $toId && $fromId !== $toId && $amount > 0) {
        $pdo->prepare("INSERT INTO account_transfers (transfer_date, from_account_id, to_account_id, amount, notes) VALUES (?,?,?,?,?)")
            ->execute([$date, $fromId, $toId, $amount, $notes]);
        recalculate_account_balance($pdo, $fromId);
        recalculate_account_balance($pdo, $toId);
        set_flash('success', 'Amount transferred successfully.');
    } else {
        set_flash('danger', 'Please select two different accounts and a valid amount.');
    }
    redirect('accounts.php');
}

$accounts = get_accounts($pdo);
$totalBalance = array_sum(array_column($accounts, 'current_balance'));

$transfers = $pdo->query("
    SELECT t.*, fa.account_name AS from_name, ta.account_name AS to_name
    FROM account_transfers t
    JOIN accounts fa ON t.from_account_id = fa.id
    JOIN accounts ta ON t.to_account_id = ta.id
    ORDER BY t.transfer_date DESC, t.id DESC
    LIMIT 15
")->fetchAll();

include 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="fw-semibold">Total Available Cash & Bank Balance: <span class="text-primary fs-5"><?= money($totalBalance) ?></span></div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#transferModal"><i class="bi bi-arrow-left-right me-1"></i> Transfer Money</button>
        <button class="btn btn-primary btn-sm" onclick="openAccModal()"><i class="bi bi-plus-lg me-1"></i> Add Account</button>
    </div>
</div>

<!-- Account Cards -->
<div class="row g-3 mb-4">
    <?php foreach ($accounts as $acc):
        $badgeColor = match($acc['account_type']) {
            'Cash' => 'success',
            'JazzCash' => 'danger',
            'EasyPaisa' => 'success',
            'Bank' => 'primary',
            default => 'secondary'
        };
    ?>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="badge bg-<?= $badgeColor ?>"><?= e($acc['account_type']) ?></span>
                        <div class="btn-group btn-group-sm">
                            <button class="btn btn-link text-primary p-0 me-2" title="Edit" onclick='openAccModal(<?= json_encode($acc, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
                            <a href="accounts.php?delete=<?= $acc['id'] ?>" class="btn btn-link text-danger p-0" title="Delete" onclick="return confirm('Delete this account?')"><i class="bi bi-trash"></i></a>
                        </div>
                    </div>
                    <h6 class="fw-bold mb-0"><?= e($acc['account_name']) ?></h6>
                    <?php if ($acc['account_number']): ?>
                        <div class="small text-muted mb-2"><?= e($acc['account_number']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="border-top pt-2 mt-2 d-flex justify-content-between align-items-center">
                    <div>
                        <div class="small text-muted">Current Balance</div>
                        <div class="fs-5 fw-bold <?= $acc['current_balance'] >= 0 ? 'text-dark' : 'text-danger' ?>"><?= money($acc['current_balance']) ?></div>
                    </div>
                    <a href="account_ledger.php?id=<?= $acc['id'] ?>" class="btn btn-sm btn-outline-dark">Hisab &rarr;</a>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Recent Account Transfers -->
<div class="card">
    <div class="card-header bg-white py-3 fw-bold">
        <i class="bi bi-arrow-left-right text-primary me-1"></i> Recent Account Transfers (Cash / JazzCash / EasyPaisa / Bank)
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>From Account</th>
                    <th>To Account</th>
                    <th>Notes</th>
                    <th class="text-end">Amount</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$transfers): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No transfers recorded yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($transfers as $tr): ?>
                <tr>
                    <td><?= e($tr['transfer_date']) ?></td>
                    <td class="text-danger fw-semibold"><?= e($tr['from_name']) ?></td>
                    <td class="text-success fw-semibold"><?= e($tr['to_name']) ?></td>
                    <td class="small text-muted"><?= e($tr['notes']) ?></td>
                    <td class="text-end fw-bold"><?= money($tr['amount']) ?></td>
                    <td class="text-end">
                        <a href="accounts.php?del_transfer=<?= $tr['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this transfer?')"><i class="bi bi-trash"></i></a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add/Edit Account Modal -->
<div class="modal fade" id="accModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="accModalTitle">Add Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="save_account" value="1">
                <input type="hidden" name="id" id="accId" value="0">
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Account Name *</label>
                        <input type="text" name="account_name" id="accName" class="form-control" required placeholder="e.g. JazzCash Personal">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Account Type *</label>
                        <select name="account_type" id="accType" class="form-select">
                            <option value="Cash">Cash</option>
                            <option value="JazzCash">JazzCash</option>
                            <option value="EasyPaisa">EasyPaisa</option>
                            <option value="Bank">Bank</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Account / Mobile #</label>
                        <input type="text" name="account_number" id="accNum" class="form-control" placeholder="0300-XXXXXXX or IBAN">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Opening Balance</label>
                        <input type="number" step="0.01" name="opening_balance" id="accOpening" class="form-control" value="0">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Notes</label>
                        <input type="text" name="notes" id="accNotes" class="form-control">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Account</button>
            </div>
        </form>
    </div>
</div>

<!-- Transfer Modal -->
<div class="modal fade" id="transferModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Transfer Money Between Accounts</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="save_transfer" value="1">
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">From Account</label>
                        <select name="from_account_id" class="form-select" required>
                            <?php foreach ($accounts as $a): ?>
                                <option value="<?= $a['id'] ?>"><?= e($a['account_name']) ?> (<?= money($a['current_balance']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">To Account</label>
                        <select name="to_account_id" class="form-select" required>
                            <?php foreach ($accounts as $a): ?>
                                <option value="<?= $a['id'] ?>"><?= e($a['account_name']) ?> (<?= money($a['current_balance']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Amount *</label>
                        <input type="number" step="0.01" name="amount" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Date</label>
                        <input type="date" name="transfer_date" class="form-control" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Notes</label>
                        <input type="text" name="notes" class="form-control" placeholder="e.g. Cash deposited to JazzCash">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary w-100">Confirm Transfer</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAccModal(a = null) {
    document.getElementById('accModalTitle').innerText = a ? 'Edit Account' : 'Add Account';
    document.getElementById('accId').value = a ? a.id : 0;
    document.getElementById('accName').value = a ? a.account_name : '';
    document.getElementById('accType').value = a ? a.account_type : 'Cash';
    document.getElementById('accNum').value = a ? (a.account_number || '') : '';
    document.getElementById('accOpening').value = a ? a.opening_balance : 0;
    document.getElementById('accNotes').value = a ? (a.notes || '') : '';
    new bootstrap.Modal(document.getElementById('accModal')).show();
}
</script>

<?php include 'includes/footer.php'; ?>
