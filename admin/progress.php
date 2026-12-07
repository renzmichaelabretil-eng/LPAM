<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

require_admin();
if (!can_access_results_desk() && !can_view_consolidation()) {
    http_response_code(403);
    exit('You do not have access to the results progress board.');
}

$admin = current_admin();
$pdo = db();
// Consolidation officers follow the whole meet; sport desks see only their own sports.
$scope = is_consolidation() ? null : result_sport_scope($pdo, $admin);
$params = $scope === null ? [] : ($scope ?: [0]);
$sportFilter = $scope === null ? '' : ' AND s.id IN (' . implode(',', array_fill(0, count($params), '?')) . ')';
$stmt = $pdo->prepare("SELECT e.id, e.name, e.division, e.category, e.gender, e.event_type, e.scheduled_at, e.venue,
        s.id AS sport_id, s.name AS sport_name, s.icon, r.publication_state, r.updated_at AS result_at
    FROM events e JOIN sports s ON s.id=e.sport_id LEFT JOIN results r ON r.event_id=e.id
    WHERE e.archived_at IS NULL AND e.status<>'archived' $sportFilter
    ORDER BY s.name, e.scheduled_at IS NULL, e.scheduled_at, e.name");
$stmt->execute($params);

$sports = [];
foreach ($stmt->fetchAll() as $event) {
    $event['state'] = match ($event['publication_state']) {
        'published', 'locked' => 'final',
        'draft' => 'draft',
        default => 'none',
    };
    $sport = &$sports[$event['sport_id']];
    $sport ??= ['name' => $event['sport_name'], 'icon' => $event['icon'], 'events' => [], 'final' => 0, 'draft' => 0];
    $sport['events'][] = $event;
    $sport['final'] += $event['state'] === 'final' ? 1 : 0;
    $sport['draft'] += $event['state'] === 'draft' ? 1 : 0;
    unset($sport);
}
foreach ($sports as &$sport) {
    $total = count($sport['events']);
    $sport['total'] = $total;
    $sport['pending'] = $total - $sport['final'];
    $sport['percent'] = $total ? (int)round($sport['final'] / $total * 100) : 0;
    $sport['status'] = $sport['final'] === $total ? 'complete' : ($sport['final'] || $sport['draft'] ? 'progress' : 'none');
}
unset($sport);

$eventTotal = array_sum(array_column($sports, 'total'));
$eventFinal = array_sum(array_column($sports, 'final'));
$overall = $eventTotal ? (int)round($eventFinal / $eventTotal * 100) : 0;
$statusCounts = array_count_values(array_column($sports, 'status')) + ['complete' => 0, 'progress' => 0, 'none' => 0];
$statusLabels = ['complete' => 'Complete', 'progress' => 'In progress', 'none' => 'Not started'];
$eventLabels = ['final' => 'Final', 'draft' => 'Draft saved', 'none' => 'No result yet'];
$canOpenEvents = can_access_results_desk();

$eventLine = function (array $event) use ($eventLabels, $canOpenEvents): void {
    [$category, $gender] = event_category_gender($event);
    $detail = array_filter([$category !== 'Open' ? $category : null, $gender !== 'Open' ? $gender : null, $event['event_type']]);
    $when = $event['state'] === 'final' && $event['result_at']
        ? 'Result in ' . date('M j, g:i A', strtotime($event['result_at']))
        : ($event['scheduled_at'] ? date('M j, g:i A', strtotime($event['scheduled_at'])) : 'Schedule TBA'); ?>
    <tr class="is-<?= $event['state'] ?>">
        <td class="pe-name"><strong><?= htmlspecialchars($event['name']) ?></strong><?php if ($detail): ?><small><?= htmlspecialchars(implode(' · ', $detail)) ?></small><?php endif; ?></td>
        <td class="pe-when"><?= htmlspecialchars($when) ?></td>
        <td class="pe-state"><span class="progress-chip is-<?= $event['state'] ?>"><?= $eventLabels[$event['state']] ?></span></td>
        <?php if ($canOpenEvents): ?>
            <td class="pe-action"><a class="progress-open" href="event.php?id=<?= (int)$event['id'] ?>"><?= $event['state'] === 'final' ? 'View' : 'Enter result' ?></a></td>
        <?php endif; ?>
    </tr>
<?php };

page_head('Results Progress');
?>
<div class="admin-hero">
    <div>
        <h1>Results progress</h1>
        <p class="admin-subtitle">Which sports have their results in, and which events are still waiting.</p>
    </div>
</div>

<section class="progress-overview" aria-label="Overall progress">
    <div class="progress-ring" style="--p:<?= $overall ?>"><b><?= $overall ?>%</b><span>of events final</span></div>
    <div class="progress-stats">
        <div><b><?= $statusCounts['complete'] ?><small> / <?= count($sports) ?></small></b><span>Sports complete</span></div>
        <div><b><?= $eventFinal ?></b><span>Events with final results</span></div>
        <div class="is-warn"><b><?= $eventTotal - $eventFinal ?></b><span>Events still pending</span></div>
    </div>
</section>

<?php if ($sports): ?>
<div class="progress-toolbar" data-progress-controls>
    <div class="filters" role="group" aria-label="Show sports">
        <button type="button" class="filter selected" data-progress-filter="all" aria-pressed="true">All sports <span class="filter-count"><?= count($sports) ?></span></button>
        <button type="button" class="filter" data-progress-filter="pending" aria-pressed="false">Still pending <span class="filter-count"><?= $statusCounts['progress'] + $statusCounts['none'] ?></span></button>
        <button type="button" class="filter" data-progress-filter="complete" aria-pressed="false">Complete <span class="filter-count"><?= $statusCounts['complete'] ?></span></button>
    </div>
    <div class="progress-tools">
        <label class="content-search progress-search"><span>Search</span><input type="search" placeholder="Sport or event name" data-progress-search></label>
        <button type="button" class="btn secondary" data-progress-expand aria-pressed="false">Expand all</button>
    </div>
</div>
<?php endif; ?>

<div class="progress-list-head" aria-hidden="true"><span>Sport</span><span>Progress</span><span>Status</span></div>
<div class="progress-sports" id="progress-list">
<?php foreach ($sports as $sport):
    // Pending events first, so what still needs a result is always at the top.
    $events = $sport['events'];
    usort($events, fn($a, $b) => ($a['state'] === 'final') <=> ($b['state'] === 'final'));
    $searchText = strtolower($sport['name'] . ' ' . implode(' ', array_column($sport['events'], 'name'))); ?>
    <details class="progress-sport is-<?= $sport['status'] ?>" data-progress-card data-status="<?= $sport['status'] ?>" data-search="<?= htmlspecialchars($searchText) ?>">
        <summary>
            <span class="ps-name"><span class="title-ic"><?= sport_icon($sport['name'], $sport['icon'], 22) ?></span><strong><?= htmlspecialchars($sport['name']) ?></strong></span>
            <span class="ps-progress">
                <span class="progress-bar" role="progressbar" aria-valuenow="<?= $sport['percent'] ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?= htmlspecialchars($sport['name']) ?> results final"><i style="width:<?= $sport['percent'] ?>%"></i></span>
                <span class="ps-count"><b><?= $sport['final'] ?></b> / <?= $sport['total'] ?> final<?php if ($sport['pending']): ?> · <em><?= $sport['pending'] ?> pending</em><?php endif; ?></span>
            </span>
            <span class="progress-status is-<?= $sport['status'] ?>"><?= $statusLabels[$sport['status']] ?></span>
            <span class="ps-toggle" aria-hidden="true"></span>
        </summary>
        <table class="progress-events">
            <thead><tr><th>Event</th><th>Schedule / result time</th><th>Status</th><?php if ($canOpenEvents): ?><th><span class="sr-only">Action</span></th><?php endif; ?></tr></thead>
            <tbody><?php foreach ($events as $event) $eventLine($event); ?></tbody>
        </table>
    </details>
<?php endforeach; ?>
</div>
<p class="empty" data-progress-empty <?= $sports ? 'hidden' : '' ?>><?= $sports ? 'No sports match this filter.' : 'No events are assigned to you yet.' ?></p>
<?php page_foot(); ?>
