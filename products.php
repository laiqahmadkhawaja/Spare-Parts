<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$pageTitle = 'Spare Parts Inventory';

// Handle Delete Product
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
    $stmt->execute([$id]);
    set_flash('success', 'Spare part deleted successfully.');
    redirect('products.php');
}

// Handle Quick Stock Adjustment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['adjust_stock'])) {
    $prodId = (int)$_POST['product_id'];
    $qtyChange = (float)$_POST['qty_change'];
    $reason = trim($_POST['reason'] ?? 'Manual Adjustment');
    $adjDate = $_POST['adjustment_date'] ?: date('Y-m-d');

    if ($prodId && $qtyChange != 0) {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE products SET stock_qty = stock_qty + ? WHERE id = ?")->execute([$qtyChange, $prodId]);
        $pdo->prepare("INSERT INTO stock_adjustments (product_id, adjustment_date, qty_change, reason) VALUES (?,?,?,?)")
            ->execute([$prodId, $adjDate, $qtyChange, $reason]);
        $pdo->commit();
        set_flash('success', 'Stock adjusted successfully.');
    }
    redirect('products.php');
}

// Handle Add Category
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_category'])) {
    $catName = trim($_POST['category_name'] ?? '');
    if ($catName !== '') {
        $pdo->prepare("INSERT IGNORE INTO categories (name) VALUES (?)")->execute([$catName]);
        set_flash('success', "Category '{$catName}' added.");
    }
    redirect('products.php');
}

$search = trim($_GET['q'] ?? '');
$catFilter = (int)($_GET['category'] ?? 0);
$compFilter = (int)($_GET['company'] ?? 0);
$lowStock = isset($_GET['low_stock']) ? 1 : 0;

$where = [];
$params = [];
if ($search !== '') {
    $where[] = "(p.name LIKE ? OR p.part_number LIKE ? OR p.alt_part_number LIKE ? OR p.barcode LIKE ? OR p.vehicle_compatibility LIKE ? OR p.brand LIKE ? OR comp.name LIKE ? OR p.rack_location LIKE ?)";
    $like = "%{$search}%";
    $params = array_merge($params, array_fill(0, 8, $like));
}
if ($catFilter > 0) {
    $where[] = "p.category_id = ?";
    $params[] = $catFilter;
}
if ($compFilter > 0) {
    $where[] = "p.company_id = ?";
    $params[] = $compFilter;
}
if ($lowStock) {
    $where[] = "p.stock_qty <= p.min_stock_alert";
}

$sql = "SELECT p.*, c.name as category_name, COALESCE(comp.name, p.brand) as company_name FROM products p LEFT JOIN categories c ON p.category_id = c.id LEFT JOIN companies comp ON p.company_id = comp.id";
if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY p.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();
$companies = $pdo->query("SELECT * FROM companies ORDER BY name")->fetchAll();

include 'includes/header.php';
?>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Search Part / OEM # / Vehicle / Rack</label>
                <input type="text" name="q" value="<?= e($search) ?>" class="form-control" placeholder="e.g. CD70, 22201, Corolla...">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Company / Brand</label>
                <select name="company" class="form-select">
                    <option value="0">All Companies</option>
                    <?php foreach ($companies as $comp): ?>
                        <option value="<?= $comp['id'] ?>" <?= $compFilter == $comp['id'] ? 'selected' : '' ?>><?= e($comp['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Category</label>
                <select name="category" class="form-select">
                    <option value="0">All Categories</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= $catFilter == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="low_stock" value="1" id="lowStockChk" <?= $lowStock ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-semibold text-danger" for="lowStockChk">Low Stock Only</label>
                </div>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-search"></i> Filter</button>
                <a href="products.php" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-arrow-clockwise"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="text-muted small">Showing <strong><?= count($products) ?></strong> spare parts</div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#catModal">
            <i class="bi bi-tags me-1"></i> Add Category
        </button>
        <a href="product_form.php" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg me-1"></i> Add New Spare Part
        </a>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Part Name & Compatibility</th>
                    <th>Part # / Alt #</th>
                    <th>Rack / Brand</th>
                    <th>Purchase</th>
                    <th>Retail</th>
                    <th>Wholesale</th>
                    <th>Mechanic</th>
                    <th>Stock</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$products): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">No spare parts found.</td></tr>
                <?php endif; ?>
                <?php foreach ($products as $p): ?>
                <tr>
                    <td>
                        <div class="fw-bold"><?= e($p['name']) ?></div>
                        <div class="small text-muted">
                            <i class="bi bi-car-front me-1"></i><?= e($p['vehicle_compatibility'] ?: 'Universal') ?>
                            <?php if ($p['category_name']): ?>
                                <span class="badge bg-light text-dark border ms-1"><?= e($p['category_name']) ?></span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td>
                        <span class="fw-semibold text-primary"><?= e($p['part_number']) ?></span>
                        <?php if ($p['alt_part_number']): ?>
                            <div class="small text-muted">Alt: <?= e($p['alt_part_number']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($p['rack_location']): ?>
                            <span class="badge badge-rack"><?= e($p['rack_location']) ?></span>
                        <?php endif; ?>
                        <div class="small fw-semibold text-dark mt-1"><?= e($p['company_name'] ?: '-') ?></div>
                    </td>
                    <td><?= money($p['purchase_price']) ?></td>
                    <td class="fw-semibold text-success"><?= money($p['retail_price']) ?></td>
                    <td class="fw-semibold text-primary"><?= money($p['wholesale_price']) ?></td>
                    <td class="fw-semibold text-info"><?= money($p['mechanic_price']) ?></td>
                    <td>
                        <?php $isLow = $p['stock_qty'] <= $p['min_stock_alert']; ?>
                        <span class="badge bg-<?= $isLow ? 'danger' : 'success' ?> fs-6">
                            <?= (float)$p['stock_qty'] ?> <?= e($p['unit']) ?>
                        </span>
                    </td>
                    <td class="text-end text-nowrap">
                        <button class="btn btn-sm btn-outline-secondary" title="Adjust Stock"
                                onclick="openAdjustModal(<?= $p['id'] ?>, '<?= e(addslashes($p['name'])) ?>', <?= (float)$p['stock_qty'] ?>)">
                            <i class="bi bi-plus-slash-minus"></i>
                        </button>
                        <a href="product_form.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                            <i class="bi bi-pencil"></i>
                        </a>
                        <a href="products.php?delete=<?= $p['id'] ?>" class="btn btn-sm btn-outline-danger" title="Delete"
                           onclick="return confirm('Delete this spare part?')">
                            <i class="bi bi-trash"></i>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Stock Adjustment Modal -->
<div class="modal fade" id="adjustModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Quick Stock Adjustment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="adjust_stock" value="1">
                <input type="hidden" name="product_id" id="adjProductId">
                <div class="mb-2">
                    <strong id="adjProductName"></strong>
                    <div class="small text-muted">Current Stock: <span id="adjCurrentStock"></span></div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Quantity Change (+ to add, - to subtract)</label>
                    <input type="number" step="0.01" name="qty_change" class="form-control" required placeholder="e.g. 5 or -2">
                </div>
                <div class="mb-3">
                    <label class="form-label">Date</label>
                    <input type="date" name="adjustment_date" class="form-control" value="<?= date('Y-m-d') ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label">Reason</label>
                    <input type="text" name="reason" class="form-control" required placeholder="e.g. Damaged, Found in rack, Opening stock">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Stock</button>
            </div>
        </form>
    </div>
</div>

<!-- Add Category Modal -->
<div class="modal fade" id="catModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="add_category" value="1">
                <label class="form-label">Category Name</label>
                <input type="text" name="category_name" class="form-control" required placeholder="e.g. Suspension Parts">
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary w-100">Save Category</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAdjustModal(id, name, stock) {
    document.getElementById('adjProductId').value = id;
    document.getElementById('adjProductName').innerText = name;
    document.getElementById('adjCurrentStock').innerText = stock;
    new bootstrap.Modal(document.getElementById('adjustModal')).show();
}
</script>

<?php include 'includes/footer.php'; ?>
