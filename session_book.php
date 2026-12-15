<?php
require_once 'config/auth_check.php';
require_once 'config/db.php';
requireRole(['student']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: sessions.php");
    exit;
}

$uid = (int)$_SESSION['user_id'];
$sid = (int)($_POST['session_id'] ?? 0);

$stmt = $conn->prepare(
    "SELECT s.id, s.capacity, s.status, s.date_time,
            (SELECT COUNT(*) FROM bookings b WHERE b.session_id = s.id AND b.status = 'booked') AS booked
     FROM sessions s WHERE s.id = ?"
);
$stmt->bind_param("i", $sid);
$stmt->execute();
$session = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$session) {
    $_SESSION['error'] = 'Session not found.';
    header("Location: sessions.php");
    exit;
}
if ($session['status'] === 'cancelled') {
    $_SESSION['error'] = 'This session has been cancelled.';
    header("Location: sessions.php");
    exit;
}
if (strtotime($session['date_time']) <= time()) {
    $_SESSION['error'] = 'This session has already started or passed.';
    header("Location: sessions.php");
    exit;
}
if ((int)$session['booked'] >= (int)$session['capacity']) {
    // Keep the stored status in sync
    $stmt = $conn->prepare("UPDATE sessions SET status = 'full' WHERE id = ?");
    $stmt->bind_param("i", $sid);
    $stmt->execute();
    $stmt->close();
    $_SESSION['error'] = 'This session is already full.';
    header("Location: sessions.php");
    exit;
}

// Already booked?
$stmt = $conn->prepare(
    "SELECT id FROM bookings WHERE session_id = ? AND student_id = ? AND status = 'booked'"
);
$stmt->bind_param("ii", $sid, $uid);
$stmt->execute();
$stmt->store_result();
$already = $stmt->num_rows > 0;
$stmt->close();

if ($already) {
    $_SESSION['error'] = 'You have already booked this session.';
    header("Location: sessions.php");
    exit;
}

// Create the booking
$stmt = $conn->prepare("INSERT INTO bookings (session_id, student_id, status) VALUES (?, ?, 'booked')");
$stmt->bind_param("ii", $sid, $uid);
$ok = $stmt->execute();
$stmt->close();

if (!$ok) {
    $_SESSION['error'] = 'Could not complete the booking. Please try again.';
    header("Location: sessions.php");
    exit;
}

// Mark the session full if the last seat was just taken
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS booked FROM bookings WHERE session_id = ? AND status = 'booked'"
);
$stmt->bind_param("i", $sid);
$stmt->execute();
$count = (int)$stmt->get_result()->fetch_assoc()['booked'];
$stmt->close();

if ($count >= (int)$session['capacity']) {
    $stmt = $conn->prepare("UPDATE sessions SET status = 'full' WHERE id = ?");
    $stmt->bind_param("i", $sid);
    $stmt->execute();
    $stmt->close();
}

$_SESSION['success'] = 'Session booked successfully.';
header("Location: my_bookings.php");
exit;
