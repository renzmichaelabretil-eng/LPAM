<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/medals.php';
require_once __DIR__ . '/../includes/layout.php';

require_admin();
if (!can_view_consolidation()) {
    http_response_code(403);
    exit('You do not have access to the medal consolidation report.');
}

const CONSOLIDATION_CATEGORIES = ['Elementary', 'Secondary', 'Open'];
const CONSOLIDATION_MEDALS = ['gold' => 'Gold', 'silver' => 'Silver', 'bronze' => 'Bronze'];

$pdo = db();
$sports = $pdo->query('SELECT id, name, icon FROM sports WHERE active=1 ORDER BY name')->fetchAll();
$sportId = filter_input(INPUT_GET, 'sport', FILTER_VALIDATE_INT) ?: null;
$category = in_array($_GET['category'] ?? '', CONSOLIDATION_CATEGORIES, true) ? $_GET['category'] : null;

// Only results that are final and published (or locked after a correction) count as medals.
$sql = "SELECT e.id, e.sport_id, e.name, e.division, e.category, e.gender, e.event_type, e.status,
        s.name AS sport_name, s.icon, r.publication_state, r.updated_at AS result_updated_at,
        r.gold_team, r.gold_player, r.gold_coach, r.silver_team, r.silver_player, r.silver_coach,
        r.bronze_team, r.bronze_player, r.bronze_coach,
        (SELECT MIN(a.created_at) FROM result_audits a WHERE a.event_id=e.id AND a.action='published') AS submitted_at,
        (SELECT ad.name FROM result_audits a LEFT JOIN admins ad ON ad.id=a.admin_id
            WHERE a.event_id=e.id AND a.action='published' ORDER BY a.created_at, a.id LIMIT 1) AS submitted_by_name,
        (SELECT MAX(a.created_at) FROM result_audits a WHERE a.event_id=e.id AND a.action='corrected') AS corrected_at
    FROM events e JOIN sports s ON s.id=e.sport_id AND s.active=1
    LEFT JOIN results r ON r.event_id=e.id AND e.status='final' AND r.publication_state IN ('published','locked')
    WHERE e.archived_at IS NULL AND e.status<>'archived'" . ($sportId ? ' AND e.sport_id=?' : '') . "
    ORDER BY s.name, e.name, e.id";
$stmt = $pdo->prepare($sql);
$stmt->execute($sportId ? [$sportId] : []);

// Group by sport, then by category, applying the category filter after reading legacy divisions.
$groups = [];
$eventCount = 0;
$finalCount = 0;
$tally = [];
foreach (delegations() as $area) $tally[$area['name']] = ['gold' => 0, 'silver' => 0, 'bronze' => 0];
foreach ($stmt->fetchAll() as $event) {
    [$eventCategory, $gender] = event_category_gender($event);
    if ($category && $eventCategory !== $category) continue;
    $event['category_label'] = $eventCategory;
    $event['gender_label'] = $gender;
    $event['is_final'] = !empty($event['gold_team']) || !empty($event['silver_team']) || !empty($event['bronze_team']);
    // Results published before the audit log existed fall back to their last save time.
    $event['submitted_at'] = $event['is_final'] ? ($event['submitted_at'] ?: $event['result_updated_at']) : null;
    $eventCount++;
    if ($event['is_final']) {
        $finalCount++;
        foreach (array_keys(CONSOLIDATION_MEDALS) as $medal) {
            $team = $event[$medal . '_team'];
            if (!$team) continue;
            $tally[$team] ??= ['gold' => 0, 'silver' => 0, 'bronze' => 0];
            $tally[$team][$medal]++;
        }
    }
    $sportKey = (int)$event['sport_id'];
    $groups[$sportKey]['sport'] ??= ['name' => $event['sport_name'], 'icon' => $event['icon']];
    $groups[$sportKey]['categories'][$eventCategory][] = $event;
}
foreach ($groups as &$group) {
    uksort($group['categories'], fn($a, $b) => array_search($a, CONSOLIDATION_CATEGORIES, true) <=> array_search($b, CONSOLIDATION_CATEGORIES, true));
}
unset($group);
uasort($tally, fn($a, $b) => [$b['gold'], $b['silver'], $b['bronze']] <=> [$a['gold'], $a['silver'], $a['bronze']]);
$medalCount = array_sum(array_map(fn($row) => $row['gold'] + $row['silver'] + $row['bronze'], $tally));

$selectedSport = null;
foreach ($sports as $sport) if ((int)$sport['id'] === $sportId) $selectedSport = $sport;
$formatTime = fn(?string $time): string => $time ? date('M j, Y g:i A', strtotime($time)) : '';
$filterUrl = function (?int $sport, ?string $cat, array $extra = []): string {
    $query = array_filter(['sport' => $sport, 'category' => $cat] + $extra);
    return app_url('admin/consolidation.php') . ($query ? '?' . http_build_query($query) : '');
};

if (($_GET['export'] ?? '') === 'csv') {
    $filename = 'medal-consolidation' . ($selectedSport ? '-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($selectedSport['name'])) : '')
        . ($category ? '-' . strtolower($category) : '') . '-' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // Lets Excel read Ñ and other accented names correctly.
    fputcsv($out, ['Sport', 'Category', 'Gender', 'Event', 'Division / class', 'Medal', 'Area', 'Athletes', 'Coach', 'Result status', 'Submitted at', 'Submitted by', 'Corrected at']);
    foreach ($groups as $group) {
        foreach ($group['categories'] as $cat => $events) {
            foreach ($events as $event) {
                $base = [$group['sport']['name'], $cat, $event['gender_label'], $event['name'], $event['division']];
                if (!$event['is_final']) {
                    fputcsv($out, [...$base, '', '', '', '', 'Pending']);
                    continue;
                }
                foreach (CONSOLIDATION_MEDALS as $medal => $label) {
                    fputcsv($out, [...$base, $label, $event[$medal . '_team'], implode('; ', result_athlete_names($event[$medal . '_player'])),
                        $event[$medal . '_coach'], $event['publication_state'] === 'locked' ? 'Final (corrected)' : 'Final',
                        $formatTime($event['submitted_at']), $event['submitted_by_name'] ?? '', $formatTime($event['corrected_at'])]);
                }
            }
        }
    }
    exit;
}

$admin = current_admin();
page_head('Medal Consolidation');
?>
<div class="admin-hero">
    <div>
        <span class="eyebrow">Official medal winners · read only</span>
        <h1>Medal Consolidation</h1>
        <p class="admin-subtitle">Signed in as <?= htmlspecialchars($admin['name']) ?> · <?= htmlspecialchars(role_label($admin['role'])) ?></p>
    </div>
    <div class="consolidation-actions">
        <a class="btn" href="<?= htmlspecialchars($filterUrl($sportId, $category, ['export' => 'csv'])) ?>">Download CSV</a>
        <button class="btn secondary" type="button" onclick="window.print()">Print</button>
    </div>
</div>

<form class="consolidation-filters" method="get">
    <div class="field">
        <label for="consolidation-sport">Sport</label>
        <select id="consolidation-sport" name="sport" onchange="this.form.submit()">
            <option value="">All sports</option>
            <?php foreach ($sports as $sport): ?>
                <option value="<?= (int)$sport['id'] ?>" <?= (int)$sport['id'] === $sportId ? 'selected' : '' ?>><?= htmlspecialchars($sport['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <span class="field-label" id="consolidation-category-label">Category</span>
        <div class="filters" role="group" aria-labelledby="consolidation-category-label">
            <a class="filter <?= !$category ? 'selected' : '' ?>" href="<?= htmlspecialchars($filterUrl($sportId, null)) ?>">All categories</a>
            <?php foreach (CONSOLIDATION_CATEGORIES as $cat): ?>
                <a class="filter <?= $category === $cat ? 'selected' : '' ?>" href="<?= htmlspecialchars($filterUrl($sportId, $cat)) ?>"><?= $cat ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <noscript><button class="btn secondary">Apply</button></noscript>
</form>

<p class="consolidation-scope">
    Showing <strong><?= htmlspecialchars($selectedSport['name'] ?? 'all sports') ?></strong> ·
    <strong><?= htmlspecialchars($category ?? 'all categories') ?></strong> · generated <?= date('M j, Y g:i A') ?>.
    Only final, published results are counted.
</p>

<div class="admin-summary">
    <div><b><?= $finalCount ?></b><span>Events with final results</span></div>
    <div><b><?= $eventCount - $finalCount ?></b><span>Events still pending</span></div>
    <div><b><?= $medalCount ?></b><span>Medals awarded</span></div>
</div>

<section class="consolidation-tally">
    <div class="directory-heading"><h2>Medal tally by area</h2><p><?= htmlspecialchars(trim(($selectedSport['name'] ?? 'All sports') . ' · ' . ($category ?? 'All categories'))) ?></p></div>
    <div class="table-card leaderboard"><table class="score-table">
        <thead><tr><th>Rank</th><th>Area</th><th class="c"><?= medal_icon('gold', 22) ?><span>Gold</span></th><th class="c"><?= medal_icon('silver', 22) ?><span>Silver</span></th><th class="c"><?= medal_icon('bronze', 22) ?><span>Bronze</span></th><th class="c">Total</th></tr></thead>
        <tbody>
        <?php $rank = 0; foreach ($tally as $team => $row): $rank++; $tier = $rank <= 3 ? ['', 'gold', 'silver', 'bronze'][$rank] : ''; ?>
            <tr class="<?= area_brand_class($team) ?>">
                <td class="rank"><span class="rank-badge <?= $tier ?>"><?= $rank ?></span></td>
                <td class="team"><?= area_logo_bg($team) ?><strong><?= htmlspecialchars($team) ?></strong></td>
                <td class="c"><span class="count c-gold"><?= $row['gold'] ?></span></td>
                <td class="c"><span class="count c-silver"><?= $row['silver'] ?></span></td>
                <td class="c"><span class="count c-bronze"><?= $row['bronze'] ?></span></td>
                <td class="c total"><strong><?= $row['gold'] + $row['silver'] + $row['bronze'] ?></strong></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>

<?php if (!$groups): ?>
    <p class="empty">No events match this sport and category.</p>
<?php endif; ?>
<?php foreach ($groups as $group): ?>
<section class="consolidation-sport">
    <h2 class="section-title"><?= sport_icon($group['sport']['name'], $group['sport']['icon'], 24) ?> <?= htmlspecialchars($group['sport']['name']) ?></h2>
    <?php foreach ($group['categories'] as $cat => $events): $finalInCategory = count(array_filter($events, fn($event) => $event['is_final'])); ?>
        <div class="consolidation-category">
            <h3><?= htmlspecialchars($cat) ?> <small><?= $finalInCategory ?> of <?= count($events) ?> events final</small></h3>
            <div class="table-card"><table class="score-table consolidation-table">
                <thead><tr><th>Event</th><?php foreach (CONSOLIDATION_MEDALS as $medal => $label): ?><th><?= medal_icon($medal, 18) ?> <?= $label ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php foreach ($events as $event):
                    $detail = array_filter([$event['gender_label'] !== 'Open' ? $event['gender_label'] : null, $event['division'], $event['event_type']]); ?>
                    <tr>
                        <td class="consolidation-event">
                            <strong><?= htmlspecialchars($event['name']) ?></strong>
                            <?php if ($detail): ?><small><?= htmlspecialchars(implode(' · ', array_unique($detail))) ?></small><?php endif; ?>
                            <?php if ($event['submitted_at']): ?>
                                <small class="consolidation-time">Submitted <time datetime="<?= htmlspecialchars(date('c', strtotime($event['submitted_at']))) ?>"><?= htmlspecialchars($formatTime($event['submitted_at'])) ?></time><?= $event['submitted_by_name'] ? ' · ' . htmlspecialchars($event['submitted_by_name']) : '' ?></small>
                            <?php endif; ?>
                            <?php if ($event['publication_state'] === 'locked'): ?><small class="consolidation-flag">Corrected<?= $event['corrected_at'] ? ' ' . htmlspecialchars($formatTime($event['corrected_at'])) : '' ?></small><?php endif; ?>
                        </td>
                        <?php if (!$event['is_final']): ?>
                            <td colspan="3" class="consolidation-pending">Results pending</td>
                        <?php else: foreach (array_keys(CONSOLIDATION_MEDALS) as $medal):
                            $athletes = result_athlete_names($event[$medal . '_player']); ?>
                            <td class="consolidation-winner">
                                <?php if ($event[$medal . '_team']): ?>
                                    <strong><?= htmlspecialchars($event[$medal . '_team']) ?></strong>
                                    <?php if ($athletes): ?><span><?= htmlspecialchars(implode(', ', $athletes)) ?></span><?php endif; ?>
                                    <?php if ($event[$medal . '_coach']): ?><small>Coach: <?= htmlspecialchars($event[$medal . '_coach']) ?></small><?php endif; ?>
                                <?php else: ?><span class="consolidation-none">Not awarded</span><?php endif; ?>
                            </td>
                        <?php endforeach; endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
    <?php endforeach; ?>
</section>
<?php endforeach; ?>
<?php page_foot(); ?>
