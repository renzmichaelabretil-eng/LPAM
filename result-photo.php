<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';

$id = filter_input(INPUT_GET, 'event', FILTER_VALIDATE_INT);
$medal = $_GET['medal'] ?? '';
if (!$id || !in_array($medal, ['gold', 'silver', 'bronze'], true)) {
    http_response_code(404);
    exit;
}

$pdo = db();
$stmt = $pdo->prepare("SELECT e.sport_id, e.status, r.publication_state, p.mime_type, p.image_data
    FROM result_photos p JOIN results r USING(event_id) JOIN events e ON e.id=p.event_id
    WHERE p.event_id=? AND p.medal=?");
$stmt->execute([$id, $medal]);
$photo = $stmt->fetch();
if (!$photo) {
    http_response_code(404);
    exit;
}
if ($photo['status'] !== 'final' || !in_array($photo['publication_state'], ['published', 'locked'], true)) {
    if (!can_access_results_desk() || !empty(current_admin()['must_change_password'])) {
        http_response_code(404);
        exit;
    }
    $scope = result_sport_scope($pdo, current_admin());
    if ($scope !== null && !in_array((int)$photo['sport_id'], $scope, true)) {
        http_response_code(404);
        exit;
    }
}

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . $photo['mime_type']);
echo $photo['image_data'];
