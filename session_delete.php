<?php
require_once 'config/auth_check.php';
require_once 'config/db.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: sessions.php");
    exit;
}

$uid  = (int)$_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';
$id   = (int)($_POST['id'] ?? 0);

// Load the session to check ownership
$stmt = $conn->prepare("SELECT id, tutor_id, status FROM sessions WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$session = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$session) {
    $_SESSION['error'] = 'Session not found.';
    header("Location: sessions.php");
    exit;
}
if ($role !== 'admin' && (int)$session['tutor_id'] !== $uid) {
    $_SESSION['error'] = 'You can only cancel your own sessions.';
    header("Location: sessions.php");
    exit;
}
if ($session['status'] === 'cancelled') {
    $_SESSION['success'] = 'Session is already cancelled.';
    header("Location: sessions.php");
    exit;
}

// Soft-cancel: keep the record and history, just mark it cancelled
$stmt = $conn->prepare("UPDATE sessions SET status = 'cancelled' WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$stmt->close();

$_SESSION['success'] = 'Session cancelled.';
header("Location: sessions.php");
exit;
