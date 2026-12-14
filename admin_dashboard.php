<?php
require_once 'config/auth_check.php';
require_once 'config/db.php';
requireRole(['admin']);

// Helper for simple counts (these queries contain no user input)
function getCount($conn, $sql) {
    $res = $conn->query($sql);
    return $res ? (int)$res->fetch_row()[0] : 0;
}

$totalUsers     = getCount($conn, "SELECT COUNT(*) FROM users");
$totalStudents  = getCount($conn, "SELECT COUNT(*) FROM users WHERE role = 'student'");
$totalTutors    = getCount($conn, "SELECT COUNT(*) FROM users WHERE role = 'tutor'");
$totalSessions  = getCount($conn, "SELECT COUNT(*) FROM sessions");
$totalBookings  = getCount($conn, "SELECT COUNT(*) FROM bookings WHERE status = 'booked'");
$totalResources = getCount($conn, "SELECT COUNT(*) FROM resources");

$reqPending  = getCount($conn, "SELECT COUNT(*) FROM help_requests WHERE status = 'pending'");
$reqApproved = getCount($conn, "SELECT COUNT(*) FROM help_requests WHERE status = 'approved'");
$reqRejected = getCount($conn, "SELECT COUNT(*) FROM help_requests WHERE status = 'rejected'");
$reqTotal    = $reqPending + $reqApproved + $reqRejected;

// Requests per subject (includes subjects with zero requests)
$perSubject = $conn->query(
    "SELECT s.name, COUNT(hr.id) AS total
     FROM subjects s
     LEFT JOIN help_requests hr ON hr.subject_id = s.id
     GROUP BY s.id, s.name
     ORDER BY total DESC, s.name"
)->fetch_all(MYSQLI_ASSOC);

// Latest pending requests
$recent = $conn->query(
    "SELECT hr.id, hr.created_at, u.name AS student_name, s.name AS subject_name
     FROM help_requests hr
     JOIN users u ON hr.student_id = u.id
     JOIN subjects s ON hr.subject_id = s.id
     WHERE hr.status = 'pending'
     ORDER BY hr.created_at DESC
     LIMIT 5"
)->fetch_all(MYSQLI_ASSOC);

$maxSubject = 0;
foreach ($perSubject as $row) {
    if ($row['total'] > $maxSubject) $maxSubject = $row['total'];
}

$pageTitle = 'Admin Dashboard - TutorConnect Pekan';
include 'config/includes/header.php';
?>

<h1 class="page-title">Admin Dashboard</h1>
<p class="text-muted">A summary of activity across TutorConnect Pekan.</p>

<!-- Summary cards -->
<div class="row g-3 mb-4">
  <?php
  $cards = [
    ['Users',            $totalUsers,     'primary'],
    ['Students',         $totalStudents,  'info'],
    ['Tutors',           $totalTutors,    'info'],
    ['Tutoring sessions',$totalSessions,  'success'],
    ['Active bookings',  $totalBookings,  'success'],
    ['Learning resources',$totalResources,'secondary'],
  ];
  foreach ($cards as $c): ?>
    <div class="col-6 col-md-4 col-lg-2">
      <div class="card shadow-sm border-<?= $c[2] ?> h-100">
        <div class="card-body text-center">
          <div class="fs-2 fw-bold text-<?= $c[2] ?>"><?= $c[1] ?></div>
          <div class="small text-muted"><?= $c[0] ?></div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <!-- Help request status -->
  <div class="col-md-6">
    <div class="card shadow-sm h-100">
      <div class="card-header bg-white fw-bold">Help requests by status</div>
      <div class="card-body">
        <p class="mb-2">Total requests: <strong><?= $reqTotal ?></strong></p>
        <?php
        $bars = [['Pending', $reqPending, 'warning'], ['Approved', $reqApproved, 'success'], ['Rejected', $reqRejected, 'danger']];
        foreach ($bars as $b):
          $pct = $reqTotal > 0 ? round($b[1] / $reqTotal * 100) : 0; ?>
          <div class="mb-2">
            <div class="d-flex justify-content-between small">
              <span><?= $b[0] ?></span><span><?= $b[1] ?> (<?= $pct ?>%)</span>
            </div>
            <div class="progress">
              <div class="progress-bar bg-<?= $b[2] ?>" style="width: <?= $pct ?>%"></div>
            </div>
          </div>
        <?php endforeach; ?>
        <a href="admin_help_requests.php?status=pending" class="btn btn-sm btn-outline-primary mt-2">
          Review pending requests
        </a>
      </div>
    </div>
  </div>

  <!-- Requests per subject -->
  <div class="col-md-6">
    <div class="card shadow-sm h-100">
      <div class="card-header bg-white fw-bold">Help requests by subject</div>
      <div class="card-body">
        <?php foreach ($perSubject as $row):
          $w = $maxSubject > 0 ? round($row['total'] / $maxSubject * 100) : 0; ?>
          <div class="mb-2">
            <div class="d-flex justify-content-between small">
              <span><?= htmlspecialchars($row['name']) ?></span><span><?= $row['total'] ?></span>
            </div>
            <div class="progress">
              <div class="progress-bar" style="width: <?= $w ?>%"></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<!-- Latest pending -->
<div class="card shadow-sm mt-3">
  <div class="card-header bg-white fw-bold">Latest pending requests</div>
  <div class="card-body">
    <?php if (empty($recent)): ?>
      <p class="mb-0 text-muted">No pending requests.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>Student</th><th>Subject</th><th>Date</th></tr></thead>
          <tbody>
          <?php foreach ($recent as $r): ?>
            <tr>
              <td><?= htmlspecialchars($r['student_name']) ?></td>
              <td><?= htmlspecialchars($r['subject_name']) ?></td>
              <td><?= date('d M Y', strtotime($r['created_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php include 'config/includes/footer.php'; ?>