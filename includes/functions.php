<?php
// Core Helper Functions (Non-MVC Procedural PHP)

function e($str): string {
    return htmlspecialchars((string)($str ?? ''), ENT_QUOTES, 'UTF-8');
}

function get_settings(PDO $pdo): array {
    static $settings = null;
    if ($settings === null) {
        $stmt = $pdo->query("SELECT * FROM settings LIMIT 1");
        $settings = $stmt->fetch() ?: [
            'shop_name' => 'SpareParts POS',
            'shop_tagline' => 'Auto & Bike Spare Parts',
            'shop_phone' => '',
            'shop_address' => '',
            'currency_symbol' => 'Rs.',
            'invoice_footer' => 'Thank you for your business!'
        ];
    }
    return $settings;
}

function money($amount, ?string $symbol = null): string {
    global $pdo;
    if ($symbol === null && isset($pdo)) {
        $s = get_settings($pdo);
        $symbol = $s['currency_symbol'] ?? 'Rs.';
    }
    $val = (float)$amount;
    $prefix = $val < 0 ? '-' : '';
    return $prefix . ($symbol ?? 'Rs.') . ' ' . number_format(abs($val), 0);
}

function set_flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function render_flash(): void {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        $type = e($f['type']); // success, danger, warning, info
        $msg = e($f['message']);
        echo "<div class='alert alert-{$type} alert-dismissible fade show shadow-sm' role='alert'>
                {$msg}
                <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
              </div>";
    }
}

function redirect(string $url): void {
    header("Location: " . $url);
    exit;
}

function generate_code(PDO $pdo, string $table, string $column, string $prefix, int $start = 1001): string {
    $stmt = $pdo->query("SELECT {$column} FROM {$table} ORDER BY id DESC LIMIT 1");
    $last = $stmt->fetchColumn();
    if ($last && preg_match('/(\d+)$/', $last, $m)) {
        $next = (int)$m[1] + 1;
    } else {
        $next = $start;
    }
    return $prefix . '-' . $next;
}

/**
 * Deterministically recalculates a customer's Khata balance from all transactions.
 * Guarantees accuracy across any bill edit, bill delete, return edit/delete, or payment edit/delete.
 */
function recalculate_customer_balance(PDO $pdo, ?int $customer_id): void {
    if (!$customer_id) return;

    $stmt = $pdo->prepare("SELECT opening_balance FROM customers WHERE id = ?");
    $stmt->execute([$customer_id]);
    $opening = (float)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COALESCE(SUM(grand_total - paid_amount), 0) FROM sales WHERE customer_id = ?");
    $stmt->execute([$customer_id]);
    $salesDue = (float)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE party_type = 'customer' AND party_id = ?");
    $stmt->execute([$customer_id]);
    $payments = (float)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM sale_returns WHERE customer_id = ? AND refund_method = 'credit_khata'");
    $stmt->execute([$customer_id]);
    $returns = (float)$stmt->fetchColumn();

    $balance = $opening + $salesDue - $payments - $returns;

    $upd = $pdo->prepare("UPDATE customers SET current_balance = ? WHERE id = ?");
    $upd->execute([$balance, $customer_id]);
}

/**
 * Deterministically recalculates a supplier's Khata balance from all transactions.
 */
function recalculate_supplier_balance(PDO $pdo, ?int $supplier_id): void {
    if (!$supplier_id) return;

    $stmt = $pdo->prepare("SELECT opening_balance FROM suppliers WHERE id = ?");
    $stmt->execute([$supplier_id]);
    $opening = (float)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COALESCE(SUM(grand_total - paid_amount), 0) FROM purchases WHERE supplier_id = ?");
    $stmt->execute([$supplier_id]);
    $purchaseDue = (float)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE party_type = 'supplier' AND party_id = ?");
    $stmt->execute([$supplier_id]);
    $payments = (float)$stmt->fetchColumn();

    $balance = $opening + $purchaseDue - $payments;

    $upd = $pdo->prepare("UPDATE suppliers SET current_balance = ? WHERE id = ?");
    $upd->execute([$balance, $supplier_id]);
}
