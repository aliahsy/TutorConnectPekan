<?php
require_once 'config/auth_check.php';
require_once 'config/db.php';
requireRole(['student']);

$student_id = (int)$_SESSION['user_id'];

// ---- Delete (only your own pending requests) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    $stmt = $conn->prepare(
        "DELETE FROM help_requests WHERE id = ? AND student_id = ? AND status = 'pending'"
    );
    $stmt->bind_param("ii", $id, $student_id);
    $stmt->execute();
    if ($stmt->affected_rows > 0) {
        $_SESSION['success'] = 'Request deleted.';
    } else {
        $_SESSION['error'] = 'Only your own pending requests can be deleted.';
    }
    $stmt->close();
    header("Location: help_requests.php");
    exit;
}

// ---- Subjects for the filter dropdown ----
$subjects = [];
$res = $conn->query("SELECT id, name FROM subjects ORDER BY name");
while ($row = $res->fetch_assoc()) {
    $subjects[] = $row;
}

// ---- Search and filter ----
$status  = $_GET['status'] ?? '';
$subject = $_GET['subject_id'] ?? '';
$q       = trim($_GET['q'] ?? '');

$sql = "SELECT hr.id, hr.description, hr.status, hr.admin_note, hr.created_at,
               s.name AS subject_name
        FROM help_requests hr
        JOIN subjects s ON hr.subject_id = s.id
        WHERE hr.student_id = ?";
$types  = "i";
$params = [$student_id];

if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
    $sql .= " AND hr.status = ?";
    $types .= "s";
    $params[] = $status;
}
if ($subject !== '' && ctype_digit($subject)) {
    $sql .= " AND hr.subject_id = ?";
    $types .= "i";
    $params[] = (int)$subject;
}
if ($q !== '') {
    $sql .= " AND hr.description LIKE ?";
    $types .= "s";
    $params[] = "%" . $q . "%";
}
$sql .= " ORDER BY hr.created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$badge = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];

$pageTitle = 'My Help Requests - TutorConnect Pekan';
include 'config/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="page-title mb-0">My Help Requests</h1>
  <a href="help_request_add.php" class="btn btn-primary">+ New Request</a>
</div>

<?php if (!empty($_SESSION['success'])): ?>
  <div class="alert alert-success"><?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
<?php endif; ?>
<?php if (!empty($_SESSION['error'])): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
<?php endif; ?>

<form method="get" class="card card-body shadow-sm mb-3">
  <div class="row g-2">
    <div class="col-md-4">
      <input type="text" name="q" class="form-control" placeholder="Search description..."
             value="<?= htmlspecialchars($q) ?>">
    </div>
    <div class="col-md-3">
      <select name="subject_id" class="form-select">
        <option value="">All subjects</option>
        <?php foreach ($subjects as $s): ?>
          <option value="<?= $s['id'] ?>" <?= ((string)$s['id'] === $subject) ? 'selected' : '' ?>>
            <?= htmlspecialchars($s['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <select name="status" class="form-select">
        <option value="">All statuses</option>
        <?php foreach (['pending', 'approved', 'rejected'] as $st): ?>
          <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2 d-grid">
      <button type="submit" class="btn btn-outline-primary">Filter</button>
    </div>
  </div>
  <?php if ($q !== '' || $status !== '' || $subject !== ''): ?>
    <div class="mt-2"><a href="help_requests.php">Clear filters</a></div>
  <?php endif; ?>
</form>

<?php if (empty($requests)): ?>
  <div class="alert alert-info">No requests found.</div>
<?php else: ?>
  <div class="table-responsive">
    <table class="table table-bordered align-middle bg-white">
      <thead class="table-light">
        <tr>
          <th>Subject</th>
          <th>Description</th>
          <th>Status</th>
          <th>Admin note</th>
          <th>Date</th>
          <th style="width:220px">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($requests as $r): ?>
        <tr>
          <td><?= htmlspecialchars($r['subject_name']) ?></td>
          <td><?= nl2br(htmlspecialchars($r['description'])) ?></td>
          <td><span class="badge text-bg-<?= $badge[$r['status']] ?>"><?= ucfirst($r['status']) ?></span></td>
          <td><?= htmlspecialchars($r['admin_note'] ?? '-') ?></td>
          <td><?= date('d M Y', strtotime($r['created_at'])) ?></td>
          <td>
            <a href="help_request_videos.php?id=<?= $r['id'] ?>" class="btn btn-sm btn-outline-primary mb-1">Videos</a>
            <?php if ($r['status'] === 'pending'): ?>
              <a href="help_request_edit.php?id=<?= $r['id'] ?>" class="btn btn-sm btn-outline-secondary mb-1">Edit</a>
              <form method="post" class="d-inline"
                    onsubmit="return confirm('Delete this request? This cannot be undone.');">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $r['id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger mb-1">Delete</button>
              </form>
            <?php else: ?>
              <span class="text-muted">Locked</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php include 'config/includes/footer.php'; ?>