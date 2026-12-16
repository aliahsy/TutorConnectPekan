<?php
require_once 'config/auth_check.php';
require_once 'config/db.php';
requireLogin();

$uid  = (int)$_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';
$sid  = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

// Load the session
$stmt = $conn->prepare(
    "SELECT s.id, s.tutor_id, s.title, s.date_time, s.mode, s.location, s.capacity, s.status,
            sub.name AS subject_name, u.name AS tutor_name,
            (SELECT COUNT(*) FROM bookings b WHERE b.session_id = s.id AND b.status = 'booked') AS booked
     FROM sessions s
     JOIN subjects sub ON s.subject_id = sub.id
     JOIN users u ON s.tutor_id = u.id
     WHERE s.id = ?"
);
$stmt->bind_param("i", $sid);
$stmt->execute();
$session = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$session) {
    $_SESSION['error'] = 'Session not found.';
    header("Location: sessions.php");
    exit;
}
if ($role !== 'admin' && (int)$session['tutor_id'] !== $uid) {
    $_SESSION['error'] = 'You can only view bookings for your own sessions.';
    header("Location: sessions.php");
    exit;
}

// ---- Cancel a participant's booking (frees a seat) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    $bid = (int)($_POST['booking_id'] ?? 0);

    $stmt = $conn->prepare(
        "UPDATE bookings SET status = 'cancelled' WHERE id = ? AND session_id = ? AND status = 'booked'"
    );
    $stmt->bind_param("ii", $bid, $sid);
    $stmt->execute();
    $changed = $stmt->affected_rows > 0;
    $stmt->close();

    if ($changed) {
        // Reopen the session if it had been full
        $stmt = $conn->prepare(
            "UPDATE sessions SET status = 'open' WHERE id = ? AND status = 'full' AND capacity > ?"
        );
        $count = max(0, (int)$session['booked'] - 1);
        $stmt->bind_param("ii", $sid, $count);
        $stmt->execute();
        $stmt->close();
        $_SESSION['success'] = 'Participant booking cancelled.';
    } else {
        $_SESSION['error'] = 'Booking not found.';
    }

    header("Location: session_bookings.php?id=" . $sid);
    exit;
}

// ---- Participants ----
$stmt = $conn->prepare(
    "SELECT b.id AS booking_id, b.status, b.created_at, us.name, us.email
     FROM bookings b
     JOIN users us ON b.student_id = us.id
     WHERE b.session_id = ?
     ORDER BY b.created_at ASC"
);
$stmt->bind_param("i", $sid);
$stmt->execute();
$bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$statusBadge = ['booked' => 'primary', 'cancelled' => 'secondary'];
$sessionBadge = ['open' => 'success', 'full' => 'warning', 'cancelled' => 'secondary'];

$pageTitle = 'Session Bookings - TutorConnect Pekan';
include 'config/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="page-title mb-0">Session Bookings</h1>
  <a href="sessions.php" class="btn btn-outline-secondary">&larr; Back to Sessions</a>
</div>

<?php if (!empty($_SESSION['success'])): ?>
  <div class="alert alert-success"><?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
<?php endif; ?>
<?php if (!empty($_SESSION['error'])): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
<?php endif; ?>

<div class="card shadow-sm mb-3">
  <div class="card-body">
    <h5 class="card-title mb-2"><?= htmlspecialchars($session['title']) ?></h5>
    <p class="mb-1">
      <strong>Subject:</strong> <?= htmlspecialchars($session['subject_name']) ?>
      &nbsp;|&nbsp; <strong>Tutor:</strong> <?= htmlspecialchars($session['tutor_name']) ?>
      &nbsp;|&nbsp; <strong>Status:</strong>
      <span class="badge text-bg-<?= $sessionBadge[$session['status']] ?>"><?= ucfirst($session['status']) ?></span>
    </p>
    <p class="mb-1">
      <strong>When:</strong> <?= date('d M Y, g:i A', strtotime($session['date_time'])) ?>
      &nbsp;|&nbsp; <strong>Mode:</strong> <?= $session['mode'] === 'in-person' ? 'In-person' : 'Online' ?>
      &nbsp;|&nbsp; <strong>Location:</strong> <?= htmlspecialchars($session['location'] ?: '-') ?>
    </p>
    <p class="mb-0"><strong>Seats:</strong> <?= (int)$session['booked'] ?> / <?= (int)$session['capacity'] ?></p>
  </div>
</div>

<?php if (empty($bookings)): ?>
  <div class="alert alert-info">No one has booked this session yet.</div>
<?php else: ?>
  <div class="table-responsive">
    <table class="table table-bordered align-middle bg-white">
      <thead class="table-light">
        <tr>
          <th>#</th>
          <th>Student</th>
          <th>Email</th>
          <th>Booked at</th>
          <th>Status</th>
          <th style="width:140px">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php $i = 1; foreach ($bookings as $b): ?>
        <tr>
          <td><?= $i++ ?></td>
          <td><?= htmlspecialchars($b['name']) ?></td>
          <td><?= htmlspecialchars($b['email']) ?></td>
          <td><?= date('d M Y, g:i A', strtotime($b['created_at'])) ?></td>
          <td><span class="badge text-bg-<?= $statusBadge[$b['status']] ?>"><?= ucfirst($b['status']) ?></span></td>
          <td>
            <?php if ($b['status'] === 'booked'): ?>
              <form method="post" class="d-inline"
                    onsubmit="return confirm('Cancel this participant\'s booking?');">
                <input type="hidden" name="action" value="cancel">
                <input type="hidden" name="id" value="<?= $sid ?>">
                <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger">Cancel</button>
              </form>
            <?php else: ?>
              <span class="text-muted">-</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php include 'config/includes/footer.php'; ?>
