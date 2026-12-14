<?php
require_once 'config/auth_check.php';
require_once 'config/db.php';
requireRole(['admin']);

// ---- Approve / reject (pending requests only) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'review') {
    $id       = (int)($_POST['id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $note     = trim($_POST['admin_note'] ?? '');

    if (!in_array($decision, ['approved', 'rejected'], true)) {
        $_SESSION['error'] = 'Invalid decision.';
    } elseif ($decision === 'rejected' && $note === '') {
        $_SESSION['error'] = 'Please write a note explaining why the request was rejected.';
    } elseif (mb_strlen($note) > 255) {
        $_SESSION['error'] = 'The note must be 255 characters or fewer.';
    } else {
        $stmt = $conn->prepare(
            "UPDATE help_requests SET status = ?, admin_note = ? WHERE id = ? AND status = 'pending'"
        );
        $stmt->bind_param("ssi", $decision, $note, $id);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            $_SESSION['success'] = 'Request ' . $decision . '.';
        } else {
            $_SESSION['error'] = 'That request was not found or has already been reviewed.';
        }
        $stmt->close();
    }
    header("Location: admin_help_requests.php");
    exit;
}

// ---- Delete any request ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    $stmt = $conn->prepare("DELETE FROM help_requests WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $_SESSION[$stmt->affected_rows > 0 ? 'success' : 'error'] =
        $stmt->affected_rows > 0 ? 'Request deleted.' : 'Request not found.';
    $stmt->close();
    header("Location: admin_help_requests.php");
    exit;
}

// ---- Filters ----
$subjects = [];
$res = $conn->query("SELECT id, name FROM subjects ORDER BY name");
while ($row = $res->fetch_assoc()) {
    $subjects[] = $row;
}

$status  = $_GET['status'] ?? '';
$subject = $_GET['subject_id'] ?? '';
$q       = trim($_GET['q'] ?? '');

$sql = "SELECT hr.id, hr.description, hr.status, hr.admin_note, hr.created_at,
               s.name AS subject_name, u.name AS student_name, u.email AS student_email
        FROM help_requests hr
        JOIN subjects s ON hr.subject_id = s.id
        JOIN users u ON hr.student_id = u.id
        WHERE 1=1";
$types  = "";
$params = [];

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
    $sql .= " AND (hr.description LIKE ? OR u.name LIKE ?)";
    $types .= "ss";
    $params[] = "%" . $q . "%";
    $params[] = "%" . $q . "%";
}
$sql .= " ORDER BY (hr.status = 'pending') DESC, hr.created_at DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$badge = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];

$pageTitle = 'Review Help Requests - TutorConnect Pekan';
include 'config/includes/header.php';
?>

<h1 class="page-title">Review Help Requests</h1>

<?php if (!empty($_SESSION['success'])): ?>
  <div class="alert alert-success"><?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
<?php endif; ?>
<?php if (!empty($_SESSION['error'])): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
<?php endif; ?>

<form method="get" class="card card-body shadow-sm mb-3">
  <div class="row g-2">
    <div class="col-md-4">
      <input type="text" name="q" class="form-control" placeholder="Search student or description..."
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
    <div class="mt-2"><a href="admin_help_requests.php">Clear filters</a></div>
  <?php endif; ?>
</form>

<?php if (empty($requests)): ?>
  <div class="alert alert-info">No requests found.</div>
<?php else: ?>
  <div class="table-responsive">
    <table class="table table-bordered align-middle bg-white">
      <thead class="table-light">
        <tr>
          <th>Student</th>
          <th>Subject</th>
          <th>Description</th>
          <th>Status</th>
          <th>Date</th>
          <th style="min-width:260px">Review</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($requests as $r): ?>
        <tr>
          <td>
            <?= htmlspecialchars($r['student_name']) ?><br>
            <small class="text-muted"><?= htmlspecialchars($r['student_email']) ?></small>
          </td>
          <td><?= htmlspecialchars($r['subject_name']) ?></td>
          <td><?= nl2br(htmlspecialchars($r['description'])) ?></td>
          <td><span class="badge text-bg-<?= $badge[$r['status']] ?>"><?= ucfirst($r['status']) ?></span></td>
          <td><?= date('d M Y', strtotime($r['created_at'])) ?></td>
          <td>
            <?php if ($r['status'] === 'pending'): ?>
              <form method="post" class="mb-2">
                <input type="hidden" name="action" value="review">
                <input type="hidden" name="id" value="<?= $r['id'] ?>">
                <input type="text" name="admin_note" class="form-control form-control-sm mb-1"
                       maxlength="255" placeholder="Note (required if rejecting)">
                <button type="submit" name="decision" value="approved" class="btn btn-sm btn-success">Approve</button>
                <button type="submit" name="decision" value="rejected" class="btn btn-sm btn-warning">Reject</button>
              </form>
            <?php else: ?>
              <div class="mb-2"><small>Note: <?= htmlspecialchars($r['admin_note'] ?: '-') ?></small></div>
            <?php endif; ?>
            <form method="post" onsubmit="return confirm('Delete this request permanently?');">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= $r['id'] ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php include 'config/includes/footer.php'; ?>