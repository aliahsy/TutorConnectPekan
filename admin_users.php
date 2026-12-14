<?php
require_once 'config/auth_check.php';
require_once 'config/db.php';
requireRole(['admin']);

$myId = (int)$_SESSION['user_id'];

// ---- Change role ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'role') {
    $id   = (int)($_POST['id'] ?? 0);
    $role = $_POST['role'] ?? '';

    if (!in_array($role, ['admin', 'tutor', 'student'], true)) {
        $_SESSION['error'] = 'Invalid role.';
    } elseif ($id === $myId) {
        $_SESSION['error'] = 'You cannot change your own role.';
    } else {
        $stmt = $conn->prepare("UPDATE users SET role = ? WHERE id = ?");
        $stmt->bind_param("si", $role, $id);
        $stmt->execute();
        $_SESSION['success'] = 'User role updated.';
        $stmt->close();
    }
    header("Location: admin_users.php");
    exit;
}

// ---- Delete user ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $id = (int)($_POST['id'] ?? 0);

    if ($id === $myId) {
        $_SESSION['error'] = 'You cannot delete your own account.';
    } else {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            $_SESSION['success'] = 'User deleted.';
        } else {
            $_SESSION['error'] = 'User not found.';
        }
        $stmt->close();
    }
    header("Location: admin_users.php");
    exit;
}

// ---- Search and filter ----
$q    = trim($_GET['q'] ?? '');
$role = $_GET['role'] ?? '';

$sql = "SELECT id, name, email, role, created_at FROM users WHERE 1=1";
$types = "";
$params = [];

if (in_array($role, ['admin', 'tutor', 'student'], true)) {
    $sql .= " AND role = ?";
    $types .= "s";
    $params[] = $role;
}
if ($q !== '') {
    $sql .= " AND (name LIKE ? OR email LIKE ?)";
    $types .= "ss";
    $params[] = "%" . $q . "%";
    $params[] = "%" . $q . "%";
}
$sql .= " ORDER BY created_at DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$badge = ['admin' => 'dark', 'tutor' => 'info', 'student' => 'primary'];

$pageTitle = 'Manage Users - TutorConnect Pekan';
include 'config/includes/header.php';
?>

<h1 class="page-title">Manage Users</h1>

<?php if (!empty($_SESSION['success'])): ?>
  <div class="alert alert-success"><?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
<?php endif; ?>
<?php if (!empty($_SESSION['error'])): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
<?php endif; ?>

<form method="get" class="card card-body shadow-sm mb-3">
  <div class="row g-2">
    <div class="col-md-6">
      <input type="text" name="q" class="form-control" placeholder="Search name or email..."
             value="<?= htmlspecialchars($q) ?>">
    </div>
    <div class="col-md-4">
      <select name="role" class="form-select">
        <option value="">All roles</option>
        <?php foreach (['admin', 'tutor', 'student'] as $r): ?>
          <option value="<?= $r ?>" <?= $role === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2 d-grid">
      <button type="submit" class="btn btn-outline-primary">Filter</button>
    </div>
  </div>
  <?php if ($q !== '' || $role !== ''): ?>
    <div class="mt-2"><a href="admin_users.php">Clear filters</a></div>
  <?php endif; ?>
</form>

<?php if (empty($users)): ?>
  <div class="alert alert-info">No users found.</div>
<?php else: ?>
  <div class="table-responsive">
    <table class="table table-bordered align-middle bg-white">
      <thead class="table-light">
        <tr>
          <th>Name</th>
          <th>Email</th>
          <th>Role</th>
          <th>Joined</th>
          <th style="min-width:260px">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($users as $u): ?>
        <tr>
          <td>
            <?= htmlspecialchars($u['name']) ?>
            <?php if ((int)$u['id'] === $myId): ?><span class="badge text-bg-secondary">You</span><?php endif; ?>
          </td>
          <td><?= htmlspecialchars($u['email']) ?></td>
          <td><span class="badge text-bg-<?= $badge[$u['role']] ?>"><?= ucfirst($u['role']) ?></span></td>
          <td><?= date('d M Y', strtotime($u['created_at'])) ?></td>
          <td>
            <?php if ((int)$u['id'] === $myId): ?>
              <span class="text-muted">Your own account</span>
            <?php else: ?>
              <form method="post" class="d-inline-flex gap-1">
                <input type="hidden" name="action" value="role">
                <input type="hidden" name="id" value="<?= $u['id'] ?>">
                <select name="role" class="form-select form-select-sm">
                  <?php foreach (['student', 'tutor', 'admin'] as $r): ?>
                    <option value="<?= $r ?>" <?= $u['role'] === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-sm btn-outline-secondary">Save</button>
              </form>
              <form method="post" class="d-inline"
                    onsubmit="return confirm('Delete this user? Their requests, bookings and resources will also be deleted.');">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $u['id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php include 'config/includes/footer.php'; ?>