<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$pageTitle = 'Companies & Brand Stock';

if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $pdo->prepare("DELETE FROM companies WHERE id = ?")->execute([$id]);
    set_flash('success', 'Company deleted.');
    redirect('companies.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_company'])) {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    if ($name !== '') {
        try {
            if ($id > 0) {
                $pdo->prepare("UPDATE companies SET name = ?, notes = ? WHERE id = ?")->execute([$name, $notes, $id]);
                $pdo->prepare("UPDATE products SET brand = ? WHERE company_id = ?")->execute([$name, $id]);
                set_flash('success', 'Company updated successfully.');
            } else {
                $pdo->prepare("INSERT INTO companies (name, notes) VALUES (?, ?)")->execute([$name, $notes]);
                set_flash('success', 'Company added successfully.');
            }
        } catch (PDOException $e) {
            set_flash('danger', 'Company name already exists.');
        }
    }
    redirect('companies.php');
}

$companies = $pdo->query("
    SELECT c.*,
           COUNT(p.id) AS parts_count,
           COALESCE(SUM(p.stock_qty), 0) AS total_qty,
           COALESCE(SUM(p.stock_qty * p.purchase_price), 0) AS cost_value,
           COALESCE(SUM(p.stock_qty * p.retail_price), 0) AS retail_value
    FROM companies c
    LEFT JOIN products p ON p.company_id = c.id
    GROUP BY c.id
    ORDER BY cost_value DESC, c.name ASC
")->fetchAll();

include 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="text-muted small">Company-wise spare parts inventory & stock valuation</div>
    <button class="btn btn-primary btn-sm" onclick="openCompModal()"><i class="bi bi-plus-lg me-1"></i> Add Company</button>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Company / Brand</th>
                    <th class="text-center">Parts (SKUs)</th>
                    <th class="text-center">Total Stock Qty</th>
                    <th class="text-end">Stock Value (Cost)</th>
                    <th class="text-end">Stock Value (Retail)</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$companies): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No companies added yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($companies as $c): ?>
                <tr>
                    <td>
                        <div class="fw-bold"><?= e($c['name']) ?></div>
                        <?php if ($c['notes']): ?><div class="small text-muted"><?= e($c['notes']) ?></div><?php endif; ?>
                    </td>
                    <td class="text-center"><span class="badge bg-secondary"><?= (int)$c['parts_count'] ?></span></td>
                    <td class="text-center"><span class="badge bg-primary fs-6"><?= (float)$c['total_qty'] ?></span></td>
                    <td class="text-end fw-semibold"><?= money($c['cost_value']) ?></td>
                    <td class="text-end fw-semibold text-success"><?= money($c['retail_value']) ?></td>
                    <td class="text-end text-nowrap">
                        <a href="products.php?company=<?= $c['id'] ?>" class="btn btn-sm btn-outline-dark" title="View Parts"><i class="bi bi-box-seam me-1"></i>Parts</a>
                        <button class="btn btn-sm btn-outline-primary" title="Edit" onclick='openCompModal(<?= json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
                        <a href="companies.php?delete=<?= $c['id'] ?>" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return confirm('Delete this company? Parts will remain unlinked.')"><i class="bi bi-trash"></i></a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add/Edit Company Modal -->
<div class="modal fade" id="compModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="compModalTitle">Add Company</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="save_company" value="1">
                <input type="hidden" name="id" id="compId" value="0">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Company / Brand Name *</label>
                    <input type="text" name="name" id="compName" class="form-control" required placeholder="e.g. Atlas Honda, Crown Lifan">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Notes</label>
                    <input type="text" name="notes" id="compNotes" class="form-control" placeholder="Optional">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Company</button>
            </div>
        </form>
    </div>
</div>

<script>
function openCompModal(c = null) {
    document.getElementById('compModalTitle').innerText = c ? 'Edit Company' : 'Add Company';
    document.getElementById('compId').value = c ? c.id : 0;
    document.getElementById('compName').value = c ? c.name : '';
    document.getElementById('compNotes').value = c ? (c.notes || '') : '';
    new bootstrap.Modal(document.getElementById('compModal')).show();
}
</script>

<?php include 'includes/footer.php'; ?>
