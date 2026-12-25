<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$pageTitle = 'Customer Khata (Accounts)';

if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $pdo->prepare("DELETE FROM payments WHERE party_type='customer' AND party_id=?")->execute([$id]);
    $pdo->prepare("DELETE FROM customers WHERE id=?")->execute([$id]);
    set_flash('success', 'Customer deleted.');
    redirect('customers.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_customer'])) {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name']);
    $shop = trim($_POST['shop_name']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    $type = in_array($_POST['customer_type'], ['retail','wholesale','mechanic']) ? $_POST['customer_type'] : 'retail';
    $opening = (float)($_POST['opening_balance'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');

    if ($id > 0) {
        $pdo->prepare("UPDATE customers SET name=?, shop_name=?, phone=?, address=?, customer_type=?, opening_balance=?, notes=? WHERE id=?")
            ->execute([$name, $shop, $phone, $address, $type, $opening, $notes, $id]);
        recalculate_customer_balance($pdo, $id);
        set_flash('success', 'Customer updated successfully.');
    } else {
        $pdo->prepare("INSERT INTO customers (name, shop_name, phone, address, customer_type, opening_balance, current_balance, notes) VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$name, $shop, $phone, $address, $type, $opening, $opening, $notes]);
        set_flash('success', 'Customer added successfully.');
    }
    redirect('customers.php');
}

$search = trim($_GET['q'] ?? '');
$sql = "SELECT * FROM customers";
$params = [];
if ($search !== '') {
    $sql .= " WHERE name LIKE ? OR shop_name LIKE ? OR phone LIKE ?";
    $like = "%{$search}%";
    $params = [$like, $like, $like];
}
$sql .= " ORDER BY current_balance DESC, name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();

include 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="GET" class="d-flex gap-2">
        <input type="text" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="Search customer / phone...">
        <button class="btn btn-sm btn-primary">Search</button>
    </form>
    <button class="btn btn-primary btn-sm" onclick="openCustModal()"><i class="bi bi-person-plus me-1"></i> Add Customer</button>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Customer / Workshop</th>
                    <th>Type</th>
                    <th>Phone</th>
                    <th>Current Khata Balance</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$customers): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No customers found.</td></tr>
                <?php endif; ?>
                <?php foreach ($customers as $c): ?>
                <tr>
                    <td>
                        <div class="fw-bold"><?= e($c['name']) ?></div>
                        <?php if ($c['shop_name']): ?><div class="small text-muted"><?= e($c['shop_name']) ?></div><?php endif; ?>
                    </td>
                    <td><span class="badge bg-<?= $c['customer_type'] === 'retail' ? 'secondary' : ($c['customer_type'] === 'wholesale' ? 'primary' : 'info') ?>"><?= ucfirst(e($c['customer_type'])) ?></span></td>
                    <td><?= e($c['phone']) ?></td>
                    <td>
                        <span class="fw-bold fs-6 <?= $c['current_balance'] > 0 ? 'text-danger' : 'text-success' ?>">
                            <?= money($c['current_balance']) ?>
                        </span>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="customer_ledger.php?id=<?= $c['id'] ?>" class="btn btn-sm btn-outline-dark" title="View Khata"><i class="bi bi-journal-text me-1"></i>Khata</a>
                        <button class="btn btn-sm btn-outline-primary" title="Edit" onclick='openCustModal(<?= json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
                        <a href="customers.php?delete=<?= $c['id'] ?>" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return confirm('Delete this customer?')"><i class="bi bi-trash"></i></a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add/Edit Customer Modal -->
<div class="modal fade" id="custModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="custModalTitle">Add Customer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="save_customer" value="1">
                <input type="hidden" name="id" id="custId" value="0">
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Customer Name *</label>
                        <input type="text" name="name" id="custName" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Shop / Workshop Name</label>
                        <input type="text" name="shop_name" id="custShop" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Phone</label>
                        <input type="text" name="phone" id="custPhone" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Customer Type</label>
                        <select name="customer_type" id="custType" class="form-select">
                            <option value="retail">Retail</option>
                            <option value="wholesale">Wholesale</option>
                            <option value="mechanic">Mechanic / Dealer</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Opening Balance (Previous Udhaar)</label>
                        <input type="number" step="0.01" name="opening_balance" id="custOpening" class="form-control" value="0">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Address</label>
                        <input type="text" name="address" id="custAddress" class="form-control">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Notes</label>
                        <input type="text" name="notes" id="custNotes" class="form-control">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Customer</button>
            </div>
        </form>
    </div>
</div>

<script>
function openCustModal(c = null) {
    document.getElementById('custModalTitle').innerText = c ? 'Edit Customer' : 'Add Customer';
    document.getElementById('custId').value = c ? c.id : 0;
    document.getElementById('custName').value = c ? c.name : '';
    document.getElementById('custShop').value = c ? (c.shop_name || '') : '';
    document.getElementById('custPhone').value = c ? (c.phone || '') : '';
    document.getElementById('custType').value = c ? c.customer_type : 'retail';
    document.getElementById('custOpening').value = c ? c.opening_balance : 0;
    document.getElementById('custAddress').value = c ? (c.address || '') : '';
    document.getElementById('custNotes').value = c ? (c.notes || '') : '';
    new bootstrap.Modal(document.getElementById('custModal')).show();
}
</script>

<?php include 'includes/footer.php'; ?>
