<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$pageTitle = 'Shop Settings';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo->prepare("UPDATE settings SET shop_name=?, shop_tagline=?, shop_phone=?, shop_address=?, currency_symbol=?, invoice_footer=? WHERE id=1")
        ->execute([
            trim($_POST['shop_name']),
            trim($_POST['shop_tagline']),
            trim($_POST['shop_phone']),
            trim($_POST['shop_address']),
            trim($_POST['currency_symbol']) ?: 'Rs.',
            trim($_POST['invoice_footer'])
        ]);
    set_flash('success', 'Shop settings updated successfully.');
    redirect('settings.php');
}

$s = get_settings($pdo);
include 'includes/header.php';
?>

<div class="card mx-auto" style="max-width: 700px;">
    <div class="card-header bg-white py-3 fw-bold">Shop & Invoice Settings</div>
    <div class="card-body">
        <form method="POST">
            <div class="mb-3">
                <label class="form-label fw-semibold">Shop Name</label>
                <input type="text" name="shop_name" class="form-control" required value="<?= e($s['shop_name']) ?>">
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Tagline</label>
                <input type="text" name="shop_tagline" class="form-control" value="<?= e($s['shop_tagline']) ?>">
            </div>
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Phone Number</label>
                    <input type="text" name="shop_phone" class="form-control" value="<?= e($s['shop_phone']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Currency Symbol</label>
                    <input type="text" name="currency_symbol" class="form-control" value="<?= e($s['currency_symbol']) ?>">
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Shop Address</label>
                <input type="text" name="shop_address" class="form-control" value="<?= e($s['shop_address']) ?>">
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Invoice Footer Note</label>
                <textarea name="invoice_footer" class="form-control" rows="2"><?= e($s['invoice_footer']) ?></textarea>
            </div>
            <button type="submit" class="btn btn-primary px-4">Save Settings</button>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
