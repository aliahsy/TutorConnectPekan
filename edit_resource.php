<?php
require_once 'config/db.php';
require_once 'config/auth_check.php';
requireRole(['admin', 'tutor']);

$id = $_GET['id'] ?? '';
if (!is_numeric($id)) {
    header("Location: resources.php");
    exit;
}

$stmt = $conn->prepare("SELECT * FROM resources WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$resource = $stmt->get_result()->fetch_assoc();

if (!$resource) {
    die("Resource not found.");
}

if ($_SESSION['role'] === 'tutor' && $resource['user_id'] != $_SESSION['user_id']) {
    http_response_code(403);
    die("Access denied. You can only edit your own resources.");
}

$pageTitle = 'Edit Learning Resource';
$errors = [];
$subjectsResult = $conn->query("SELECT id, name FROM subjects ORDER BY name ASC");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subject_id  = $_POST['subject_id'] ?? '';
    $title       = trim($_POST['title'] ?? '');
    $level       = trim($_POST['level'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $link        = trim($_POST['link'] ?? '');

if (!is_numeric($subject_id)) $errors[] = "Please select a valid subject.";
if (strlen($title) < 3) $errors[] = "Title must be at least 3 characters long.";
if ($level === '') $errors[] = "Academic level is required.";
if (strlen($description) < 10) $errors[] = "Description must be at least 10 characters long.";
if (!filter_var($link, FILTER_VALIDATE_URL)) $errors[] = "Please enter a valid URL.";

if (empty($errors)) {
    $updateStmt = $conn->prepare("UPDATE resources SET subject_id = ?, title = ?, level = ?, description = ?, link = ? WHERE id = ?");
    $updateStmt->bind_param("issssi", $subject_id, $title, $level, $description, $link, $id);
        
    if ($updateStmt->execute()) {
    header("Location: resources.php?msg=" . urlencode("Resource updated successfully."));
    exit;
    } else {
    $errors[] = "Database error: Unable to update resource.";
    }
    }
}

include 'config/includes/header.php';
?>

<h1 class="h3 mb-3">Edit Learning Resource</h1>
<?php if (!empty($errors)): ?>
<div class="alert alert-danger">
    <ul class="mb-0">
    <?php foreach ($errors as $err): ?>
    <li><?= htmlspecialchars($err) ?></li>
    <?php endforeach; ?>
</ul>
</div>
<?php endif; ?>

<form id="resourceForm" method="POST" action="edit_resource.php?id=<?= $resource['id'] ?>" class="card card-body shadow-sm" novalidate>
<div class="mb-3">
    <label class="form-label">Subject *</label>
    <select name="subject_id" class="form-select" required>
    <?php while ($sub = $subjectsResult->fetch_assoc()): ?>
    <option value="<?= $sub['id'] ?>" <?= ($resource['subject_id'] == $sub['id']) ? 'selected' : '' ?>>
        <?= htmlspecialchars($sub['name']) ?>
    </option>
    <?php endwhile; ?>
     </select>
</div>

<div class="mb-3">
<label class="form-label">Resource Title *</label>
<input type="text" name="title" class="form-control" maxlength="150" required value="<?= htmlspecialchars($resource['title']) ?>">
/div>

<div class="mb-3">
    <label class="form-label">Academic Level *</label>
    <select name="level" class="form-select" required>
    <?php
    $levels = ['Primary', 'Lower Secondary (Form 1-3)', 'Upper Secondary (SPM)', 'Pre-University'];
    foreach ($levels as $lvl):
?>
    <option value="<?= $lvl ?>" <?= ($resource['level'] === $lvl) ? 'selected' : '' ?>><?= $lvl ?></option>
<?php endforeach; ?>
</select>
</div>

<div class="mb-3">
    <label class="form-label">Description *</label>
    <textarea name="description" class="form-control" rows="3" required><?= htmlspecialchars($resource['description']) ?></textarea>
</div>

<div class="mb-3">
    <label class="form-label">Material Link *</label>
    <input type="url" name="link" class="form-control" maxlength="255" required value="<?= htmlspecialchars($resource['link']) ?>">
</div>

<div class="d-flex gap-2">
    <button type="submit" class="btn btn-primary">Update Resource</button>
    <a href="resources.php" class="btn btn-secondary">Cancel</a>
</div>
</form>

<script>
document.getElementById('resourceForm').addEventListener('submit', function(e) {
    let errors = [];
    const subject = this.subject_id.value.trim();
    const title = this.title.value.trim();
    const level = this.level.value.trim();
    const description = this.description.value.trim();
    const link = this.link.value.trim();

    if (subject === '') errors.push('Please select a subject.');
    if (title.length < 3) errors.push('Title must be at least 3 characters long.');
    if (level === '') errors.push('Please select an academic level.');
    if (description.length < 10) errors.push('Description must be at least 10 characters long.');
    
    try {
        const parsedUrl = new URL(link);
        if (parsedUrl.protocol !== 'http:' && parsedUrl.protocol !== 'https:') {
            errors.push('Link start with http:// or https://');
        }
    } catch (_) {
        errors.push('Please enter a valid URL.');
    }

    if (errors.length > 0) {
        e.preventDefault();
        alert('Validation Error:\n- ' + errors.join('\n- '));
    }
});
</script>
<?php include 'config/includes/footer.php'; ?>