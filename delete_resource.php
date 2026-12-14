<?php
require_once 'config/db.php';
require_once 'config/auth_check.php';
requireRole(['admin', 'tutor']);

$id = $_GET['id'] ?? '';
if (!is_numeric($id)) {
    header("Location: resources.php");
    exit;
}

$stmt = $conn->prepare("SELECT user_id FROM resources WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$resource = $stmt->get_result()->fetch_assoc();

if (!$resource) {
    header("Location: resources.php");
    exit;
}

if ($_SESSION['role'] === 'tutor' && $resource['user_id'] != $_SESSION['user_id']) {
    http_response_code(403);
    die("Access denied. You can only delete your own resources.");
}

$delStmt = $conn->prepare("DELETE FROM resources WHERE id = ?");
$delStmt->bind_param("i", $id);
$delStmt->execute();

header("Location: resources.php?msg=" . urlencode("Resource deleted successfully."));
exit;
?>