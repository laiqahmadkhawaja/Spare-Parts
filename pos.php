<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$editId = (int)($_GET['edit_id'] ?? 0);
$editSale = null;
$editItems = [];

if ($editId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM sales WHERE id = ?");
    $stmt->execute([$editId]);
    $editSale = $stmt->fetch();
    if (!$editSale) {
        set_flash('danger', 'Bill not found.');
        redirect('sales.php');
    }
    $stmtItems = $pdo->prepare("SELECT si.*, p.rack_location, p.retail_price, p.wholesale_price, p.mechanic_price, p.stock_qty FROM sale_items si LEFT JOIN products p ON si.product_id = p.id WHERE si.sale_id = ?");
    $stmtItems->execute([$editId]);
    $editItems = $stmtItems->fetchAll();
}

// Handle Save / Update Bill
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_bill'])) {
    $customerId = !empty($_POST['customer_id']) ? (int)$_POST['customer_id'] : null;
    $saleType = in_array($_POST['sale_type'] ?? '', ['retail','wholesale','mechanic']) ? $_POST['sale_type'] : 'retail';
    $saleDate = $_POST['sale_date'] ?: date('Y-m-d');
    $discount = (float)($_POST['discount'] ?? 0);
    $extraCharges = (float)($_POST['extra_charges'] ?? 0);
    $paidAmount = (float)($_POST['paid_amount'] ?? 0);
    $paymentMethod = trim($_POST['payment_method'] ?? 'Cash');
    $accountId = !empty($_POST['account_id']) ? (int)$_POST['account_id'] : null;
    $notes = trim($_POST['notes'] ?? '');
    $itemsJson = $_POST['items_json'] ?? '[]';
    $items = json_decode($itemsJson, true);

    if (!$items || !is_array($items) || count($items) === 0) {
        set_flash('danger', 'Please add at least one spare part to the bill.');
        redirect($editId ? "pos.php?edit_id={$editId}" : 'pos.php');
    }

    $subtotal = 0;
    foreach ($items as $it) {
        $subtotal += ((float)$it['qty'] * (float)$it['rate']);
    }
    $grandTotal = max(0, $subtotal - $discount + $extraCharges);
    $dueAmount = $grandTotal - $paidAmount;

    // Walk-in customer cannot have Udhaar (balance due)
    if ($customerId === null && ($paidAmount + 0.001) < $grandTotal) {
        set_flash('danger', 'Walk-in Cash Customer ko udhar nahi ja sakta. Poori payment enter karein ya registered Customer select karein.');
        redirect($editId ? "pos.php?edit_id={$editId}" : 'pos.php');
    }
    if ($customerId === null && stripos($paymentMethod, 'Credit') !== false) {
        $paymentMethod = 'Cash';
    }

    try {
        $pdo->beginTransaction();
        $oldCustomerId = null;
        $oldAccountId = null;

        if ($editId > 0 && $editSale) {
            $oldCustomerId = $editSale['customer_id'] ? (int)$editSale['customer_id'] : null;
            $oldAccountId = !empty($editSale['account_id']) ? (int)$editSale['account_id'] : null;
            // Restore old stock
            $oldItems = $pdo->prepare("SELECT product_id, qty FROM sale_items WHERE sale_id = ?");
            $oldItems->execute([$editId]);
            $restoreStmt = $pdo->prepare("UPDATE products SET stock_qty = stock_qty + ? WHERE id = ?");
            foreach ($oldItems->fetchAll() as $oi) {
                if ($oi['product_id']) {
                    $restoreStmt->execute([(float)$oi['qty'], (int)$oi['product_id']]);
                }
            }
            $pdo->prepare("DELETE FROM sale_items WHERE sale_id = ?")->execute([$editId]);

            $updSale = $pdo->prepare("UPDATE sales SET customer_id=?, sale_type=?, sale_date=?, subtotal=?, discount=?, extra_charges=?, grand_total=?, paid_amount=?, due_amount=?, payment_method=?, account_id=?, notes=? WHERE id=?");
            $updSale->execute([$customerId, $saleType, $saleDate, $subtotal, $discount, $extraCharges, $grandTotal, $paidAmount, $dueAmount, $paymentMethod, $accountId, $notes, $editId]);
            $saleId = $editId;
        } else {
            $invoiceNo = generate_code($pdo, 'sales', 'invoice_no', 'INV');
            $insSale = $pdo->prepare("INSERT INTO sales (invoice_no, customer_id, sale_type, sale_date, subtotal, discount, extra_charges, grand_total, paid_amount, due_amount, payment_method, account_id, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $insSale->execute([$invoiceNo, $customerId, $saleType, $saleDate, $subtotal, $discount, $extraCharges, $grandTotal, $paidAmount, $dueAmount, $paymentMethod, $accountId, $notes]);
            $saleId = (int)$pdo->lastInsertId();
        }

        $insItem = $pdo->prepare("INSERT INTO sale_items (sale_id, product_id, product_name, part_number, qty, rate, cost_price, discount, total) VALUES (?,?,?,?,?,?,?,?,?)");
        $deductStock = $pdo->prepare("UPDATE products SET stock_qty = stock_qty - ? WHERE id = ?");
        $costStmt = $pdo->prepare("SELECT purchase_price FROM products WHERE id = ?");

        foreach ($items as $it) {
            $pid = !empty($it['product_id']) ? (int)$it['product_id'] : null;
            $qty = (float)$it['qty'];
            $rate = (float)$it['rate'];
            $lineTotal = $qty * $rate;
            $costPrice = 0;
            if ($pid) {
                $costStmt->execute([$pid]);
                $costPrice = (float)$costStmt->fetchColumn();
                $deductStock->execute([$qty, $pid]);
            }
            $insItem->execute([$saleId, $pid, $it['name'], $it['part_number'] ?? '', $qty, $rate, $costPrice, 0, $lineTotal]);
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
        set_flash('success', $editId ? 'Bill updated successfully!' : 'Bill created successfully!');
        if (isset($_POST['save_and_print'])) {
            redirect("invoice_print.php?id={$saleId}");
        }
        redirect("sales.php");
    } catch (Exception $e) {
        $pdo->rollBack();
        set_flash('danger', 'Error saving bill: ' . $e->getMessage());
        redirect($editId ? "pos.php?edit_id={$editId}" : 'pos.php');
    }
}

$pageTitle = $editId ? "Edit Bill ({$editSale['invoice_no']})" : 'Point of Sale (POS)';

$products = $pdo->query("SELECT p.*, c.name as category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id ORDER BY p.name ASC")->fetchAll();
$categories = $pdo->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll();
$customers = $pdo->query("SELECT * FROM customers ORDER BY name ASC")->fetchAll();
$accounts = get_accounts($pdo);

include 'includes/header.php';
?>

<div class="row g-3">
    <!-- Left: Product Search & Catalog -->
    <div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-body">
                <div class="input-group input-group-lg mb-2">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-primary"></i></span>
                    <input type="text" id="posSearch" class="form-control" placeholder="Search Part Name, OEM #, Alt #, Vehicle, Barcode, Rack..." autofocus>
                    <button class="btn btn-outline-secondary" type="button" onclick="clearSearch()"><i class="bi bi-x-lg"></i></button>
                </div>
                <div class="d-flex flex-wrap gap-1" id="catPills">
                    <button type="button" class="btn btn-sm btn-primary active" onclick="filterCategory(0, this)">All</button>
                    <?php foreach ($categories as $c): ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="filterCategory(<?= $c['id'] ?>, this)"><?= e($c['name']) ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="row g-2" id="posProductGrid" style="max-height: 68vh; overflow-y: auto;">
            <?php foreach ($products as $p): ?>
            <div class="col-6 col-md-4 pos-item-wrapper"
                 data-cat="<?= (int)$p['category_id'] ?>"
                 data-search="<?= e(strtolower($p['name'] . ' ' . $p['part_number'] . ' ' . $p['alt_part_number'] . ' ' . $p['barcode'] . ' ' . $p['vehicle_compatibility'] . ' ' . $p['brand'] . ' ' . $p['rack_location'])) ?>">
                <div class="pos-product-card p-2 h-100 d-flex flex-column justify-content-between"
                     onclick='addToCart(<?= json_encode([
                         "product_id" => (int)$p["id"],
                         "name" => $p["name"],
                         "part_number" => $p["part_number"],
                         "rack_location" => $p["rack_location"],
                         "retail_price" => (float)$p["retail_price"],
                         "wholesale_price" => (float)$p["wholesale_price"],
                         "mechanic_price" => (float)$p["mechanic_price"],
                         "stock_qty" => (float)$p["stock_qty"]
                     ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                    <div>
                        <div class="d-flex justify-content-between align-items-start gap-1 mb-1">
                            <span class="badge badge-rack"><?= e($p['rack_location'] ?: 'No Rack') ?></span>
                            <span class="badge bg-<?= $p['stock_qty'] <= $p['min_stock_alert'] ? 'danger' : 'success' ?>"><?= (float)$p['stock_qty'] ?></span>
                        </div>
                        <div class="fw-bold small lh-sm mb-1"><?= e($p['name']) ?></div>
                        <div class="text-muted" style="font-size:0.72rem;"><?= e($p['part_number']) ?></div>
                        <?php if ($p['vehicle_compatibility']): ?>
                            <div class="text-secondary text-truncate" style="font-size:0.7rem;" title="<?= e($p['vehicle_compatibility']) ?>"><?= e($p['vehicle_compatibility']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="mt-2 pt-1 border-top d-flex justify-content-between align-items-center">
                        <span class="fw-bold text-primary price-display"
                              data-retail="<?= (float)$p['retail_price'] ?>"
                              data-wholesale="<?= (float)$p['wholesale_price'] ?>"
                              data-mechanic="<?= (float)$p['mechanic_price'] ?>">
                            <?= money($p['retail_price']) ?>
                        </span>
                        <small class="text-muted"><?= e($p['unit']) ?></small>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Right: Cart & Billing -->
    <div class="col-lg-5">
        <form method="POST" id="posForm" class="card shadow-sm">
            <input type="hidden" name="save_bill" value="1">
            <input type="hidden" name="items_json" id="itemsJson">

            <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold text-primary">
                    <i class="bi bi-receipt me-1"></i>
                    <?= $editId ? "Editing {$editSale['invoice_no']}" : "Current Bill" ?>
                </h6>
                <input type="date" name="sale_date" class="form-control form-control-sm w-auto" value="<?= e($editSale['sale_date'] ?? date('Y-m-d')) ?>">
            </div>

            <div class="card-body p-3">
                <div class="row g-2 mb-2">
                    <div class="col-7">
                        <label class="form-label small fw-semibold mb-1">Customer / Party</label>
                        <select name="customer_id" id="customerSelect" class="form-select form-select-sm" onchange="onCustomerChange()">
                            <option value="" data-type="retail" data-balance="0">Walk-in Cash Customer</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= $c['id'] ?>"
                                        data-type="<?= e($c['customer_type']) ?>"
                                        data-balance="<?= (float)$c['current_balance'] ?>"
                                        <?= ($editSale && $editSale['customer_id'] == $c['id']) ? 'selected' : '' ?>>
                                    <?= e($c['name']) ?> <?= $c['shop_name'] ? "({$c['shop_name']})" : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div id="custBalanceBadge" class="small mt-1 text-muted"></div>
                    </div>
                    <div class="col-5">
                        <label class="form-label small fw-semibold mb-1">Rate Tier</label>
                        <select name="sale_type" id="saleTypeSelect" class="form-select form-select-sm fw-semibold" onchange="onSaleTypeChange(true)">
                            <option value="retail" <?= ($editSale['sale_type'] ?? '') === 'retail' ? 'selected' : '' ?>>Retail Rate</option>
                            <option value="wholesale" <?= ($editSale['sale_type'] ?? '') === 'wholesale' ? 'selected' : '' ?>>Wholesale Rate</option>
                            <option value="mechanic" <?= ($editSale['sale_type'] ?? '') === 'mechanic' ? 'selected' : '' ?>>Mechanic Rate</option>
                        </select>
                    </div>
                </div>

                <!-- Cart Items -->
                <div class="table-responsive border rounded mb-2" style="max-height: 280px; overflow-y: auto;">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Part</th>
                                <th style="width:75px;">Qty</th>
                                <th style="width:90px;">Rate</th>
                                <th class="text-end">Total</th>
                                <th style="width:28px;"></th>
                            </tr>
                        </thead>
                        <tbody id="cartBody">
                            <tr><td colspan="5" class="text-center text-muted py-4">Click parts on the left to add</td></tr>
                        </tbody>
                    </table>
                </div>

                <!-- Totals -->
                <div class="bg-light p-2 rounded mb-2">
                    <div class="d-flex justify-content-between small mb-1">
                        <span>Subtotal:</span>
                        <strong id="subtotalDisplay">0</strong>
                    </div>
                    <div class="row g-2 mb-1">
                        <div class="col-6">
                            <label class="small text-muted">Discount</label>
                            <input type="number" step="0.01" name="discount" id="discountInput" class="form-control form-control-sm" value="<?= (float)($editSale['discount'] ?? 0) ?>" oninput="recalcTotals()">
                        </div>
                        <div class="col-6">
                            <label class="small text-muted">Fitting / Extra</label>
                            <input type="number" step="0.01" name="extra_charges" id="extraInput" class="form-control form-control-sm" value="<?= (float)($editSale['extra_charges'] ?? 0) ?>" oninput="recalcTotals()">
                        </div>
                    </div>
                    <div class="d-flex justify-content-between fs-5 fw-bold text-primary border-top pt-1 mt-1">
                        <span>Grand Total:</span>
                        <span id="grandTotalDisplay">0</span>
                    </div>
                </div>

                <!-- Payment -->
                <div class="row g-2 mb-2">
                    <div class="col-4">
                        <label class="small fw-semibold">Paid Amount</label>
                        <div class="input-group input-group-sm">
                            <input type="number" step="0.01" name="paid_amount" id="paidInput" class="form-control fw-bold" value="<?= (float)($editSale['paid_amount'] ?? 0) ?>" oninput="recalcTotals()">
                            <button type="button" class="btn btn-outline-success" onclick="payFull()" title="Full Cash">Full</button>
                        </div>
                    </div>
                    <div class="col-4">
                        <label class="small fw-semibold">Payment Method</label>
                        <select name="payment_method" id="posPayMethod" class="form-select form-select-sm" onchange="syncAccountByPaymentMethod(this.value, 'posAccountId')">
                            <?php foreach (get_payment_methods(true) as $pm): ?>
                                <option value="<?= $pm ?>" <?= ($editSale['payment_method'] ?? 'Cash') === $pm ? 'selected' : '' ?>><?= $pm ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-4">
                        <label class="small fw-semibold">Account</label>
                        <select name="account_id" id="posAccountId" class="form-select form-select-sm">
                            <option value="">-- None --</option>
                            <?php foreach ($accounts as $acc): ?>
                                <option value="<?= $acc['id'] ?>" data-type="<?= e($acc['account_type']) ?>"
                                    <?= (($editSale['account_id'] ?? '') == $acc['id']) ? 'selected' : '' ?>>
                                    <?= e($acc['account_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-1 small">
                    <span>Balance Due (Khata):</span>
                    <strong id="dueDisplay" class="text-danger fs-6">0</strong>
                </div>
                <div id="walkinWarning" class="alert alert-danger py-1 px-2 small mb-2 d-none">
                    <i class="bi bi-exclamation-triangle me-1"></i>Walk-in customer ko udhar nahi ja sakta. Full payment karein ya Customer select karein.
                </div>

                <input type="text" name="notes" class="form-control form-control-sm mb-3" value="<?= e($editSale['notes'] ?? '') ?>" placeholder="Bill note / Vehicle number (optional)">

                <div class="d-flex gap-2">
                    <button type="submit" name="save_bill" class="btn btn-primary w-50 fw-semibold">
                        <i class="bi bi-check-circle me-1"></i> <?= $editId ? 'Update Bill' : 'Save Bill' ?>
                    </button>
                    <button type="submit" name="save_and_print" value="1" class="btn btn-success w-50 fw-semibold">
                        <i class="bi bi-printer me-1"></i> Save & Print
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
const currency = <?= json_encode($settings['currency_symbol'] ?? 'Rs.') ?>;
let cart = <?= json_encode(array_map(function($it) {
    return [
        'product_id' => $it['product_id'] ? (int)$it['product_id'] : null,
        'name' => $it['product_name'],
        'part_number' => $it['part_number'],
        'rack_location' => $it['rack_location'] ?? '',
        'qty' => (float)$it['qty'],
        'rate' => (float)$it['rate'],
        'retail_price' => (float)($it['retail_price'] ?? $it['rate']),
        'wholesale_price' => (float)($it['wholesale_price'] ?? $it['rate']),
        'mechanic_price' => (float)($it['mechanic_price'] ?? $it['rate'])
    ];
}, $editItems)) ?>;

let activeCat = 0;

function getSaleType() {
    return document.getElementById('saleTypeSelect').value;
}

function getPriceByTier(item, tier) {
    if (tier === 'wholesale') return item.wholesale_price || item.retail_price;
    if (tier === 'mechanic') return item.mechanic_price || item.retail_price;
    return item.retail_price;
}

function addToCart(prod) {
    const tier = getSaleType();
    const rate = getPriceByTier(prod, tier);
    const existing = cart.find(c => c.product_id === prod.product_id);
    if (existing) {
        existing.qty += 1;
    } else {
        cart.push({
            product_id: prod.product_id,
            name: prod.name,
            part_number: prod.part_number,
            rack_location: prod.rack_location,
            qty: 1,
            rate: rate,
            retail_price: prod.retail_price,
            wholesale_price: prod.wholesale_price,
            mechanic_price: prod.mechanic_price
        });
    }
    renderCart();
}

function removeFromCart(idx) {
    cart.splice(idx, 1);
    renderCart();
}

function updateQty(idx, val) {
    cart[idx].qty = Math.max(0.01, parseFloat(val) || 1);
    renderCart();
}

function updateRate(idx, val) {
    cart[idx].rate = Math.max(0, parseFloat(val) || 0);
    renderCart();
}

function onCustomerChange() {
    const sel = document.getElementById('customerSelect');
    const opt = sel.options[sel.selectedIndex];
    const type = opt.getAttribute('data-type') || 'retail';
    const bal = parseFloat(opt.getAttribute('data-balance') || 0);
    const badge = document.getElementById('custBalanceBadge');
    const payMethodSel = document.getElementById('posPayMethod');
    const creditOpt = Array.from(payMethodSel.options).find(o => o.value.toLowerCase().includes('credit'));

    if (sel.value) {
        badge.innerHTML = `Prev Khata: <strong class="${bal > 0 ? 'text-danger' : 'text-success'}">${currency} ${bal.toLocaleString()}</strong>`;
        if (creditOpt) creditOpt.disabled = false;
    } else {
        badge.innerHTML = '<span class="text-success">Cash Only (No Udhaar)</span>';
        if (creditOpt) {
            creditOpt.disabled = true;
            if (payMethodSel.value === creditOpt.value) {
                payMethodSel.value = 'Cash';
                syncAccountByPaymentMethod('Cash', 'posAccountId');
            }
        }
    }
    document.getElementById('saleTypeSelect').value = type;
    onSaleTypeChange(true);
}

function onSaleTypeChange(updateCartRates) {
    const tier = getSaleType();
    // Update catalog card displayed prices
    document.querySelectorAll('.price-display').forEach(el => {
        const p = parseFloat(el.getAttribute('data-' + tier) || el.getAttribute('data-retail'));
        el.innerText = currency + ' ' + p.toLocaleString();
    });
    if (updateCartRates && cart.length > 0) {
        cart.forEach(item => {
            item.rate = getPriceByTier(item, tier);
        });
        renderCart();
    }
}

function renderCart() {
    const tbody = document.getElementById('cartBody');
    if (cart.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4">Click parts on the left to add</td></tr>';
        recalcTotals();
        return;
    }
    let html = '';
    cart.forEach((item, idx) => {
        const lineTotal = item.qty * item.rate;
        html += `<tr>
            <td>
                <div class="fw-semibold small lh-sm">${escapeHtml(item.name)}</div>
                <small class="text-muted">${escapeHtml(item.part_number || '')}</small>
            </td>
            <td><input type="number" step="0.01" class="form-control form-control-sm px-1" value="${item.qty}" onchange="updateQty(${idx}, this.value)"></td>
            <td><input type="number" step="0.01" class="form-control form-control-sm px-1" value="${item.rate}" onchange="updateRate(${idx}, this.value)"></td>
            <td class="text-end fw-semibold small">${lineTotal.toLocaleString()}</td>
            <td><button type="button" class="btn btn-sm text-danger p-0" onclick="removeFromCart(${idx})"><i class="bi bi-x-circle"></i></button></td>
        </tr>`;
    });
    tbody.innerHTML = html;
    recalcTotals();
}

function recalcTotals(autoFillWalkin = true) {
    let sub = 0;
    cart.forEach(i => sub += (i.qty * i.rate));
    const disc = parseFloat(document.getElementById('discountInput').value) || 0;
    const extra = parseFloat(document.getElementById('extraInput').value) || 0;
    const grand = Math.max(0, sub - disc + extra);

    const isWalkin = !document.getElementById('customerSelect').value;
    const paidEl = document.getElementById('paidInput');
    if (isWalkin && autoFillWalkin) {
        paidEl.value = grand;
    }

    const paid = parseFloat(paidEl.value) || 0;
    const due = grand - paid;

    document.getElementById('subtotalDisplay').innerText = currency + ' ' + sub.toLocaleString();
    document.getElementById('grandTotalDisplay').innerText = currency + ' ' + grand.toLocaleString();
    document.getElementById('dueDisplay').innerText = currency + ' ' + due.toLocaleString();
    document.getElementById('itemsJson').value = JSON.stringify(cart);

    const warn = document.getElementById('walkinWarning');
    if (isWalkin && (paid + 0.001) < grand) {
        warn.classList.remove('d-none');
    } else {
        warn.classList.add('d-none');
    }
}

document.getElementById('paidInput').addEventListener('input', function() {
    recalcTotals(false);
});

document.getElementById('posForm').addEventListener('submit', function(e) {
    const isWalkin = !document.getElementById('customerSelect').value;
    if (isWalkin) {
        let sub = 0;
        cart.forEach(i => sub += (i.qty * i.rate));
        const disc = parseFloat(document.getElementById('discountInput').value) || 0;
        const extra = parseFloat(document.getElementById('extraInput').value) || 0;
        const grand = Math.max(0, sub - disc + extra);
        const paid = parseFloat(document.getElementById('paidInput').value) || 0;
        if ((paid + 0.001) < grand) {
            e.preventDefault();
            document.getElementById('walkinWarning').classList.remove('d-none');
            alert('Walk-in Cash Customer ko udhar nahi ja sakta! Poori payment enter karein ya registered Customer select karein.');
        }
    }
});

function payFull() {
    let sub = 0;
    cart.forEach(i => sub += (i.qty * i.rate));
    const disc = parseFloat(document.getElementById('discountInput').value) || 0;
    const extra = parseFloat(document.getElementById('extraInput').value) || 0;
    document.getElementById('paidInput').value = Math.max(0, sub - disc + extra);
    recalcTotals();
}

// Search & Category Filtering
document.getElementById('posSearch').addEventListener('input', applyProductFilter);

function filterCategory(catId, btn) {
    activeCat = catId;
    document.querySelectorAll('#catPills button').forEach(b => {
        b.classList.remove('btn-primary', 'active');
        b.classList.add('btn-outline-secondary');
    });
    btn.classList.remove('btn-outline-secondary');
    btn.classList.add('btn-primary', 'active');
    applyProductFilter();
}

function applyProductFilter() {
    const q = document.getElementById('posSearch').value.toLowerCase().trim();
    document.querySelectorAll('.pos-item-wrapper').forEach(el => {
        const matchCat = (activeCat === 0 || parseInt(el.getAttribute('data-cat')) === activeCat);
        const matchSearch = (q === '' || el.getAttribute('data-search').includes(q));
        el.style.display = (matchCat && matchSearch) ? '' : 'none';
    });
}

function clearSearch() {
    document.getElementById('posSearch').value = '';
    applyProductFilter();
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Initialize
onSaleTypeChange(false);
renderCart();
if (!document.getElementById('customerSelect').value) {
    const creditOpt = Array.from(document.getElementById('posPayMethod').options).find(o => o.value.toLowerCase().includes('credit'));
    if (creditOpt) creditOpt.disabled = true;
    document.getElementById('custBalanceBadge').innerHTML = '<span class="text-success">Cash Only (No Udhaar)</span>';
}
<?php if (!$editId || empty($editSale['account_id'])): ?>
syncAccountByPaymentMethod(document.getElementById('posPayMethod').value, 'posAccountId');
<?php endif; ?>
</script>

<?php include 'includes/footer.php'; ?>
