<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$saleId = (int)($_GET['sale_id'] ?? 0);
$editId = (int)($_GET['edit_id'] ?? 0);
$editReturn = null;
$preItems = [];
$selectedCustomerId = null;

if ($editId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM sale_returns WHERE id = ?");
    $stmt->execute([$editId]);
    $editReturn = $stmt->fetch();
    if (!$editReturn) {
        set_flash('danger', 'Return entry not found.');
        redirect('returns.php');
    }
    $selectedCustomerId = $editReturn['customer_id'];
    $saleId = $editReturn['sale_id'] ?: 0;
    $itStmt = $pdo->prepare("SELECT * FROM sale_return_items WHERE return_id = ?");
    $itStmt->execute([$editId]);
    $preItems = $itStmt->fetchAll();
} elseif ($saleId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM sales WHERE id = ?");
    $stmt->execute([$saleId]);
    $sale = $stmt->fetch();
    if ($sale) {
        $selectedCustomerId = $sale['customer_id'];
        $itStmt = $pdo->prepare("SELECT product_id, product_name, qty, rate FROM sale_items WHERE sale_id = ?");
        $itStmt->execute([$saleId]);
        $preItems = $itStmt->fetchAll();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customerId = !empty($_POST['customer_id']) ? (int)$_POST['customer_id'] : null;
    $refSaleId = !empty($_POST['sale_id']) ? (int)$_POST['sale_id'] : null;
    $returnDate = $_POST['return_date'] ?: date('Y-m-d');
    $refundMethod = $_POST['refund_method'] === 'cash_refund' ? 'cash_refund' : 'credit_khata';
    $accountId = ($refundMethod === 'cash_refund' && !empty($_POST['account_id'])) ? (int)$_POST['account_id'] : null;
    $notes = trim($_POST['notes'] ?? '');

    $prodIds = $_POST['product_id'] ?? [];
    $qtys = $_POST['qty'] ?? [];
    $rates = $_POST['rate'] ?? [];

    $items = [];
    $totalAmount = 0;
    foreach ($prodIds as $i => $pid) {
        $qty = (float)($qtys[$i] ?? 0);
        $rate = (float)($rates[$i] ?? 0);
        if ($pid && $qty > 0) {
            $line = $qty * $rate;
            $totalAmount += $line;
            $items[] = ['product_id' => (int)$pid, 'qty' => $qty, 'rate' => $rate, 'total' => $line];
        }
    }

    if (empty($items)) {
        set_flash('danger', 'Please enter at least one returned item with quantity > 0.');
        redirect('sale_return.php');
    }

    try {
        $pdo->beginTransaction();
        $oldCustomerId = null;
        $oldAccountId = null;

        if ($editId > 0 && $editReturn) {
            $oldCustomerId = $editReturn['customer_id'] ? (int)$editReturn['customer_id'] : null;
            $oldAccountId = !empty($editReturn['account_id']) ? (int)$editReturn['account_id'] : null;
            // Reverse old returned stock
            $oldItems = $pdo->prepare("SELECT product_id, qty FROM sale_return_items WHERE return_id = ?");
            $oldItems->execute([$editId]);
            $deduct = $pdo->prepare("UPDATE products SET stock_qty = stock_qty - ? WHERE id = ?");
            foreach ($oldItems->fetchAll() as $oi) {
                if ($oi['product_id']) $deduct->execute([(float)$oi['qty'], (int)$oi['product_id']]);
            }
            $pdo->prepare("DELETE FROM sale_return_items WHERE return_id = ?")->execute([$editId]);
            $pdo->prepare("UPDATE sale_returns SET sale_id=?, customer_id=?, return_date=?, total_amount=?, refund_method=?, account_id=?, notes=? WHERE id=?")
                ->execute([$refSaleId, $customerId, $returnDate, $totalAmount, $refundMethod, $accountId, $notes, $editId]);
            $retId = $editId;
        } else {
            $retNo = generate_code($pdo, 'sale_returns', 'return_no', 'RET');
            $pdo->prepare("INSERT INTO sale_returns (return_no, sale_id, customer_id, return_date, total_amount, refund_method, account_id, notes) VALUES (?,?,?,?,?,?,?,?)")
                ->execute([$retNo, $refSaleId, $customerId, $returnDate, $totalAmount, $refundMethod, $accountId, $notes]);
            $retId = (int)$pdo->lastInsertId();
        }

        $insItem = $pdo->prepare("INSERT INTO sale_return_items (return_id, product_id, product_name, qty, rate, total) VALUES (?,?,?,?,?,?)");
        $addStock = $pdo->prepare("UPDATE products SET stock_qty = stock_qty + ? WHERE id = ?");
        $nameStmt = $pdo->prepare("SELECT name FROM products WHERE id = ?");

        foreach ($items as $it) {
            $nameStmt->execute([$it['product_id']]);
            $pName = $nameStmt->fetchColumn() ?: 'Spare Part';
            $insItem->execute([$retId, $it['product_id'], $pName, $it['qty'], $it['rate'], $it['total']]);
            $addStock->execute([$it['qty'], $it['product_id']]);
        }

        if ($oldCustomerId && $oldCustomerId !== $customerId) {
            recalculate_customer_balance($pdo, $oldCustomerId);
        }
        if ($customerId) {
            recalculate_customer_balance($pdo, $customerId);
        }
        if ($oldAccountId && $oldAccountId !== $accountId) {
            recalculate_account_balance($pdo, $oldAccountId);
        }
        if ($accountId) {
            recalculate_account_balance($pdo, $accountId);
        }

        $pdo->commit();
        set_flash('success', $editId ? 'Sale return updated!' : 'Sale return recorded & stock added back.');
        redirect('returns.php');
    } catch (Exception $e) {
        $pdo->rollBack();
        set_flash('danger', 'Error: ' . $e->getMessage());
    }
}

$pageTitle = $editId ? 'Edit Sale Return' : 'New Sale Return';
$products = $pdo->query("SELECT id, name, part_number, retail_price FROM products ORDER BY name")->fetchAll();
$customers = $pdo->query("SELECT id, name, shop_name FROM customers ORDER BY name")->fetchAll();

include 'includes/header.php';
?>

<div class="card">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold"><?= e($pageTitle) ?></h6>
        <a href="returns.php" class="btn btn-sm btn-outline-secondary">&larr; Back to Returns</a>
    </div>
    <div class="card-body">
        <form method="POST">
            <input type="hidden" name="sale_id" value="<?= $saleId ?: '' ?>">
            <div class="row g-3 mb-3">
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Customer</label>
                    <select name="customer_id" class="form-select">
                        <option value="">Walk-in Cash Customer</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= $c['id'] ?>" <?= $selectedCustomerId == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Return Date</label>
                    <input type="date" name="return_date" class="form-control" value="<?= e($editReturn['return_date'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Refund Method</label>
                    <select name="refund_method" class="form-select">
                        <option value="credit_khata" <?= ($editReturn['refund_method'] ?? '') === 'credit_khata' ? 'selected' : '' ?>>Credit to Customer Khata</option>
                        <option value="cash_refund" <?= ($editReturn['refund_method'] ?? '') === 'cash_refund' ? 'selected' : '' ?>>Cash Refund Paid</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Refund Account (if Cash)</label>
                    <select name="account_id" class="form-select">
                        <?php foreach (get_accounts($pdo) as $acc): ?>
                            <option value="<?= $acc['id'] ?>" <?= (($editReturn['account_id'] ?? '') == $acc['id']) ? 'selected' : '' ?>><?= e($acc['account_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="table-responsive mb-3">
                <table class="table table-bordered align-middle" id="retTable">
                    <thead>
                        <tr>
                            <th>Spare Part</th>
                            <th style="width:120px;">Return Qty</th>
                            <th style="width:140px;">Return Rate</th>
                            <th style="width:45px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($preItems): ?>
                            <?php foreach ($preItems as $pi): ?>
                            <tr>
                                <td>
                                    <select name="product_id[]" class="form-select form-select-sm">
                                        <?php foreach ($products as $p): ?>
                                            <option value="<?= $p['id'] ?>" <?= $pi['product_id'] == $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?> (<?= e($p['part_number']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="number" step="0.01" name="qty[]" class="form-control form-control-sm" value="<?= (float)$pi['qty'] ?>"></td>
                                <td><input type="number" step="0.01" name="rate[]" class="form-control form-control-sm" value="<?= (float)$pi['rate'] ?>"></td>
                                <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()"><i class="bi bi-x"></i></button></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td>
                                    <select name="product_id[]" class="form-select form-select-sm">
                                        <option value="">-- Select Spare Part --</option>
                                        <?php foreach ($products as $p): ?>
                                            <option value="<?= $p['id'] ?>"><?= e($p['name']) ?> (<?= e($p['part_number']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="number" step="0.01" name="qty[]" class="form-control form-control-sm" value="1"></td>
                                <td><input type="number" step="0.01" name="rate[]" class="form-control form-control-sm" value="0"></td>
                                <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()"><i class="bi bi-x"></i></button></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="addReturnRow()">+ Add Another Part</button>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold">Reason / Notes</label>
                <input type="text" name="notes" class="form-control" value="<?= e($editReturn['notes'] ?? '') ?>" placeholder="e.g. Wrong size, defective piece">
            </div>

            <button type="submit" class="btn btn-warning fw-semibold px-4">Save Return</button>
        </form>
    </div>
</div>

<script>
function addReturnRow() {
    const tbody = document.querySelector('#retTable tbody');
    const firstRow = tbody.querySelector('tr');
    const clone = firstRow.cloneNode(true);
    clone.querySelectorAll('input').forEach(i => i.value = i.name === 'qty[]' ? '1' : '0');
    tbody.appendChild(clone);
}
</script>

<?php include 'includes/footer.php'; ?>
