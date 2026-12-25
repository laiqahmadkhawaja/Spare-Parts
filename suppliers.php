<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$pageTitle = 'Supplier Khata (Accounts)';

if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $pdo->prepare("DELETE FROM payments WHERE party_type='supplier' AND party_id=?")->execute([$id]);
    $pdo->prepare("DELETE FROM suppliers WHERE id=?")->execute([$id]);
    set_flash('success', 'Supplier deleted.');
    redirect('suppliers.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_supplier'])) {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name']);
    $company = trim($_POST['company_name']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    $opening = (float)($_POST['opening_balance'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');

    if ($id > 0) {
        $pdo->prepare("UPDATE suppliers SET name=?, company_name=?, phone=?, address=?, opening_balance=?, notes=? WHERE id=?")
            ->execute([$name, $company, $phone, $address, $opening, $notes, $id]);
        recalculate_supplier_balance($pdo, $id);
        set_flash('success', 'Supplier updated.');
    } else {
        $pdo->prepare("INSERT INTO suppliers (name, company_name, phone, address, opening_balance, current_balance, notes) VALUES (?,?,?,?,?,?,?)")
            ->execute([$name, $company, $phone, $address, $opening, $opening, $notes]);
        set_flash('success', 'Supplier added.');
    }
    redirect('suppliers.php');
}

$suppliers = $pdo->query("SELECT * FROM suppliers ORDER BY current_balance DESC, name ASC")->fetchAll();
include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="text-muted small">Manage spare parts distributors & payable balances</div>
    <button class="btn btn-primary btn-sm" onclick="openSupModal()"><i class="bi bi-plus-lg me-1"></i> Add Supplier</button>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Supplier / Company</th>
                    <th>Phone</th>
                    <th>Address</th>
                    <th>Payable Balance</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($suppliers as $s): ?>
                <tr>
                    <td>
                        <div class="fw-bold"><?= e($s['name']) ?></div>
                        <?php if ($s['company_name']): ?><div class="small text-muted"><?= e($s['company_name']) ?></div><?php endif; ?>
                    </td>
                    <td><?= e($s['phone']) ?></td>
                    <td class="small"><?= e($s['address']) ?></td>
                    <td><span class="fw-bold fs-6 <?= $s['current_balance'] > 0 ? 'text-danger' : 'text-success' ?>"><?= money($s['current_balance']) ?></span></td>
                    <td class="text-end text-nowrap">
                        <a href="supplier_ledger.php?id=<?= $s['id'] ?>" class="btn btn-sm btn-outline-dark"><i class="bi bi-journal-text me-1"></i>Khata</a>
                        <button class="btn btn-sm btn-outline-primary" onclick='openSupModal(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
                        <a href="suppliers.php?delete=<?= $s['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this supplier?')"><i class="bi bi-trash"></i></a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="supModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="supModalTitle">Add Supplier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="save_supplier" value="1">
                <input type="hidden" name="id" id="supId" value="0">
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Contact Name *</label>
                        <input type="text" name="name" id="supName" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Company / Agency</label>
                        <input type="text" name="company_name" id="supComp" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Phone</label>
                        <input type="text" name="phone" id="supPhone" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Opening Payable</label>
                        <input type="number" step="0.01" name="opening_balance" id="supOpening" class="form-control" value="0">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Address</label>
                        <input type="text" name="address" id="supAddress" class="form-control">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Notes</label>
                        <input type="text" name="notes" id="supNotes" class="form-control">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Supplier</button>
            </div>
        </form>
    </div>
</div>

<script>
function openSupModal(s = null) {
    document.getElementById('supModalTitle').innerText = s ? 'Edit Supplier' : 'Add Supplier';
    document.getElementById('supId').value = s ? s.id : 0;
    document.getElementById('supName').value = s ? s.name : '';
    document.getElementById('supComp').value = s ? (s.company_name || '') : '';
    document.getElementById('supPhone').value = s ? (s.phone || '') : '';
    document.getElementById('supOpening').value = s ? s.opening_balance : 0;
    document.getElementById('supAddress').value = s ? (s.address || '') : '';
    document.getElementById('supNotes').value = s ? (s.notes || '') : '';
    new bootstrap.Modal(document.getElementById('supModal')).show();
}
</script>

<?php include 'includes/footer.php'; ?>
