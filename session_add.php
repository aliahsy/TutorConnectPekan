<?php
require_once 'config/auth_check.php';
require_once 'config/db.php';
requireRole(['tutor', 'admin']);

$uid = (int)$_SESSION['user_id'];

$errors = [];
$title      = '';
$subject_id = '';
$date_time  = '';
$mode       = 'online';
$location   = '';
$capacity   = '10';

// Subjects for the dropdown
$subjects = [];
$res = $conn->query("SELECT id, name FROM subjects ORDER BY name");
while ($row = $res->fetch_assoc()) {
    $subjects[] = $row;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title      = trim($_POST['title'] ?? '');
    $subject_id = trim($_POST['subject_id'] ?? '');
    $date_time  = trim($_POST['date_time'] ?? '');
    $mode       = $_POST['mode'] ?? 'online';
    $location   = trim($_POST['location'] ?? '');
    $capacity   = trim($_POST['capacity'] ?? '');

    // Title
    $tlen = mb_strlen($title);
    if ($title === '') {
        $errors['title'] = 'Please enter a session title.';
    } elseif ($tlen < 3) {
        $errors['title'] = 'Title must be at least 3 characters.';
    } elseif ($tlen > 150) {
        $errors['title'] = 'Title must be 150 characters or fewer.';
    }

    // Subject
    $sid = 0;
    if ($subject_id === '' || !ctype_digit($subject_id)) {
        $errors['subject_id'] = 'Please choose a subject.';
    } else {
        $sid = (int)$subject_id;
        $stmt = $conn->prepare("SELECT id FROM subjects WHERE id = ?");
        $stmt->bind_param("i", $sid);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows === 0) {
            $errors['subject_id'] = 'Invalid subject selected.';
        }
        $stmt->close();
    }

    // Date/time
    $dt = DateTime::createFromFormat('Y-m-d\TH:i', $date_time);
    $dateOk = $dt && $dt->format('Y-m-d\TH:i') === $date_time;
    if (!$dateOk) {
        $errors['date_time'] = 'Please choose a valid date and time.';
    } elseif ($dt <= new DateTime()) {
        $errors['date_time'] = 'The session must be in the future.';
    }

    // Mode
    if (!in_array($mode, ['online', 'in-person'], true)) {
        $errors['mode'] = 'Invalid mode selected.';
    }

    // Location
    $llen = mb_strlen($location);
    if ($mode === 'in-person' && $location === '') {
        $errors['location'] = 'Location is required for in-person sessions.';
    } elseif ($llen > 150) {
        $errors['location'] = 'Location must be 150 characters or fewer.';
    }

    // Capacity
    if ($capacity === '' || !ctype_digit($capacity)) {
        $errors['capacity'] = 'Please enter a valid capacity.';
    } else {
        $cap = (int)$capacity;
        if ($cap < 1 || $cap > 100) {
            $errors['capacity'] = 'Capacity must be between 1 and 100.';
        }
    }

    if (empty($errors)) {
        $cap = (int)$capacity;
        $date_time_sql = $dt->format('Y-m-d H:i:s');

        $stmt = $conn->prepare(
            "INSERT INTO sessions (tutor_id, subject_id, title, date_time, mode, location, capacity)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("iissssi", $uid, $sid, $title, $date_time_sql, $mode, $location, $cap);
        if ($stmt->execute()) {
            $stmt->close();
            $_SESSION['success'] = 'Session created successfully.';
            header("Location: sessions.php");
            exit;
        }
        $errors['general'] = 'Something went wrong. Please try again.';
        $stmt->close();
    }
}

$pageTitle = 'New Session - TutorConnect Pekan';
include 'config/includes/header.php';
?>

<h1 class="page-title">Create Tutoring Session</h1>

<?php if (isset($errors['general'])): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($errors['general']) ?></div>
<?php endif; ?>

<div class="card shadow-sm">
  <div class="card-body">
    <form method="post" id="sessionForm" novalidate>
      <div class="mb-3">
        <label for="title" class="form-label">Session title</label>
        <input type="text" name="title" id="title" maxlength="150"
               class="form-control <?= isset($errors['title']) ? 'is-invalid' : '' ?>"
               value="<?= htmlspecialchars($title) ?>">
        <div class="invalid-feedback"><?= htmlspecialchars($errors['title'] ?? 'Please enter a title.') ?></div>
      </div>

      <div class="row">
        <div class="col-md-6 mb-3">
          <label for="subject_id" class="form-label">Subject</label>
          <select name="subject_id" id="subject_id"
                  class="form-select <?= isset($errors['subject_id']) ? 'is-invalid' : '' ?>">
            <option value="">-- Choose a subject --</option>
            <?php foreach ($subjects as $s): ?>
              <option value="<?= $s['id'] ?>" <?= ((string)$s['id'] === $subject_id) ? 'selected' : '' ?>>
                <?= htmlspecialchars($s['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div class="invalid-feedback"><?= htmlspecialchars($errors['subject_id'] ?? 'Please choose a subject.') ?></div>
        </div>

        <div class="col-md-6 mb-3">
          <label for="date_time" class="form-label">Date &amp; time</label>
          <input type="datetime-local" name="date_time" id="date_time"
                 class="form-control <?= isset($errors['date_time']) ? 'is-invalid' : '' ?>"
                 value="<?= htmlspecialchars($date_time) ?>">
          <div class="invalid-feedback"><?= htmlspecialchars($errors['date_time'] ?? 'Please choose a date and time.') ?></div>
        </div>
      </div>

      <div class="row">
        <div class="col-md-4 mb-3">
          <label for="mode" class="form-label">Mode</label>
          <select name="mode" id="mode" class="form-select <?= isset($errors['mode']) ? 'is-invalid' : '' ?>">
            <option value="online" <?= $mode === 'online' ? 'selected' : '' ?>>Online</option>
            <option value="in-person" <?= $mode === 'in-person' ? 'selected' : '' ?>>In-person</option>
          </select>
          <div class="invalid-feedback"><?= htmlspecialchars($errors['mode'] ?? 'Invalid mode.') ?></div>
        </div>

        <div class="col-md-5 mb-3">
          <label for="location" class="form-label">Location</label>
          <input type="text" name="location" id="location" maxlength="150"
                 class="form-control <?= isset($errors['location']) ? 'is-invalid' : '' ?>"
                 placeholder="e.g. Dewan Pekan / Online" value="<?= htmlspecialchars($location) ?>">
          <div class="invalid-feedback"><?= htmlspecialchars($errors['location'] ?? 'Location is required for in-person sessions.') ?></div>
        </div>

        <div class="col-md-3 mb-3">
          <label for="capacity" class="form-label">Capacity</label>
          <input type="number" name="capacity" id="capacity" min="1" max="100"
                 class="form-control <?= isset($errors['capacity']) ? 'is-invalid' : '' ?>"
                 value="<?= htmlspecialchars($capacity) ?>">
          <div class="invalid-feedback"><?= htmlspecialchars($errors['capacity'] ?? 'Capacity must be 1-100.') ?></div>
        </div>
      </div>

      <button type="submit" class="btn btn-primary">Create Session</button>
      <a href="sessions.php" class="btn btn-outline-secondary">Cancel</a>
    </form>
  </div>
</div>

<script>
document.getElementById('sessionForm').addEventListener('submit', function (e) {
  var title = document.getElementById('title');
  var subject = document.getElementById('subject_id');
  var dt = document.getElementById('date_time');
  var mode = document.getElementById('mode');
  var location = document.getElementById('location');
  var capacity = document.getElementById('capacity');
  var ok = true;

  function setInvalid(el, bad) {
    if (bad) { el.classList.add('is-invalid'); ok = false; }
    else { el.classList.remove('is-invalid'); }
  }

  setInvalid(title, title.value.trim().length < 3);
  setInvalid(subject, subject.value === '');
  setInvalid(dt, dt.value === '' || new Date(dt.value) <= new Date());
  setInvalid(mode, mode.value !== 'online' && mode.value !== 'in-person');
  setInvalid(location, mode.value === 'in-person' && location.value.trim() === '');
  setInvalid(capacity, capacity.value === '' || capacity.value < 1 || capacity.value > 100);

  if (!ok) e.preventDefault();
});
</script>

<?php include 'config/includes/footer.php'; ?>
