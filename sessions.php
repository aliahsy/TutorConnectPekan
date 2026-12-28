<?php
require_once 'config/auth_check.php';
require_once 'config/db.php';
requireLogin();

$role = $_SESSION['role'] ?? '';
$uid  = (int)$_SESSION['user_id'];

// Subjects for the filter dropdown
$subjects = [];
$res = $conn->query("SELECT id, name FROM subjects ORDER BY name");
while ($row = $res->fetch_assoc()) {
    $subjects[] = $row;
}

// ---- Search and filter ----
$q       = trim($_GET['q'] ?? '');
$subject = $_GET['subject_id'] ?? '';
$mode    = $_GET['mode'] ?? '';
$status  = $_GET['status'] ?? '';

$sql = "SELECT s.id, s.title, s.date_time, s.mode, s.location, s.capacity, s.status, s.tutor_id, s.lat, s.lng,
               sub.name AS subject_name, u.name AS tutor_name,
               (SELECT COUNT(*) FROM bookings b WHERE b.session_id = s.id AND b.status = 'booked') AS booked
        FROM sessions s
        JOIN subjects sub ON s.subject_id = sub.id
        JOIN users u ON s.tutor_id = u.id
        WHERE 1=1";
$types  = "";
$params = [];

if ($q !== '') {
    $sql .= " AND s.title LIKE ?";
    $types .= "s";
    $params[] = "%" . $q . "%";
}
if ($subject !== '' && ctype_digit($subject)) {
    $sql .= " AND s.subject_id = ?";
    $types .= "i";
    $params[] = (int)$subject;
}
if (in_array($mode, ['online', 'in-person'], true)) {
    $sql .= " AND s.mode = ?";
    $types .= "s";
    $params[] = $mode;
}
if (in_array($status, ['open', 'full', 'cancelled'], true)) {
    $sql .= " AND s.status = ?";
    $types .= "s";
    $params[] = $status;
}

$sql .= " ORDER BY s.date_time ASC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$sessions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Points for the overview map. Cancelled sessions and sessions without a pin are skipped.
$mapPoints = [];
foreach ($sessions as $s) {
    if ($s['lat'] === null || $s['lng'] === null || $s['status'] === 'cancelled') {
        continue;
    }
    $mapPoints[] = [
        'lat'      => (float)$s['lat'],
        'lng'      => (float)$s['lng'],
        'title'    => $s['title'],
        'subject'  => $s['subject_name'],
        'when'     => date('d M Y, g:i A', strtotime($s['date_time'])),
        'mode'     => $s['mode'],
        'location' => $s['location'] ?? '',
    ];
}
$useMap = !empty($mapPoints);

// For students: which sessions has this student already booked?
$myBooked = [];
if ($role === 'student') {
    $stmt = $conn->prepare("SELECT session_id FROM bookings WHERE student_id = ? AND status = 'booked'");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $r = $stmt->get_result();
    while ($row = $r->fetch_assoc()) {
        $myBooked[(int)$row['session_id']] = true;
    }
    $stmt->close();
}

$modeBadge   = ['online' => 'info', 'in-person' => 'secondary'];
$statusBadge = ['open' => 'success', 'full' => 'warning', 'cancelled' => 'secondary'];

$pageTitle = 'Tutoring Sessions - TutorConnect Pekan';
include 'config/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="page-title mb-0">Tutoring Sessions</h1>
  <?php if (in_array($role, ['tutor', 'admin'], true)): ?>
    <a href="session_add.php" class="btn btn-primary">+ New Session</a>
  <?php endif; ?>
</div>

<?php if (!empty($_SESSION['success'])): ?>
  <div class="alert alert-success"><?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
<?php endif; ?>
<?php if (!empty($_SESSION['error'])): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
<?php endif; ?>

<?php if ($useMap): ?>
  <div class="card shadow-sm mb-3">
    <div class="card-header bg-white fw-bold">Session locations</div>
    <div class="card-body">
      <div id="sessionsMap" class="map-view" aria-label="Map showing session locations"></div>
    </div>
  </div>
<?php elseif (!empty($sessions)): ?>
  <div class="alert alert-info">No sessions have a map pin yet. Tutors can add one when creating or editing a session.</div>
<?php endif; ?>

<form method="get" class="card card-body shadow-sm mb-3">
  <div class="row g-2">
    <div class="col-md-3">
      <input type="text" name="q" class="form-control" placeholder="Search title..."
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
    <div class="col-md-2">
      <select name="mode" class="form-select">
        <option value="">All modes</option>
        <option value="online" <?= $mode === 'online' ? 'selected' : '' ?>>Online</option>
        <option value="in-person" <?= $mode === 'in-person' ? 'selected' : '' ?>>In-person</option>
      </select>
    </div>
    <div class="col-md-2">
      <select name="status" class="form-select">
        <option value="">All statuses</option>
        <?php foreach (['open', 'full', 'cancelled'] as $st): ?>
          <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2 d-grid">
      <button type="submit" class="btn btn-outline-primary">Filter</button>
    </div>
  </div>
  <?php if ($q !== '' || $subject !== '' || $mode !== '' || $status !== ''): ?>
    <div class="mt-2"><a href="sessions.php">Clear filters</a></div>
  <?php endif; ?>
</form>

<?php if (empty($sessions)): ?>
  <div class="alert alert-info">No sessions found.</div>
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
          <th>Seats</th>
          <th>Status</th>
          <th style="width:240px">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($sessions as $s): ?>
        <?php
          // Effective status: a full session shows as full even before it is saved
          $eff = $s['status'];
          if ($eff !== 'cancelled' && (int)$s['booked'] >= (int)$s['capacity']) {
              $eff = 'full';
          }
          $isOwner = ((int)$s['tutor_id'] === $uid);
          $canManage = ($role === 'admin') || ($role === 'tutor' && $isOwner);
        ?>
        <tr>
          <td class="fw-semibold"><?= htmlspecialchars($s['title']) ?></td>
          <td><?= htmlspecialchars($s['subject_name']) ?></td>
          <td><?= htmlspecialchars($s['tutor_name']) ?></td>
          <td><?= date('d M Y, g:i A', strtotime($s['date_time'])) ?></td>
          <td><span class="badge text-bg-<?= $modeBadge[$s['mode']] ?>"><?= $s['mode'] === 'in-person' ? 'In-person' : 'Online' ?></span></td>
          <td><?= htmlspecialchars($s['location'] ?: '-') ?></td>
          <td><?= (int)$s['booked'] ?> / <?= (int)$s['capacity'] ?></td>
          <td><span class="badge text-bg-<?= $statusBadge[$eff] ?>"><?= ucfirst($eff) ?></span></td>
          <td>
            <?php if ($role === 'student'): ?>
              <?php if ($eff === 'cancelled'): ?>
                <span class="text-muted">Cancelled</span>
              <?php elseif (isset($myBooked[(int)$s['id']])): ?>
                <span class="badge text-bg-primary">Booked</span>
                <a href="my_bookings.php" class="btn btn-sm btn-outline-primary mb-1">My Bookings</a>
              <?php elseif ($eff === 'full'): ?>
                <span class="text-muted">Full</span>
              <?php else: ?>
                <form method="post" action="session_book.php" class="d-inline"
                      onsubmit="return confirm('Book this session?');">
                  <input type="hidden" name="session_id" value="<?= (int)$s['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-success">Book</button>
                </form>
              <?php endif; ?>
            <?php endif; ?>

            <?php if ($canManage): ?>
              <?php if ($s['status'] !== 'cancelled'): ?>
                <a href="session_edit.php?id=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline-secondary mb-1">Edit</a>
                <form method="post" action="session_delete.php" class="d-inline"
                      onsubmit="return confirm('Cancel this session? Bookings will no longer be valid.');">
                  <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger mb-1">Cancel</button>
                </form>
              <?php endif; ?>
              <a href="session_bookings.php?id=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline-primary mb-1">Bookings</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php if ($useMap): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var el = document.getElementById('sessionsMap');
  if (!el || typeof L === 'undefined') {
    return;
  }

  var points = <?= json_encode($mapPoints, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  var map = L.map(el, { scrollWheelZoom: false, zoomAnimation: !reduceMotion });
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
  }).addTo(map);

  function esc(value) {
    return String(value === null || value === undefined ? '' : value).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  var bounds = [];
  points.forEach(function (p) {
    var marker = L.marker([p.lat, p.lng]).addTo(map);
    var parts = ['<strong>' + esc(p.title) + '</strong>', esc(p.subject), esc(p.when)];
    parts.push(esc(p.mode === 'in-person' ? 'In-person' : 'Online'));
    if (p.location) {
      parts.push(esc(p.location));
    }
    marker.bindPopup(parts.join('<br>'));
    bounds.push([p.lat, p.lng]);
  });

  if (bounds.length === 1) {
    map.setView(bounds[0], 14);
  } else if (bounds.length > 1) {
    map.fitBounds(bounds, { padding: [24, 24] });
  }
});
</script>
<?php endif; ?>

<?php include 'config/includes/footer.php'; ?>
