<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$pageTitle = 'Shop Expenses';

if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $old = $pdo->prepare("SELECT account_id FROM expenses WHERE id = ?");
    $old->execute([$id]);
    $oldAcc = $old->fetchColumn();
    $pdo->prepare("DELETE FROM expenses WHERE id = ?")->execute([$id]);
    if ($oldAcc) recalculate_account_balance($pdo, (int)$oldAcc);
    set_flash('success', 'Expense entry deleted.');
    redirect('expenses.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_expense'])) {
    $id = (int)($_POST['id'] ?? 0);
    $date = $_POST['expense_date'] ?: date('Y-m-d');
    $cat = trim($_POST['category']);
    $title = trim($_POST['title']);
    $amount = (float)$_POST['amount'];
    $method = trim($_POST['payment_method'] ?? 'Cash');
    $accountId = !empty($_POST['account_id']) ? (int)$_POST['account_id'] : null;
    $notes = trim($_POST['notes'] ?? '');

    $oldAcc = null;
    if ($id > 0) {
        $st = $pdo->prepare("SELECT account_id FROM expenses WHERE id = ?");
        $st->execute([$id]);
        $oldAcc = $st->fetchColumn();
        $pdo->prepare("UPDATE expenses SET expense_date=?, category=?, title=?, amount=?, payment_method=?, account_id=?, notes=? WHERE id=?")
            ->execute([$date, $cat, $title, $amount, $method, $accountId, $notes, $id]);
        set_flash('success', 'Expense updated.');
    } else {
        $pdo->prepare("INSERT INTO expenses (expense_date, category, title, amount, payment_method, account_id, notes) VALUES (?,?,?,?,?,?,?)")
            ->execute([$date, $cat, $title, $amount, $method, $accountId, $notes]);
        set_flash('success', 'Expense added.');
    }
    if ($oldAcc && (int)$oldAcc !== $accountId) recalculate_account_balance($pdo, (int)$oldAcc);
    if ($accountId) recalculate_account_balance($pdo, $accountId);
    redirect('expenses.php');
}

$catFilter = trim($_GET['category'] ?? '');
$where = '';
$params = [];
if ($catFilter !== '') {
    $where = "WHERE category = ?";
    $params[] = $catFilter;
}
$stmt = $pdo->prepare("SELECT * FROM expenses {$where} ORDER BY expense_date DESC, id DESC");
$stmt->execute($params);
$expenses = $stmt->fetchAll();
$totalExp = array_sum(array_column($expenses, 'amount'));

$expCategories = $pdo->query("SELECT * FROM expense_categories ORDER BY name ASC")->fetchAll();
$accounts = get_accounts($pdo);
$catSummary = $pdo->query("SELECT category, COUNT(*) as cnt, COALESCE(SUM(amount),0) as total FROM expenses GROUP BY category ORDER BY total DESC")->fetchAll();

include 'includes/header.php';
?>

<!-- Category-wise Expense Summary -->
<?php if ($catSummary): ?>
<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="expenses.php" class="badge text-decoration-none p-2 <?= $catFilter === '' ? 'bg-dark text-white' : 'bg-white text-dark border' ?>">
        All Categories
    </a>
    <?php foreach ($catSummary as $cs): ?>
        <a href="expenses.php?category=<?= urlencode($cs['category']) ?>"
           class="badge text-decoration-none p-2 <?= $catFilter === $cs['category'] ? 'bg-danger text-white' : 'bg-white text-dark border' ?>">
            <?= e($cs['category']) ?>: <strong><?= money($cs['total']) ?></strong> (<?= (int)$cs['cnt'] ?>)
        </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="fw-semibold">Total Expenses<?= $catFilter ? " (" . e($catFilter) . ")" : "" ?>: <span class="text-danger"><?= money($totalExp) ?></span></div>
    <div class="d-flex gap-2">
        <a href="categories.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-tags me-1"></i> Manage Categories</a>
        <button class="btn btn-danger btn-sm" onclick="openExpModal()"><i class="bi bi-plus-lg me-1"></i> Add Expense</button>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Category</th>
                    <th>Title / Description</th>
                    <th>Method</th>
                    <th>Amount</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$expenses): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No expenses recorded yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($expenses as $ex): ?>
                <tr>
                    <td><?= e($ex['expense_date']) ?></td>
                    <td><span class="badge bg-light text-dark border"><?= e($ex['category']) ?></span></td>
                    <td>
                        <div class="fw-semibold"><?= e($ex['title']) ?></div>
                        <?php if ($ex['notes']): ?><div class="small text-muted"><?= e($ex['notes']) ?></div><?php endif; ?>
                    </td>
                    <td><?= e($ex['payment_method']) ?></td>
                    <td class="fw-bold text-danger"><?= money($ex['amount']) ?></td>
                    <td class="text-end text-nowrap">
                        <button class="btn btn-sm btn-outline-primary" onclick='openExpModal(<?= json_encode($ex, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
                        <a href="expenses.php?delete=<?= $ex['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this expense?')"><i class="bi bi-trash"></i></a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="expModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="expModalTitle">Add Expense</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="save_expense" value="1">
                <input type="hidden" name="id" id="expId" value="0">
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Date</label>
                        <input type="date" name="expense_date" id="expDate" class="form-control" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Category</label>
                        <select name="category" id="expCat" class="form-select">
                            <?php foreach ($expCategories as $ec): ?>
                                <option value="<?= e($ec['name']) ?>"><?= e($ec['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Title / Description *</label>
                        <input type="text" name="title" id="expTitle" class="form-control" required placeholder="e.g. Monthly shop rent or Bilty charges">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Amount *</label>
                        <input type="number" step="0.01" name="amount" id="expAmount" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Payment Method</label>
                        <select name="payment_method" id="expMethod" class="form-select" onchange="syncAccountByPaymentMethod(this.value, 'expAccountId')">
                            <?php foreach (get_payment_methods(false) as $pm): ?>
                                <option value="<?= $pm ?>"><?= $pm ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Account</label>
                        <select name="account_id" id="expAccountId" class="form-select" required>
                            <?php foreach ($accounts as $acc): ?>
                                <option value="<?= $acc['id'] ?>" data-type="<?= e($acc['account_type']) ?>"><?= e($acc['account_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Notes</label>
                        <input type="text" name="notes" id="expNotes" class="form-control">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Save Expense</button>
            </div>
        </form>
    </div>
</div>

<script>
function openExpModal(ex = null) {
    document.getElementById('expModalTitle').innerText = ex ? 'Edit Expense' : 'Add Expense';
    document.getElementById('expId').value = ex ? ex.id : 0;
    document.getElementById('expDate').value = ex ? ex.expense_date : '<?= date('Y-m-d') ?>';
    document.getElementById('expCat').value = ex ? ex.category : 'Freight / Bilty';
    document.getElementById('expTitle').value = ex ? ex.title : '';
    document.getElementById('expAmount').value = ex ? ex.amount : '';
    document.getElementById('expMethod').value = ex ? ex.payment_method : 'Cash';
    if (ex && ex.account_id) {
        document.getElementById('expAccountId').value = ex.account_id;
    } else {
        syncAccountByPaymentMethod(document.getElementById('expMethod').value, 'expAccountId');
    }
    document.getElementById('expNotes').value = ex ? (ex.notes || '') : '';
    new bootstrap.Modal(document.getElementById('expModal')).show();
}
</script>

<?php include 'includes/footer.php'; ?>
