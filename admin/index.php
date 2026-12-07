<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

require_admin();
if (is_consolidation()) {
    header('Location: consolidation.php');
    exit;
}
if (!can_access_results_desk()) {
    http_response_code(403);
    exit('You do not have access to the results desk.');
}

$admin = current_admin();
$pdo = db();
$scope = result_sport_scope($pdo, $admin);
$params = $scope === null ? [] : ($scope ?: [0]);
$sportFilter = $scope === null ? '' : ' AND e.sport_id IN (' . implode(',', array_fill(0, count($params), '?')) . ')';
$stmt = $pdo->prepare("SELECT e.*, s.name AS sport_name, s.icon, r.publication_state
    FROM events e JOIN sports s ON s.id=e.sport_id LEFT JOIN results r ON r.event_id=e.id
    WHERE e.archived_at IS NULL AND e.status<>'archived' $sportFilter
    ORDER BY COALESCE(r.publication_state IN ('published','locked'), 0), e.scheduled_at, e.name");
$stmt->execute($params);
$events = $stmt->fetchAll();
$verifiedCount = count(array_filter($events, fn($event) => in_array($event['publication_state'], ['published', 'locked'], true)));
$deskName = $scope !== null && count($scope) === 1 && $events ? $events[0]['sport_name'] . ' Desk' : 'Results Desk';
$roleName = role_label($admin['role']);
page_head('Admin Console');
?>
<div class="admin-hero">
    <div>
        <h1><?= htmlspecialchars($deskName) ?></h1>
        <p class="admin-subtitle">Signed in as <?= htmlspecialchars($admin['name']) ?> · <?= $roleName ?></p>
    </div>
    <?php if (is_super_admin()): ?><a class="btn" href="<?= app_url('admin/update.php') ?>">+ Publish update</a><?php endif; ?>
</div>
<div class="admin-summary">
    <div><b><?= count($events) - $verifiedCount ?></b><span>Awaiting verification</span></div>
    <div><b><?= $verifiedCount ?></b><span>Final results</span></div>
    <div><b><?= count($events) ?></b><span>Events in your desk</span></div>
</div>
<?php if ($message = flash('success')): ?><div class="notice success" role="status"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<section class="result-desk">
    <div class="directory-heading"><h2>Events in your desk</h2></div>
    <?php if ($events): ?><div class="content-tools" data-content-controls data-target="#result-desk-list" data-item=".result-desk-card" data-page-size="12"><label class="content-search"><span>Search events</span><input type="search" placeholder="Event, sport, division, venue, or status"></label><button type="button" class="btn" data-search-button>Search</button><button type="button" class="btn secondary" data-list-toggle data-label="events" aria-expanded="true">Hide events</button><p class="content-count" data-content-count></p></div><?php endif; ?>
    <div class="result-desk-grid" id="result-desk-list">
    <?php foreach ($events as $event):
        $published = in_array($event['publication_state'], ['published', 'locked'], true);
        [$status, $action] = match ($event['publication_state']) {
            'draft' => ['Draft saved', 'Continue draft'],
            'published' => ['Final · One correction available', 'View final result'],
            'locked' => ['Final · Locked', 'View locked result'],
            default => ['Awaiting winner entry', 'Enter winners'],
        };
    ?>
        <article class="result-desk-card <?= $published ? 'is-published' : '' ?>">
            <header>
                <span class="title-ic"><?= sport_icon($event['sport_name'], $event['icon'], 22) ?></span>
                <div><small><?= htmlspecialchars($event['sport_name']) ?></small><h3><?= htmlspecialchars($event['name']) ?></h3></div>
                <span class="status <?= htmlspecialchars($event['status']) ?>"><?= htmlspecialchars($event['status']) ?></span>
            </header>
            <?php render_event_classification($event); ?>
            <?php if ($event['venue']): ?><p><strong>Venue</strong> · <?= htmlspecialchars($event['venue']) ?></p><?php endif; ?>
            <footer>
                <span class="result-published <?= $published ? 'yes' : '' ?>"><?= $status ?></span>
                <a class="btn <?= $published ? 'secondary' : '' ?>" href="event.php?id=<?= (int)$event['id'] ?>"><?= $action ?></a>
            </footer>
        </article>
    <?php endforeach; ?>
    <?php if (!$events): ?><p class="empty">No events are assigned to this desk.</p><?php endif; ?>
    </div>
</section>
<?php page_foot(); ?>
