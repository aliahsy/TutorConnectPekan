<?php
require_once 'config/auth_check.php';
require_once 'config/db.php';
requireRole(['student', 'admin']);

$id      = (int)($_GET['id'] ?? 0);
$userId  = (int)$_SESSION['user_id'];
$isAdmin = ($_SESSION['role'] === 'admin');

// Load the request (students can only open their own)
$sql = "SELECT hr.id, hr.description, s.name AS subject_name
        FROM help_requests hr
        JOIN subjects s ON hr.subject_id = s.id
        WHERE hr.id = ?";
if (!$isAdmin) {
    $sql .= " AND hr.student_id = ?";
}
$stmt = $conn->prepare($sql);
if ($isAdmin) {
    $stmt->bind_param("i", $id);
} else {
    $stmt->bind_param("ii", $id, $userId);
}
$stmt->execute();
$request = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$request) {
    $_SESSION['error'] = 'Request not found.';
    header("Location: " . ($isAdmin ? "admin_help_requests.php" : "help_requests.php"));
    exit;
}

// Calls the YouTube Data API on the server, so the key never reaches the browser
function fetchYouTubeVideos($query, &$error) {
    $keyFile = __DIR__ . '/config/api_keys.php';
    if (!file_exists($keyFile)) {
        $error = 'The API key file is missing. Copy config/api_keys.example.php to config/api_keys.php and add your key.';
        return [];
    }
    $keys   = require $keyFile;
    $apiKey = $keys['youtube'] ?? '';
    if ($apiKey === '' || $apiKey === 'YOUR_API_KEY_HERE') {
        $error = 'No YouTube API key has been set up yet.';
        return [];
    }

    // Cache for 1 hour to save the daily quota
    $cacheFile = sys_get_temp_dir() . '/tcp_yt_' . md5($query) . '.json';
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < 3600) {
        $cached = json_decode(file_get_contents($cacheFile), true);
        if (is_array($cached)) {
            return $cached;
        }
    }

    $url = 'https://www.googleapis.com/youtube/v3/search?' . http_build_query([
        'part'            => 'snippet',
        'q'               => $query,
        'type'            => 'video',
        'maxResults'      => 6,
        'safeSearch'      => 'strict',
        'videoEmbeddable' => 'true',
        'key'             => $apiKey,
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 8,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // Error handling for an unsuccessful request
    if ($response === false) {
        $error = 'Could not reach YouTube. Please check your internet connection and try again.';
        return [];
    }
    if ($httpCode === 403) {
        $error = 'The video service is unavailable right now (daily limit reached or key not allowed). Please try again later.';
        return [];
    }
    if ($httpCode === 400) {
        $error = 'The video service rejected the request. The API key may be invalid.';
        return [];
    }
    if ($httpCode !== 200) {
        $error = 'The video service returned an unexpected error (code ' . $httpCode . ').';
        return [];
    }

    $data = json_decode($response, true);
    if (!is_array($data) || !isset($data['items'])) {
        $error = 'The video service sent a response we could not read.';
        return [];
    }

    $videos = [];
    foreach ($data['items'] as $item) {
        if (empty($item['id']['videoId'])) {
            continue;
        }
        $videos[] = [
            'id'      => $item['id']['videoId'],
            'title'   => $item['snippet']['title'] ?? 'Untitled',
            'channel' => $item['snippet']['channelTitle'] ?? '',
            'thumb'   => $item['snippet']['thumbnails']['medium']['url'] ?? '',
        ];
    }

    file_put_contents($cacheFile, json_encode($videos));
    return $videos;
}

$error  = '';
$videos = fetchYouTubeVideos($request['subject_name'] . ' lesson for students', $error);

$backLink  = $isAdmin ? 'admin_help_requests.php' : 'help_requests.php';
$pageTitle = 'Learning Videos - TutorConnect Pekan';
include 'config/includes/header.php';
?>

<h1 class="page-title">Learning Videos: <?= htmlspecialchars($request['subject_name']) ?></h1>
<p class="text-muted">
  Suggested videos for your request: "<?= htmlspecialchars(mb_strimwidth($request['description'], 0, 120, '...')) ?>"
</p>
<a href="<?= $backLink ?>" class="btn btn-outline-secondary btn-sm mb-3">&larr; Back</a>

<?php if ($error !== ''): ?>
  <div class="alert alert-warning"><?= htmlspecialchars($error) ?></div>
<?php elseif (empty($videos)): ?>
  <div class="alert alert-info">No videos were found for this subject.</div>
<?php else: ?>
  <div class="row g-3">
    <?php foreach ($videos as $v): ?>
      <div class="col-sm-6 col-lg-4">
        <div class="card shadow-sm h-100">
          <?php if ($v['thumb'] !== ''): ?>
            <img src="<?= htmlspecialchars($v['thumb']) ?>" class="card-img-top" alt="">
          <?php endif; ?>
          <div class="card-body">
            <h6 class="card-title"><?= htmlspecialchars($v['title']) ?></h6>
            <p class="small text-muted mb-2"><?= htmlspecialchars($v['channel']) ?></p>
            <a href="https://www.youtube.com/watch?v=<?= rawurlencode($v['id']) ?>"
               target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-primary">Watch on YouTube</a>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php include 'config/includes/footer.php'; ?>