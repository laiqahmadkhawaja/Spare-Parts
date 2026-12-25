<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$editId = (int)($_GET['edit_id'] ?? 0);
$editPurchase = null;
$editItems = [];

if ($editId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM purchases WHERE id = ?");
    $stmt->execute([$editId]);
    $editPurchase = $stmt->fetch();
    if (!$editPurchase) {
        set_flash('danger', 'Purchase not found.');
        redirect('purchases.php');
    }
    $itStmt = $pdo->prepare("SELECT * FROM purchase_items WHERE purchase_id = ?");
    $itStmt->execute([$editId]);
    $editItems = $itStmt->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $supplierId = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;
    $purchaseDate = $_POST['purchase_date'] ?: date('Y-m-d');
    $discount = (float)($_POST['discount'] ?? 0);
    $freight = (float)($_POST['freight_charges'] ?? 0);
    $paidAmount = (float)($_POST['paid_amount'] ?? 0);
    $paymentMethod = trim($_POST['payment_method'] ?? 'Cash');
    $accountId = !empty($_POST['account_id']) ? (int)$_POST['account_id'] : null;
    $notes = trim($_POST['notes'] ?? '');

    $prodIds = $_POST['product_id'] ?? [];
    $qtys = $_POST['qty'] ?? [];
    $costs = $_POST['cost_price'] ?? [];

    $items = [];
    $subtotal = 0;
    foreach ($prodIds as $i => $pid) {
        $qty = (float)($qtys[$i] ?? 0);
        $cost = (float)($costs[$i] ?? 0);
        if ($pid && $qty > 0) {
            $line = $qty * $cost;
            $subtotal += $line;
            $items[] = ['product_id' => (int)$pid, 'qty' => $qty, 'cost_price' => $cost, 'total' => $line];
        }
    }

    if (empty($items)) {
        set_flash('danger', 'Please add at least one spare part.');
        redirect($editId ? "purchase_form.php?edit_id={$editId}" : 'purchase_form.php');
    }

    $grandTotal = max(0, $subtotal - $discount + $freight);
    $dueAmount = $grandTotal - $paidAmount;

    try {
        $pdo->beginTransaction();
        $oldSupplierId = null;
        $oldAccountId = null;

        if ($editId > 0 && $editPurchase) {
            $oldSupplierId = $editPurchase['supplier_id'] ? (int)$editPurchase['supplier_id'] : null;
            $oldAccountId = !empty($editPurchase['account_id']) ? (int)$editPurchase['account_id'] : null;
            $oldItems = $pdo->prepare("SELECT product_id, qty FROM purchase_items WHERE purchase_id = ?");
            $oldItems->execute([$editId]);
            $deduct = $pdo->prepare("UPDATE products SET stock_qty = stock_qty - ? WHERE id = ?");
            foreach ($oldItems->fetchAll() as $oi) {
                if ($oi['product_id']) $deduct->execute([(float)$oi['qty'], (int)$oi['product_id']]);
            }
            $pdo->prepare("DELETE FROM purchase_items WHERE purchase_id = ?")->execute([$editId]);
            $pdo->prepare("UPDATE purchases SET supplier_id=?, purchase_date=?, subtotal=?, discount=?, freight_charges=?, grand_total=?, paid_amount=?, due_amount=?, payment_method=?, account_id=?, notes=? WHERE id=?")
                ->execute([$supplierId, $purchaseDate, $subtotal, $discount, $freight, $grandTotal, $paidAmount, $dueAmount, $paymentMethod, $accountId, $notes, $editId]);
            $purId = $editId;
        } else {
            $purNo = generate_code($pdo, 'purchases', 'purchase_no', 'PUR');
            $pdo->prepare("INSERT INTO purchases (purchase_no, supplier_id, purchase_date, subtotal, discount, freight_charges, grand_total, paid_amount, due_amount, payment_method, account_id, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
                ->execute([$purNo, $supplierId, $purchaseDate, $subtotal, $discount, $freight, $grandTotal, $paidAmount, $dueAmount, $paymentMethod, $accountId, $notes]);
            $purId = (int)$pdo->lastInsertId();
        }

        $insItem = $pdo->prepare("INSERT INTO purchase_items (purchase_id, product_id, product_name, qty, cost_price, total) VALUES (?,?,?,?,?,?)");
        $addStock = $pdo->prepare("UPDATE products SET stock_qty = stock_qty + ?, purchase_price = ? WHERE id = ?");
        $nameStmt = $pdo->prepare("SELECT name FROM products WHERE id = ?");

        foreach ($items as $it) {
            $nameStmt->execute([$it['product_id']]);
            $pName = $nameStmt->fetchColumn() ?: 'Spare Part';
            $insItem->execute([$purId, $it['product_id'], $pName, $it['qty'], $it['cost_price'], $it['total']]);
            $addStock->execute([$it['qty'], $it['cost_price'], $it['product_id']]);
        }

        if ($oldSupplierId && $oldSupplierId !== $supplierId) {
            recalculate_supplier_balance($pdo, $oldSupplierId);
        }
        if ($supplierId) {
            recalculate_supplier_balance($pdo, $supplierId);
        }
        if ($oldAccountId && $oldAccountId !== $accountId) {
            recalculate_account_balance($pdo, $oldAccountId);
        }
        if ($accountId) {
            recalculate_account_balance($pdo, $accountId);
        }

        $pdo->commit();
        set_flash('success', $editId ? 'Purchase updated!' : 'Purchase saved & stock added.');
        redirect('purchases.php');
    } catch (Exception $e) {
        $pdo->rollBack();
        set_flash('danger', 'Error: ' . $e->getMessage());
    }
}

$pageTitle = $editId ? "Edit Purchase ({$editPurchase['purchase_no']})" : 'New Purchase (Stock-In)';
$products = $pdo->query("SELECT id, name, part_number, purchase_price FROM products ORDER BY name")->fetchAll();
$suppliers = $pdo->query("SELECT id, name, company_name FROM suppliers ORDER BY name")->fetchAll();
$accounts = get_accounts($pdo);

include 'includes/header.php';
?>

<div class="card">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold"><?= e($pageTitle) ?></h6>
        <a href="purchases.php" class="btn btn-sm btn-outline-secondary">&larr; Back to Purchases</a>
    </div>
    <div class="card-body">
        <form method="POST">
            <div class="row g-3 mb-3">
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Supplier</label>
                    <select name="supplier_id" class="form-select">
                        <option value="">Cash Supplier (No Khata)</option>
                        <?php foreach ($suppliers as $s): ?>
                            <option value="<?= $s['id'] ?>" <?= ($editPurchase && $editPurchase['supplier_id'] == $s['id']) ? 'selected' : '' ?>>
                                <?= e($s['name']) ?> <?= $s['company_name'] ? "({$s['company_name']})" : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Purchase Date</label>
                    <input type="date" name="purchase_date" class="form-control" value="<?= e($editPurchase['purchase_date'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Payment Method</label>
                    <select name="payment_method" id="purPayMethod" class="form-select" onchange="syncAccountByPaymentMethod(this.value, 'purAccountId')">
                        <?php foreach (get_payment_methods(true) as $pm): ?>
                            <option value="<?= $pm ?>" <?= ($editPurchase['payment_method'] ?? 'Cash') === $pm ? 'selected' : '' ?>><?= $pm ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Paid From Account</label>
                    <select name="account_id" id="purAccountId" class="form-select">
                        <option value="">-- None --</option>
                        <?php foreach ($accounts as $acc): ?>
                            <option value="<?= $acc['id'] ?>" data-type="<?= e($acc['account_type']) ?>" <?= (($editPurchase['account_id'] ?? '') == $acc['id']) ? 'selected' : '' ?>><?= e($acc['account_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="table-responsive mb-3">
                <table class="table table-bordered align-middle" id="purTable">
                    <thead>
                        <tr>
                            <th>Spare Part</th>
                            <th style="width:120px;">Qty</th>
                            <th style="width:150px;">Unit Cost</th>
                            <th style="width:140px;">Line Total</th>
                            <th style="width:45px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($editItems): ?>
                            <?php foreach ($editItems as $ei): ?>
                            <tr>
                                <td>
                                    <select name="product_id[]" class="form-select form-select-sm" onchange="onProdSelect(this)">
                                        <?php foreach ($products as $p): ?>
                                            <option value="<?= $p['id'] ?>" data-cost="<?= (float)$p['purchase_price'] ?>" <?= $ei['product_id'] == $p['id'] ? 'selected' : '' ?>>
                                                <?= e($p['name']) ?> (<?= e($p['part_number']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="number" step="0.01" name="qty[]" class="form-control form-control-sm qty-in" value="<?= (float)$ei['qty'] ?>" oninput="calcPurchase()"></td>
                                <td><input type="number" step="0.01" name="cost_price[]" class="form-control form-control-sm cost-in" value="<?= (float)$ei['cost_price'] ?>" oninput="calcPurchase()"></td>
                                <td class="fw-semibold line-total"><?= (float)$ei['total'] ?></td>
                                <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove(); calcPurchase();"><i class="bi bi-x"></i></button></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td>
                                    <select name="product_id[]" class="form-select form-select-sm" onchange="onProdSelect(this)">
                                        <option value="">-- Select Spare Part --</option>
                                        <?php foreach ($products as $p): ?>
                                            <option value="<?= $p['id'] ?>" data-cost="<?= (float)$p['purchase_price'] ?>"><?= e($p['name']) ?> (<?= e($p['part_number']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="number" step="0.01" name="qty[]" class="form-control form-control-sm qty-in" value="1" oninput="calcPurchase()"></td>
                                <td><input type="number" step="0.01" name="cost_price[]" class="form-control form-control-sm cost-in" value="0" oninput="calcPurchase()"></td>
                                <td class="fw-semibold line-total">0</td>
                                <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove(); calcPurchase();"><i class="bi bi-x"></i></button></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="addPurRow()">+ Add Another Part</button>
            </div>

            <div class="row g-3 bg-light p-3 rounded mb-3">
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">Discount</label>
                    <input type="number" step="0.01" name="discount" id="purDiscount" class="form-control" value="<?= (float)($editPurchase['discount'] ?? 0) ?>" oninput="calcPurchase()">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">Freight / Bilty</label>
                    <input type="number" step="0.01" name="freight_charges" id="purFreight" class="form-control" value="<?= (float)($editPurchase['freight_charges'] ?? 0) ?>" oninput="calcPurchase()">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">Grand Total</label>
                    <input type="text" id="purGrand" class="form-control fw-bold bg-white" readonly value="<?= (float)($editPurchase['grand_total'] ?? 0) ?>">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">Paid Amount</label>
                    <input type="number" step="0.01" name="paid_amount" id="purPaid" class="form-control fw-bold" value="<?= (float)($editPurchase['paid_amount'] ?? 0) ?>">
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold">Notes</label>
                <input type="text" name="notes" class="form-control" value="<?= e($editPurchase['notes'] ?? '') ?>" placeholder="Supplier bill # or cargo details">
            </div>

            <button type="submit" class="btn btn-primary px-4 fw-semibold">Save Purchase</button>
        </form>
    </div>
</div>

<script>
function onProdSelect(sel) {
    const cost = sel.options[sel.selectedIndex].getAttribute('data-cost') || 0;
    const row = sel.closest('tr');
    row.querySelector('.cost-in').value = cost;
    calcPurchase();
}

function addPurRow() {
    const tbody = document.querySelector('#purTable tbody');
    const clone = tbody.querySelector('tr').cloneNode(true);
    clone.querySelector('select').selectedIndex = 0;
    clone.querySelector('.qty-in').value = 1;
    clone.querySelector('.cost-in').value = 0;
    clone.querySelector('.line-total').innerText = '0';
    tbody.appendChild(clone);
}

function calcPurchase() {
    let sub = 0;
    document.querySelectorAll('#purTable tbody tr').forEach(tr => {
        const q = parseFloat(tr.querySelector('.qty-in').value) || 0;
        const c = parseFloat(tr.querySelector('.cost-in').value) || 0;
        const line = q * c;
        tr.querySelector('.line-total').innerText = line.toLocaleString();
        sub += line;
    });
    const disc = parseFloat(document.getElementById('purDiscount').value) || 0;
    const freight = parseFloat(document.getElementById('purFreight').value) || 0;
    document.getElementById('purGrand').value = Math.max(0, sub - disc + freight);
}
calcPurchase();
<?php if (!$editId || empty($editPurchase['account_id'])): ?>
document.addEventListener('DOMContentLoaded', () => syncAccountByPaymentMethod(document.getElementById('purPayMethod').value, 'purAccountId'));
<?php endif; ?>
</script>

<?php include 'includes/footer.php'; ?>
