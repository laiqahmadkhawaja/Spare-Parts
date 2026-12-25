<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$id = (int)($_GET['id'] ?? 0);
$product = [
    'part_number' => '',
    'alt_part_number' => '',
    'barcode' => '',
    'name' => '',
    'brand' => '',
    'company_id' => '',
    'category_id' => '',
    'vehicle_compatibility' => '',
    'rack_location' => '',
    'unit' => 'Pcs',
    'purchase_price' => 0,
    'retail_price' => 0,
    'wholesale_price' => 0,
    'mechanic_price' => 0,
    'stock_qty' => 0,
    'min_stock_alert' => 5,
    'notes' => ''
];

if ($id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        $product = $row;
    } else {
        set_flash('danger', 'Spare part not found.');
        redirect('products.php');
    }
}

$pageTitle = $id > 0 ? 'Edit Spare Part' : 'Add New Spare Part';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $compId = !empty($_POST['company_id']) ? (int)$_POST['company_id'] : null;
    $brandName = '';
    if ($compId) {
        $cStmt = $pdo->prepare("SELECT name FROM companies WHERE id = ?");
        $cStmt->execute([$compId]);
        $brandName = $cStmt->fetchColumn() ?: '';
    }
    $data = [
        trim($_POST['part_number']),
        trim($_POST['alt_part_number']),
        trim($_POST['barcode']),
        trim($_POST['name']),
        $brandName,
        $compId,
        $_POST['category_id'] ?: null,
        trim($_POST['vehicle_compatibility']),
        trim($_POST['rack_location']),
        trim($_POST['unit']) ?: 'Pcs',
        (float)$_POST['purchase_price'],
        (float)$_POST['retail_price'],
        (float)$_POST['wholesale_price'],
        (float)$_POST['mechanic_price'],
        (float)$_POST['stock_qty'],
        (float)$_POST['min_stock_alert'],
        trim($_POST['notes'])
    ];

    if ($id > 0) {
        $data[] = $id;
        $sql = "UPDATE products SET part_number=?, alt_part_number=?, barcode=?, name=?, brand=?, company_id=?, category_id=?, vehicle_compatibility=?, rack_location=?, unit=?, purchase_price=?, retail_price=?, wholesale_price=?, mechanic_price=?, stock_qty=?, min_stock_alert=?, notes=? WHERE id=?";
        $pdo->prepare($sql)->execute($data);
        set_flash('success', 'Spare part updated successfully.');
    } else {
        $sql = "INSERT INTO products (part_number, alt_part_number, barcode, name, brand, company_id, category_id, vehicle_compatibility, rack_location, unit, purchase_price, retail_price, wholesale_price, mechanic_price, stock_qty, min_stock_alert, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
        $pdo->prepare($sql)->execute($data);
        set_flash('success', 'New spare part added successfully.');
    }
    redirect('products.php');
}

$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();
$companies = $pdo->query("SELECT * FROM companies ORDER BY name")->fetchAll();
include 'includes/header.php';
?>

<div class="card">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold"><?= e($pageTitle) ?></h6>
        <a href="products.php" class="btn btn-sm btn-outline-secondary">&larr; Back to Inventory</a>
    </div>
    <div class="card-body">
        <form method="POST">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Part Name *</label>
                    <input type="text" name="name" class="form-control" required value="<?= e($product['name']) ?>" placeholder="e.g. Honda CD70 Clutch Plate Set">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">OEM / Part Number *</label>
                    <input type="text" name="part_number" class="form-control" required value="<?= e($product['part_number']) ?>" placeholder="e.g. 22201-GB4-680">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Alternate / Cross-Ref #</label>
                    <input type="text" name="alt_part_number" class="form-control" value="<?= e($product['alt_part_number']) ?>" placeholder="e.g. ALT-CD70-CP">
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold">Company / Brand <a href="companies.php" class="small text-decoration-none">(+ Manage)</a></label>
                    <select name="company_id" class="form-select">
                        <option value="">-- Select Company --</option>
                        <?php foreach ($companies as $comp): ?>
                            <option value="<?= $comp['id'] ?>" <?= $product['company_id'] == $comp['id'] ? 'selected' : '' ?>><?= e($comp['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Category</label>
                    <select name="category_id" class="form-select">
                        <option value="">-- Select Category --</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= $c['id'] ?>" <?= $product['category_id'] == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Rack / Shelf / Bin Location</label>
                    <input type="text" name="rack_location" class="form-control" value="<?= e($product['rack_location']) ?>" placeholder="e.g. Rack A-2, Bin 4">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Barcode / SKU</label>
                    <input type="text" name="barcode" class="form-control" value="<?= e($product['barcode']) ?>" placeholder="Scan or type barcode">
                </div>

                <div class="col-md-8">
                    <label class="form-label fw-semibold">Vehicle Compatibility / Fitment</label>
                    <input type="text" name="vehicle_compatibility" class="form-control" value="<?= e($product['vehicle_compatibility']) ?>" placeholder="e.g. Honda CD 70 (1990-2026), Unique 70, Super Power">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Unit</label>
                    <select name="unit" class="form-select">
                        <?php foreach (['Pcs','Set','Pair','Kit','Bottle','Box','Liter','Meter'] as $u): ?>
                            <option value="<?= $u ?>" <?= $product['unit'] === $u ? 'selected' : '' ?>><?= $u ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12"><hr class="my-1"><h6 class="fw-bold text-primary mb-0">Multiple Price Tiers & Stock</h6></div>

                <div class="col-6 col-md-3">
                    <label class="form-label fw-semibold">Purchase Cost</label>
                    <input type="number" step="0.01" name="purchase_price" class="form-control" required value="<?= (float)$product['purchase_price'] ?>">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label fw-semibold text-success">Retail Rate</label>
                    <input type="number" step="0.01" name="retail_price" class="form-control" required value="<?= (float)$product['retail_price'] ?>">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label fw-semibold text-primary">Wholesale Rate</label>
                    <input type="number" step="0.01" name="wholesale_price" class="form-control" required value="<?= (float)$product['wholesale_price'] ?>">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label fw-semibold text-info">Mechanic / Dealer Rate</label>
                    <input type="number" step="0.01" name="mechanic_price" class="form-control" required value="<?= (float)$product['mechanic_price'] ?>">
                </div>

                <div class="col-6 col-md-3">
                    <label class="form-label fw-semibold">Current Stock Qty</label>
                    <input type="number" step="0.01" name="stock_qty" class="form-control" required value="<?= (float)$product['stock_qty'] ?>">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label fw-semibold">Min Stock Alert</label>
                    <input type="number" step="0.01" name="min_stock_alert" class="form-control" required value="<?= (float)$product['min_stock_alert'] ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Notes</label>
                    <input type="text" name="notes" class="form-control" value="<?= e($product['notes']) ?>" placeholder="Optional notes">
                </div>
            </div>

            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary px-4"><i class="bi bi-check-lg me-1"></i> Save Spare Part</button>
                <a href="products.php" class="btn btn-light">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
