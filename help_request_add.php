<?php
require_once 'config/auth_check.php';
require_once 'config/db.php';
requireRole(['student']);

$errors = [];
$subject_id = '';
$description = '';

// Load subjects for the dropdown
$subjects = [];
$result = $conn->query("SELECT id, name FROM subjects ORDER BY name");
while ($row = $result->fetch_assoc()) {
    $subjects[] = $row;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subject_id  = trim($_POST['subject_id'] ?? '');
    $description = trim($_POST['description'] ?? '');

    // Server-side validation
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

    $len = mb_strlen($description);
    if ($description === '') {
        $errors['description'] = 'Please describe what you need help with.';
    } elseif ($len < 10) {
        $errors['description'] = 'Description must be at least 10 characters.';
    } elseif ($len > 1000) {
        $errors['description'] = 'Description must be 1000 characters or fewer.';
    }

    if (empty($errors)) {
        $student_id = (int)$_SESSION['user_id'];
        $sid = (int)$subject_id;

        // Duplicate check: one pending request per subject
        $stmt = $conn->prepare(
            "SELECT id FROM help_requests WHERE student_id = ? AND subject_id = ? AND status = 'pending'"
        );
        $stmt->bind_param("ii", $student_id, $sid);
        $stmt->execute();
        $stmt->store_result();
        $isDuplicate = $stmt->num_rows > 0;
        $stmt->close();

        if ($isDuplicate) {
            $errors['general'] = 'You already have a pending request for this subject.';
        } else {
            $stmt = $conn->prepare(
                "INSERT INTO help_requests (student_id, subject_id, description) VALUES (?, ?, ?)"
            );
            $stmt->bind_param("iis", $student_id, $sid, $description);
            if ($stmt->execute()) {
                $_SESSION['success'] = 'Your help request has been submitted.';
                $stmt->close();
                header("Location: help_request_add.php");
                exit;
            } else {
                $errors['general'] = 'Something went wrong. Please try again.';
            }
            $stmt->close();
        }
    }
}

$pageTitle = 'Request Help - TutorConnect Pekan';
include 'config/includes/header.php';
?>

<h1 class="page-title">Request Help</h1>
<p>Tell us which subject you need help with and a tutor or admin will review your request.</p>

<?php if (!empty($_SESSION['success'])): ?>
  <div class="alert alert-success">
    <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
  </div>
<?php endif; ?>

<?php if (isset($errors['general'])): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($errors['general']) ?></div>
<?php endif; ?>

<div class="card shadow-sm">
  <div class="card-body">
    <form method="post" id="helpForm" novalidate>
      <div class="mb-3">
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
        <div class="invalid-feedback" id="subjectError">
          <?= htmlspecialchars($errors['subject_id'] ?? 'Please choose a subject.') ?>
        </div>
      </div>

      <div class="mb-3">
        <label for="description" class="form-label">What do you need help with?</label>
        <textarea name="description" id="description" rows="5" maxlength="1000"
                  class="form-control <?= isset($errors['description']) ? 'is-invalid' : '' ?>"><?= htmlspecialchars($description) ?></textarea>
        <div class="invalid-feedback" id="descError">
          <?= htmlspecialchars($errors['description'] ?? 'Please enter at least 10 characters.') ?>
        </div>
      </div>

      <button type="submit" class="btn btn-primary">Submit Request</button>
    </form>
  </div>
</div>

<script>
// Client-side validation (the server checks again in PHP)
document.getElementById('helpForm').addEventListener('submit', function (e) {
  var subject = document.getElementById('subject_id');
  var desc = document.getElementById('description');
  var ok = true;

  if (subject.value === '') {
    subject.classList.add('is-invalid'); ok = false;
  } else {
    subject.classList.remove('is-invalid');
  }

  if (desc.value.trim().length < 10) {
    desc.classList.add('is-invalid'); ok = false;
  } else {
    desc.classList.remove('is-invalid');
  }

  if (!ok) e.preventDefault();
});
</script>

<?php include 'config/includes/footer.php'; ?>