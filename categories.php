<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$pageTitle = 'Categories (Parts & Expenses)';

// Delete Part Category
if (isset($_GET['del_part_cat'])) {
    $pdo->prepare("DELETE FROM categories WHERE id = ?")->execute([(int)$_GET['del_part_cat']]);
    set_flash('success', 'Spare part category deleted.');
    redirect('categories.php');
}

// Delete Expense Category
if (isset($_GET['del_exp_cat'])) {
    $pdo->prepare("DELETE FROM expense_categories WHERE id = ?")->execute([(int)$_GET['del_exp_cat']]);
    set_flash('success', 'Expense category deleted.');
    redirect('categories.php');
}

// Save Part Category
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_part_cat'])) {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    if ($name !== '') {
        try {
            if ($id > 0) {
                $pdo->prepare("UPDATE categories SET name = ? WHERE id = ?")->execute([$name, $id]);
                set_flash('success', 'Part category updated.');
            } else {
                $pdo->prepare("INSERT INTO categories (name) VALUES (?)")->execute([$name]);
                set_flash('success', 'Part category added.');
            }
        } catch (PDOException $e) {
            set_flash('danger', 'Category already exists.');
        }
    }
    redirect('categories.php');
}

// Save Expense Category
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_exp_cat'])) {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    if ($name !== '') {
        try {
            if ($id > 0) {
                $old = $pdo->prepare("SELECT name FROM expense_categories WHERE id = ?");
                $old->execute([$id]);
                $oldName = $old->fetchColumn();
                $pdo->prepare("UPDATE expense_categories SET name = ? WHERE id = ?")->execute([$name, $id]);
                if ($oldName) {
                    $pdo->prepare("UPDATE expenses SET category = ? WHERE category = ?")->execute([$name, $oldName]);
                }
                set_flash('success', 'Expense category updated.');
            } else {
                $pdo->prepare("INSERT INTO expense_categories (name) VALUES (?)")->execute([$name]);
                set_flash('success', 'Expense category added.');
            }
        } catch (PDOException $e) {
            set_flash('danger', 'Expense category already exists.');
        }
    }
    redirect('categories.php');
}

$partCats = $pdo->query("
    SELECT c.*, COUNT(p.id) AS parts_count, COALESCE(SUM(p.stock_qty), 0) AS total_qty
    FROM categories c
    LEFT JOIN products p ON p.category_id = c.id
    GROUP BY c.id
    ORDER BY c.name ASC
")->fetchAll();

$expCats = $pdo->query("
    SELECT ec.*, COUNT(e.id) AS exp_count, COALESCE(SUM(e.amount), 0) AS total_amount
    FROM expense_categories ec
    LEFT JOIN expenses e ON e.category = ec.name
    GROUP BY ec.id
    ORDER BY ec.name ASC
")->fetchAll();

include 'includes/header.php';
?>

<div class="row g-3">
    <!-- Spare Parts Categories -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold"><i class="bi bi-box-seam text-primary me-1"></i> Spare Parts Categories</h6>
                <button class="btn btn-primary btn-sm" onclick="openPartCatModal()"><i class="bi bi-plus-lg me-1"></i> Add</button>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Category Name</th>
                            <th class="text-center">Parts</th>
                            <th class="text-center">Stock Qty</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($partCats as $pc): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($pc['name']) ?></td>
                            <td class="text-center"><span class="badge bg-secondary"><?= (int)$pc['parts_count'] ?></span></td>
                            <td class="text-center"><span class="badge bg-primary"><?= (float)$pc['total_qty'] ?></span></td>
                            <td class="text-end text-nowrap">
                                <a href="products.php?category=<?= $pc['id'] ?>" class="btn btn-sm btn-outline-dark" title="View Parts"><i class="bi bi-eye"></i></a>
                                <button class="btn btn-sm btn-outline-primary" onclick='openPartCatModal(<?= json_encode($pc, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
                                <a href="categories.php?del_part_cat=<?= $pc['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this category?')"><i class="bi bi-trash"></i></a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Expense Categories -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold"><i class="bi bi-wallet2 text-danger me-1"></i> Expense Categories</h6>
                <button class="btn btn-danger btn-sm" onclick="openExpCatModal()"><i class="bi bi-plus-lg me-1"></i> Add</button>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Category Name</th>
                            <th class="text-center">Entries</th>
                            <th class="text-end">Total Spent</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($expCats as $ec): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($ec['name']) ?></td>
                            <td class="text-center"><span class="badge bg-secondary"><?= (int)$ec['exp_count'] ?></span></td>
                            <td class="text-end fw-semibold text-danger"><?= money($ec['total_amount']) ?></td>
                            <td class="text-end text-nowrap">
                                <a href="expenses.php?category=<?= urlencode($ec['name']) ?>" class="btn btn-sm btn-outline-dark" title="View Expenses"><i class="bi bi-eye"></i></a>
                                <button class="btn btn-sm btn-outline-primary" onclick='openExpCatModal(<?= json_encode($ec, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
                                <a href="categories.php?del_exp_cat=<?= $ec['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this expense category?')"><i class="bi bi-trash"></i></a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Part Category Modal -->
<div class="modal fade" id="partCatModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="partCatTitle">Add Part Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="save_part_cat" value="1">
                <input type="hidden" name="id" id="partCatId" value="0">
                <label class="form-label small fw-semibold">Category Name *</label>
                <input type="text" name="name" id="partCatName" class="form-control" required>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary w-100">Save</button>
            </div>
        </form>
    </div>
</div>

<!-- Expense Category Modal -->
<div class="modal fade" id="expCatModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="expCatTitle">Add Expense Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="save_exp_cat" value="1">
                <input type="hidden" name="id" id="expCatId" value="0">
                <label class="form-label small fw-semibold">Category Name *</label>
                <input type="text" name="name" id="expCatName" class="form-control" required>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-danger w-100">Save</button>
            </div>
        </form>
    </div>
</div>

<script>
function openPartCatModal(c = null) {
    document.getElementById('partCatTitle').innerText = c ? 'Edit Part Category' : 'Add Part Category';
    document.getElementById('partCatId').value = c ? c.id : 0;
    document.getElementById('partCatName').value = c ? c.name : '';
    new bootstrap.Modal(document.getElementById('partCatModal')).show();
}
function openExpCatModal(c = null) {
    document.getElementById('expCatTitle').innerText = c ? 'Edit Expense Category' : 'Add Expense Category';
    document.getElementById('expCatId').value = c ? c.id : 0;
    document.getElementById('expCatName').value = c ? c.name : '';
    new bootstrap.Modal(document.getElementById('expCatModal')).show();
}
</script>

<?php include 'includes/footer.php'; ?>
