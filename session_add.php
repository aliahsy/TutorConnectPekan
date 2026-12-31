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
$lat        = '';
$lng        = '';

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
    $lat        = trim($_POST['lat'] ?? '');
    $lng        = trim($_POST['lng'] ?? '');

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

    // Optional map pin
    $latVal = null;
    $lngVal = null;
    if ($lat !== '' || $lng !== '') {
        if (!is_numeric($lat) || !is_numeric($lng)) {
            $errors['coords'] = 'The map pin is invalid. Click the map again to set it.';
        } else {
            $latVal = (float)$lat;
            $lngVal = (float)$lng;
            if ($latVal < -90 || $latVal > 90 || $lngVal < -180 || $lngVal > 180) {
                $errors['coords'] = 'The map pin is outside the valid range.';
            }
        }
    }

    if (empty($errors)) {
        $cap = (int)$capacity;
        $date_time_sql = $dt->format('Y-m-d H:i:s');

        $stmt = $conn->prepare(
            "INSERT INTO sessions (tutor_id, subject_id, title, date_time, mode, location, capacity, lat, lng)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("iissssidd", $uid, $sid, $title, $date_time_sql, $mode, $location, $cap, $latVal, $lngVal);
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
$useMap = true;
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

      <div class="mb-3">
        <span class="form-label d-block">Pin on map <span class="text-muted">(optional)</span></span>
        <div class="d-flex flex-wrap gap-2 mb-2">
          <button type="button" id="findLocation" class="btn btn-outline-primary btn-sm">Find location on map</button>
          <button type="button" id="clearLocation" class="btn btn-outline-secondary btn-sm">Remove pin</button>
        </div>
        <p class="small text-muted mb-2" id="mapStatus" role="status" aria-live="polite">
          Type a location above and click "Find location on map", or click the map to place a pin.
        </p>
        <div id="sessionMap" class="map-picker" aria-label="Map for choosing the session location"></div>
        <p class="small text-muted mt-2 mb-0" id="coordReadout">No pin placed.</p>
        <input type="hidden" name="lat" id="lat" value="<?= htmlspecialchars($lat) ?>">
        <input type="hidden" name="lng" id="lng" value="<?= htmlspecialchars($lng) ?>">
        <?php if (isset($errors['coords'])): ?>
          <div class="text-danger small mt-1"><?= htmlspecialchars($errors['coords']) ?></div>
        <?php endif; ?>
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

<script>
document.addEventListener('DOMContentLoaded', function () {
  var mapEl = document.getElementById('sessionMap');
  if (!mapEl || typeof L === 'undefined') {
    return;
  }

  var latInput = document.getElementById('lat');
  var lngInput = document.getElementById('lng');
  var statusEl = document.getElementById('mapStatus');
  var readout = document.getElementById('coordReadout');
  var findBtn = document.getElementById('findLocation');
  var clearBtn = document.getElementById('clearLocation');
  var locationInput = document.getElementById('location');

  var startLat = parseFloat(latInput.value);
  var startLng = parseFloat(lngInput.value);
  var hasStart = !isNaN(startLat) && !isNaN(startLng);
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  var map = L.map(mapEl, { scrollWheelZoom: false, zoomAnimation: !reduceMotion })
    .setView(hasStart ? [startLat, startLng] : [3.5, 103.4], hasStart ? 15 : 7);

  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
  }).addTo(map);

  var marker = null;

  function setPin(lat, lng, zoom) {
    if (marker) {
      marker.setLatLng([lat, lng]);
    } else {
      marker = L.marker([lat, lng]).addTo(map);
    }
    if (zoom) {
      map.setView([lat, lng], 15);
    }
    latInput.value = lat.toFixed(6);
    lngInput.value = lng.toFixed(6);
    readout.textContent = 'Pin at ' + lat.toFixed(6) + ', ' + lng.toFixed(6);
  }

  if (hasStart) {
    setPin(startLat, startLng, 15);
  }

  map.on('click', function (e) {
    setPin(e.latlng.lat, e.latlng.lng);
    statusEl.textContent = 'Pin placed. Click the map again to move it.';
  });

  clearBtn.addEventListener('click', function () {
    if (marker) {
      map.removeLayer(marker);
      marker = null;
    }
    latInput.value = '';
    lngInput.value = '';
    readout.textContent = 'No pin placed.';
    statusEl.textContent = 'Pin removed.';
  });

  findBtn.addEventListener('click', function () {
    var q = locationInput.value.trim();
    if (q.length < 3) {
      statusEl.textContent = 'Type at least 3 characters in the location field first.';
      locationInput.focus();
      return;
    }
    findBtn.disabled = true;
    statusEl.textContent = 'Looking up "' + q + '"...';
    fetch('geocode.php?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          statusEl.textContent = (data && data.error) ? data.error : 'Could not find that location.';
          return;
        }
        setPin(data.lat, data.lng, 15);
        statusEl.textContent = 'Found: ' + (data.label || q);
      })
      .catch(function () {
        statusEl.textContent = 'Could not reach the map service. Check your internet connection.';
      })
      .then(function () {
        findBtn.disabled = false;
      });
  });
});
</script>

<?php include 'config/includes/footer.php'; ?>
