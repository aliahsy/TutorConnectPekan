<?php
require_once 'config/db.php';
require_once 'config/auth_check.php';
requireRole(['admin', 'tutor']); 

$pageTitle = 'Add Learning Resource';
$errors = [];

$subjectsResult = $conn->query("SELECT id, name FROM subjects ORDER BY name ASC");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subject_id  = $_POST['subject_id'] ?? '';
    $title       = trim($_POST['title'] ?? '');
    $level       = trim($_POST['level'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $link        = trim($_POST['link'] ?? '');
    $finalLink   = $link;

    if (!is_numeric($subject_id)) $errors[] = "Please select a valid subject.";
    if (strlen($title) < 3) $errors[] = "Title must be at least 3 characters long.";
    if ($level === '') $errors[] = "Academic level is required.";
    if (strlen($description) < 10) $errors[] = "Description must be at least 10 characters long.";

    $hasFile = isset($_FILES['pdf_file']) && $_FILES['pdf_file']['error'] === UPLOAD_ERR_OK;

    if ($hasFile) {
        $fileTmp  = $_FILES['pdf_file']['tmp_name'];
        $fileName = $_FILES['pdf_file']['name'];
        $fileSize = $_FILES['pdf_file']['size'];
        $fileExt  = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if ($fileExt !== 'pdf') {
            $errors[] = "Only PDF files are allowed.";
        } elseif ($fileSize > 5 * 1024 * 1024) {
            $errors[] = "PDF file size must not exceed 5MB.";
        } else {
            $uploadDir = 'uploads/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $safeName   = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($fileName));
            $targetPath = $uploadDir . time() . '_' . $safeName;

            if (move_uploaded_file($fileTmp, $targetPath)) {
                $finalLink = $targetPath;
            } else {
                $errors[] = "Failed to upload PDF file. Please try again.";
            }
        }
    } else {
        if (!filter_var($link, FILTER_VALIDATE_URL)) {
            $errors[] = "Please enter a valid URL (start with http:// or https://) or upload a PDF file.";
        }
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("INSERT INTO resources (user_id, subject_id, title, level, description, link) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("iissss", $_SESSION['user_id'], $subject_id, $title, $level, $description, $finalLink);
            
        if ($stmt->execute()) {
            header("Location: resources.php?msg=" . urlencode("Resource added successfully."));
            exit;
        } else {
            $errors[] = "Database error: Unable to save resource.";
        }
    }
}

include 'config/includes/header.php';
?>

<h1 class="h3 mb-3">Add New Learning Resource</h1>

<?php if (!empty($errors)): ?>
<div class="alert alert-danger">
    <ul class="mb-0">
    <?php foreach ($errors as $err): ?>
        <li><?= htmlspecialchars($err) ?></li>
    <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<form id="resourceForm" method="POST" action="add_resource.php" enctype="multipart/form-data" class="card card-body shadow-sm" novalidate>
    <div class="mb-3">
        <label class="form-label">Subject *</label>
        <select name="subject_id" class="form-select" required>
            <option value="">-- Select Subject --</option>
            <?php while ($sub = $subjectsResult->fetch_assoc()): ?>
                <option value="<?= $sub['id'] ?>" <?= (($_POST['subject_id'] ?? '') == $sub['id']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($sub['name']) ?>
                </option>
            <?php endwhile; ?>
        </select>
    </div>

    <div class="mb-3">
        <label class="form-label">Resource Title *</label>
        <input type="text" name="title" class="form-control" maxlength="150" required value="<?= htmlspecialchars($_POST['title'] ?? '') ?>">
    </div>

    <div class="mb-3">
        <label class="form-label">Academic Level *</label>
        <select name="level" class="form-select" required>
            <option value="">-- Select Level --</option>
            <?php
            $levels = ['Primary', 'Lower Secondary (Form 1-3)', 'Upper Secondary (SPM)', 'Pre-University'];
            foreach ($levels as $lvl):
            ?>
                <option value="<?= $lvl ?>" <?= (($_POST['level'] ?? '') === $lvl) ? 'selected' : '' ?>><?= $lvl ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="mb-3">
        <label class="form-label">Description *</label>
        <textarea name="description" class="form-control" rows="3" required><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
    </div>

    <div class="mb-3">
        <label class="form-label">Material Link (Google Drive / YouTube / PDF URL)</label>
        <input type="url" name="link" class="form-control" placeholder="https://..." maxlength="255" value="<?= htmlspecialchars($_POST['link'] ?? '') ?>">
        <div class="form-text">Leave this blank if you are uploading a PDF file below.</div>
    </div>

    <div class="mb-3">
        <label class="form-label">Or Upload PDF File (Optional, Max 5MB)</label>
        <input type="file" name="pdf_file" class="form-control" accept=".pdf">
    </div>

    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary">Save Resource</button>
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
    const pdfFiles = this.pdf_file.files;

    if (subject === '') errors.push('Please select a subject.');
    if (title.length < 3) errors.push('Title must be at least 3 characters long.');
    if (level === '') errors.push('Please select an academic level.');
    if (description.length < 10) errors.push('Description must be at least 10 characters long.');

    if (pdfFiles.length > 0) {
        const fileName = pdfFiles[0].name.toLowerCase();
        if (!fileName.endsWith('.pdf')) {
            errors.push('Only PDF files are allowed.');
        }
    } else {
        try {
            const parsedUrl = new URL(link);
            if (parsedUrl.protocol !== 'http:' && parsedUrl.protocol !== 'https:') {
                errors.push('Link must start with http:// or https://');
            }
        } catch (_) {
            errors.push('Please enter a valid URL or upload a PDF file.');
        }
    }

    if (errors.length > 0) {
        e.preventDefault();
        alert('Validation Error:\n- ' + errors.join('\n- '));
    }
});
</script>
<?php include 'config/includes/footer.php'; ?>