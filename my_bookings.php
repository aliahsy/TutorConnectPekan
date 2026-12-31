<?php
require_once 'config/auth_check.php';
require_once 'config/db.php';
requireRole(['student']);

$uid = (int)$_SESSION['user_id'];

// ---- Cancel a booking ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    $bid = (int)($_POST['booking_id'] ?? 0);

    $stmt = $conn->prepare(
        "SELECT id, session_id FROM bookings WHERE id = ? AND student_id = ? AND status = 'booked'"
    );
    $stmt->bind_param("ii", $bid, $uid);
    $stmt->execute();
    $booking = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($booking) {
        $stmt = $conn->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ?");
        $stmt->bind_param("i", $bid);
        $stmt->execute();
        $stmt->close();

        // If the session was full, reopen it now that a seat is free
        $sid = (int)$booking['session_id'];
        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS booked FROM bookings WHERE session_id = ? AND status = 'booked'"
        );
        $stmt->bind_param("i", $sid);
        $stmt->execute();
        $count = (int)$stmt->get_result()->fetch_assoc()['booked'];
        $stmt->close();

        $stmt = $conn->prepare(
            "UPDATE sessions SET status = 'open' WHERE id = ? AND status = 'full' AND capacity > ?"
        );
        $stmt->bind_param("ii", $sid, $count);
        $stmt->execute();
        $stmt->close();

        $_SESSION['success'] = 'Booking cancelled.';
    } else {
        $_SESSION['error'] = 'Booking not found.';
    }

    header("Location: my_bookings.php");
    exit;
}

// ---- List this student's bookings ----
$stmt = $conn->prepare(
    "SELECT b.id AS booking_id, b.status AS booking_status, b.created_at,
            s.id AS session_id, s.title, s.date_time, s.mode, s.location,
            s.capacity, s.status AS session_status,
            sub.name AS subject_name, u.name AS tutor_name,
            (SELECT COUNT(*) FROM bookings b2 WHERE b2.session_id = s.id AND b2.status = 'booked') AS booked
     FROM bookings b
     JOIN sessions s ON b.session_id = s.id
     JOIN subjects sub ON s.subject_id = sub.id
     JOIN users u ON s.tutor_id = u.id
     WHERE b.student_id = ?
     ORDER BY s.date_time DESC"
);
$stmt->bind_param("i", $uid);
$stmt->execute();
$bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$bookingBadge = ['booked' => 'primary', 'cancelled' => 'secondary'];
$modeBadge    = ['online' => 'info', 'in-person' => 'secondary'];

$pageTitle = 'My Bookings - TutorConnect Pekan';
include 'config/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="page-title mb-0">My Bookings</h1>
  <a href="sessions.php" class="btn btn-outline-primary">Browse Sessions</a>
</div>

<?php if (!empty($_SESSION['success'])): ?>
  <div class="alert alert-success"><?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
<?php endif; ?>
<?php if (!empty($_SESSION['error'])): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
<?php endif; ?>

<?php if (empty($bookings)): ?>
  <div class="alert alert-info">You have not booked any sessions yet. <a href="sessions.php">Browse sessions</a>.</div>
<?php else: ?>
  <div class="table-responsive">
    <table class="table table-bordered align-middle bg-white">
      <thead class="table-light">
        <tr>
          <th>Session</th>
          <th>Subject</th>
          <th>Tutor</th>
          <th>When</th>
          <th>Mode</th>
          <th>Location</th>
          <th>Booking</th>
          <th>Session</th>
          <th style="width:140px">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($bookings as $b): ?>
        <?php
          $sessionCancelled = ($b['session_status'] === 'cancelled');
          $canCancel = ($b['booking_status'] === 'booked' && !$sessionCancelled);
        ?>
        <tr>
          <td class="fw-semibold"><?= htmlspecialchars($b['title']) ?></td>
          <td><?= htmlspecialchars($b['subject_name']) ?></td>
          <td><?= htmlspecialchars($b['tutor_name']) ?></td>
          <td><?= date('d M Y, g:i A', strtotime($b['date_time'])) ?></td>
          <td><span class="badge text-bg-<?= $modeBadge[$b['mode']] ?>"><?= $b['mode'] === 'in-person' ? 'In-person' : 'Online' ?></span></td>
          <td><?= htmlspecialchars($b['location'] ?: '-') ?></td>
          <td><span class="badge text-bg-<?= $bookingBadge[$b['booking_status']] ?>"><?= ucfirst($b['booking_status']) ?></span></td>
          <td>
            <span class="badge text-bg-<?= $sessionCancelled ? 'secondary' : ($b['session_status'] === 'full' ? 'warning' : 'success') ?>">
              <?= ucfirst($b['session_status']) ?>
            </span>
          </td>
          <td>
            <?php if ($canCancel): ?>
              <form method="post" class="d-inline"
                    onsubmit="return confirm('Cancel this booking?');">
                <input type="hidden" name="action" value="cancel">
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
