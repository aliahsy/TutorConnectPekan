<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Change this one line if the site moves to a different folder (e.g. when hosting online)
if (!defined('BASE_URL')) {
    define('BASE_URL', '/TutorConnectPekan');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $pageTitle ?? 'TutorConnect Pekan' ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
  <?php if (!empty($useMap)): ?>
  <link href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" rel="stylesheet">
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" defer></script>
  <?php endif; ?>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary">
  <div class="container">
    <a class="navbar-brand" href="<?= BASE_URL ?>/index.php">TutorConnect Pekan</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="mainNav">
      <ul class="navbar-nav ms-auto">
        <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/index.php">Home</a></li>
        <?php if (isset($_SESSION['user_id'])): ?>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/resources.php">Learning Resources</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/sessions.php">Sessions</a></li>
          <?php if (($_SESSION['role'] ?? '') === 'student'): ?>
            <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/help_requests.php">My Requests</a></li>
            <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/help_request_add.php">New Request</a></li>
            <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/my_bookings.php">My Bookings</a></li>
          <?php endif; ?>
          <?php if (in_array(($_SESSION['role'] ?? ''), ['tutor', 'admin'], true)): ?>
            <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/session_add.php">New Session</a></li>
          <?php endif; ?>
          <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
            <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin_dashboard.php">Dashboard</a></li>
            <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin_help_requests.php">Review Requests</a></li>
            <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin_users.php">Users</a></li>
          <?php endif; ?>
          <li class="nav-item"><span class="navbar-text px-2"><?= htmlspecialchars($_SESSION['name'] ?? '') ?></span></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/logout.php">Logout</a></li>
        <?php else: ?>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/login.php">Login</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/register.php">Register</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>
<main class="container my-4">