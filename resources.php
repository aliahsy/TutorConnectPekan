<?php
require_once 'config/db.php';
require_once 'config/auth_check.php';
requireLogin(); 

$pageTitle = 'Learning Resources - TutorConnect Pekan';
include 'config/includes/header.php';

$keyword    = trim($_GET['keyword'] ?? '');
$subject_id = $_GET['subject_id'] ?? '';
$level      = $_GET['level'] ?? '';
$sort       = $_GET['sort'] ?? 'newest';

$subjectsResult = $conn->query("SELECT id, name FROM subjects ORDER BY name ASC");
$subjects = [];
while ($row = $subjectsResult->fetch_assoc()) {
    $subjects[] = $row;
}

$sql = "SELECT r.*, s.name AS subject_name, u.name AS author_name 
        FROM resources r
        JOIN subjects s ON r.subject_id = s.id
        JOIN users u ON r.user_id = u.id
        WHERE 1=1";
$params = [];
$types  = "";

if ($keyword !== '') {
    $sql .= " AND (r.title LIKE ? OR r.description LIKE ?)";
    $likeKeyword = "%{$keyword}%";
    $params[] = $likeKeyword;
    $params[] = $likeKeyword;
    $types .= "ss";
}

if ($subject_id !== '' && is_numeric($subject_id)) {
    $sql .= " AND r.subject_id = ?";
    $params[] = (int)$subject_id;
    $types .= "i";
}

if ($level !== '') {
    $sql .= " AND r.level = ?";
    $params[] = $level;
    $types .= "s";
}

switch ($sort) {
    case 'oldest':
        $sql .= " ORDER BY r.created_at ASC";
        break;
    case 'title_asc':
        $sql .= " ORDER BY r.title ASC";
        break;
    case 'title_desc':
        $sql .= " ORDER BY r.title DESC";
        break;
    default:
        $sql .= " ORDER BY r.created_at DESC";
        break;
}

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$resources = $stmt->get_result();

$apiQuery = "mathematics science";
if ($subject_id !== '' && is_numeric($subject_id)) {
    foreach ($subjects as $sub) {
        if ($sub['id'] == $subject_id) {
            $apiQuery = $sub['name'];
            break;
        }
    }
} elseif ($keyword !== '') {
    $apiQuery = $keyword;
}

$recommendedBooks = [];
$apiError = '';
$apiUrl = "https://openlibrary.org/search.json?q=" . urlencode($apiQuery) . "&limit=4";

$context = stream_context_create(['http' => ['timeout' => 5]]);
$response = @file_get_contents($apiUrl, false, $context);

if ($response === false) {
    $apiError = "Unable to load recommended books from Open Library right now. Please check your internet connection or try again later.";
} else {
    $data = json_decode($response, true);
    if (!empty($data['docs'])) {
        $recommendedBooks = $data['docs'];
    } else {
        $apiError = "No external book recommendations found for '" . htmlspecialchars($apiQuery) . "'.";
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3">Learning Resources</h1>
    <?php if (in_array($_SESSION['role'], ['admin', 'tutor'])): ?>
        <a href="add_resource.php" class="btn btn-primary">+ Add Resource</a>
    <?php endif; ?>
</div>

<?php if (isset($_GET['msg'])): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($_GET['msg']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<form method="GET" action="resources.php" class="card card-body mb-4 bg-light">
    <div class="row g-2">
    <div class="col-md-3">
        <input type="text" name="keyword" class="form-control" placeholder="Search keyword..." value="<?= htmlspecialchars($keyword) ?>">
    </div>
    <div class="col-md-2">
        <select name="subject_id" class="form-select">
        <option value="">All Subjects</option>
        <?php foreach ($subjects as $sub): ?>
            <option value="<?= $sub['id'] ?>" <?= ($subject_id == $sub['id']) ? 'selected' : '' ?>>
            <?= htmlspecialchars($sub['name']) ?>
            </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <select name="level" class="form-select">
                <option value="">All Levels</option>
                <?php
                $levels = ['Primary', 'Lower Secondary (Form 1-3)', 'Upper Secondary (SPM)', 'Pre-University'];
                foreach ($levels as $lvl):
                ?>
                    <option value="<?= $lvl ?>" <?= ($level === $lvl) ? 'selected' : '' ?>><?= $lvl ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <select name="sort" class="form-select">
                <option value="newest" <?= ($sort === 'newest') ? 'selected' : '' ?>>Sort: Newest</option>
                <option value="oldest" <?= ($sort === 'oldest') ? 'selected' : '' ?>>Sort: Oldest</option>
                <option value="title_asc" <?= ($sort === 'title_asc') ? 'selected' : '' ?>>Title: A - Z</option>
                <option value="title_desc" <?= ($sort === 'title_desc') ? 'selected' : '' ?>>Title: Z - A</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-1">
            <button type="submit" class="btn btn-primary w-100">Apply</button>
            <a href="resources.php" class="btn btn-outline-secondary">Reset</a>
        </div>
    </div>
</form>

<!-- Senarai Bahan Pembelajaran -->
<div class="row g-3 mb-5">
    <?php if ($resources->num_rows > 0): ?>
        <?php while ($res = $resources->fetch_assoc()): ?>
            <div class="col-md-6">
                <div class="card h-100 shadow-sm">
                    <div class="card-body">
                        <div class="d-flex justify-content-between mb-2">
                            <span class="badge bg-info text-dark"><?= htmlspecialchars($res['subject_name']) ?></span>
                            <span class="badge bg-secondary"><?= htmlspecialchars($res['level']) ?></span>
                        </div>
                        <h5 class="card-title"><?= htmlspecialchars($res['title']) ?></h5>
                        <p class="card-text text-muted small"><?= nl2br(htmlspecialchars($res['description'])) ?></p>
                        <p class="small text-secondary mb-0">Shared by: <strong><?= htmlspecialchars($res['author_name']) ?></strong></p>
                    </div>
                    <div class="card-footer bg-white d-flex justify-content-between align-items-center">
                        <a href="<?= htmlspecialchars($res['link']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary">Open Material</a>
                        
                        <?php if ($_SESSION['role'] === 'admin' || ($_SESSION['role'] === 'tutor' && $res['user_id'] == $_SESSION['user_id'])): ?>
                            <div>
                                <a href="edit_resource.php?id=<?= $res['id'] ?>" class="btn btn-sm btn-warning">Edit</a>
                                <a href="delete_resource.php?id=<?= $res['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure you want to delete this resource?');">Delete</a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endwhile; ?>
    <?php else: ?>
        <div class="col-12">
            <div class="alert alert-info">No learning resources found matching your criteria.</div>
        </div>
    <?php endif; ?>
</div>

<!-- Bahagian Open Library API -->
<hr class="my-4">
<h4 class="mb-3">Recommended Reading (Open Library API — Topic: <?= htmlspecialchars($apiQuery) ?>)</h4>

<?php if ($apiError !== ''): ?>
    <div class="alert alert-warning"><?= $apiError ?></div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($recommendedBooks as $book): ?>
            <div class="col-md-3">
                <div class="card h-100 border-primary">
                    <div class="card-body">
                        <h6 class="card-title"><?= htmlspecialchars($book['title'] ?? 'Untitled Book') ?></h6>
                        <p class="card-text small text-muted">
                            Author: <?= htmlspecialchars($book['author_name'][0] ?? 'Unknown') ?><br>
                            First Published: <?= htmlspecialchars($book['first_publish_year'] ?? 'N/A') ?>
                        </p>
                    </div>
                    <?php if (!empty($book['key'])): ?>
                        <div class="card-footer bg-white">
                            <a href="https://openlibrary.org<?= htmlspecialchars($book['key']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-link p-0">View on Open Library &rarr;</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php include 'config/includes/footer.php'; ?>