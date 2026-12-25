<?php
require_once 'config/db.php';
require_once 'includes/functions.php';

$pageTitle = 'Users & Passwords';

if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    if ($id === (int)($_SESSION['user_id'] ?? 0)) {
        set_flash('danger', 'You cannot delete your own active account.');
    } else {
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
        set_flash('success', 'User deleted.');
    }
    redirect('users.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_user'])) {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name']);
    $username = trim($_POST['username']);
    $role = $_POST['role'] === 'cashier' ? 'cashier' : 'admin';
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $password = $_POST['password'] ?? '';

    try {
        if ($id > 0) {
            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE users SET name=?, username=?, password_hash=?, role=?, is_active=? WHERE id=?")
                    ->execute([$name, $username, $hash, $role, $isActive, $id]);
            } else {
                $pdo->prepare("UPDATE users SET name=?, username=?, role=?, is_active=? WHERE id=?")
                    ->execute([$name, $username, $role, $isActive, $id]);
            }
            set_flash('success', 'User updated successfully.');
        } else {
            if ($password === '') {
                set_flash('danger', 'Password is required for a new user.');
                redirect('users.php');
            }
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare("INSERT INTO users (name, username, password_hash, role, is_active) VALUES (?,?,?,?,?)")
                ->execute([$name, $username, $hash, $role, $isActive]);
            set_flash('success', 'New user added.');
        }
    } catch (PDOException $e) {
        set_flash('danger', 'Username already exists.');
    }
    redirect('users.php');
}

$users = $pdo->query("SELECT id, name, username, role, is_active, created_at FROM users ORDER BY id ASC")->fetchAll();
include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="text-muted small">Manage shop login accounts & passwords</div>
    <button class="btn btn-primary btn-sm" onclick="openUserModal()"><i class="bi bi-person-plus me-1"></i> Add User</button>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Username</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                <tr>
                    <td class="fw-bold"><?= e($u['name']) ?></td>
                    <td><code><?= e($u['username']) ?></code></td>
                    <td><span class="badge bg-<?= $u['role'] === 'admin' ? 'primary' : 'secondary' ?>"><?= ucfirst(e($u['role'])) ?></span></td>
                    <td><span class="badge bg-<?= $u['is_active'] ? 'success' : 'danger' ?>"><?= $u['is_active'] ? 'Active' : 'Disabled' ?></span></td>
                    <td class="text-end text-nowrap">
                        <button class="btn btn-sm btn-outline-primary" onclick='openUserModal(<?= json_encode($u, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
                        <?php if ((int)$u['id'] !== (int)($_SESSION['user_id'] ?? 0)): ?>
                            <a href="users.php?delete=<?= $u['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this user?')"><i class="bi bi-trash"></i></a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="userModalTitle">Add User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="save_user" value="1">
                <input type="hidden" name="id" id="uId" value="0">
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Full Name *</label>
                        <input type="text" name="name" id="uName" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Username *</label>
                        <input type="text" name="username" id="uUsername" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Password <span id="uPassHint" class="text-muted fw-normal">(required)</span></label>
                        <input type="password" name="password" id="uPassword" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Role</label>
                        <select name="role" id="uRole" class="form-select">
                            <option value="admin">Admin</option>
                            <option value="cashier">Cashier</option>
                        </select>
                    </div>
                    <div class="col-12 mt-2">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_active" id="uActive" checked>
                            <label class="form-check-label small fw-semibold" for="uActive">Account Active</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save User</button>
            </div>
        </form>
    </div>
</div>

<script>
function openUserModal(u = null) {
    document.getElementById('userModalTitle').innerText = u ? 'Edit User' : 'Add User';
    document.getElementById('uId').value = u ? u.id : 0;
    document.getElementById('uName').value = u ? u.name : '';
    document.getElementById('uUsername').value = u ? u.username : '';
    document.getElementById('uPassword').value = '';
    document.getElementById('uPassHint').innerText = u ? '(leave blank to keep)' : '(required)';
    document.getElementById('uRole').value = u ? u.role : 'admin';
    document.getElementById('uActive').checked = u ? (parseInt(u.is_active) === 1) : true;
    new bootstrap.Modal(document.getElementById('userModal')).show();
}
</script>

<?php include 'includes/footer.php'; ?>
