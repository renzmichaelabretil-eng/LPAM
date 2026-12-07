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
const CONSOLIDATION_PER_PAGE = 16; // A 4 × 4 grid of event cards.

/** Winners by sport and category, shared by the on-screen page and the printable PDF report. */
function render_consolidation_groups(array $groups, callable $formatTime, bool $report): void
{
    foreach ($groups as $group): ?>
<section class="consolidation-sport">
    <h2 class="section-title"><?= $report ? '' : sport_icon($group['sport']['name'], $group['sport']['icon'], 24) . ' ' ?><?= htmlspecialchars($group['sport']['name']) ?></h2>
    <?php foreach ($group['categories'] as $cat => $events):
        // A paged view shows part of a category, so its counts come from the whole category.
        [$finalInCategory, $totalInCategory] = $group['totals'][$cat] ?? [count(array_filter($events, fn($event) => $event['is_final'])), count($events)]; ?>
        <div class="consolidation-category">
            <h3><?= htmlspecialchars($cat) ?> <small><?= $finalInCategory ?> of <?= $totalInCategory ?> events final</small></h3>
            <?php if (!$report): ?>
            <div class="medal-cards">
                <?php foreach ($events as $event):
                    $detail = array_filter([$event['gender_label'] !== 'Open' ? $event['gender_label'] : null, $event['division'], $event['event_type']]); ?>
                    <article class="medal-card<?= $event['is_final'] ? '' : ' is-pending' ?>">
                        <div class="medal-card-head">
                            <strong><?= htmlspecialchars($event['name']) ?></strong>
                            <?php if ($detail): ?><small><?= htmlspecialchars(implode(' · ', array_unique($detail))) ?></small><?php endif; ?>
                        </div>
                        <?php if (!$event['is_final']): ?>
                            <p class="consolidation-pending">Results pending</p>
                        <?php else: ?>
                            <ul class="medal-card-medals">
                            <?php foreach (CONSOLIDATION_MEDALS as $medal => $label):
                                foreach (medal_entries($event, $medal) ?: [['team' => '', 'athletes' => [], 'coach' => '', 'photo' => null, 'tie' => false]] as $entry):
                                $team = $entry['team'];
                                $athletes = $entry['athletes'];
                                $photo = $team ? result_photo_url($entry['photo'], (int)$event['id'], $medal) : null;
                                $photoAlt = 'Photo of ' . (count($athletes) === 1 ? $athletes[0] : $team . ' ' . $label . ' winners'); ?>
                                <li class="medal-card-medal">
                                    <?php if ($photo): ?>
                                        <a class="consolidation-photo-link" href="<?= htmlspecialchars($photo) ?>" data-result-photo aria-haspopup="dialog" aria-label="Enlarge <?= htmlspecialchars(strtolower($photoAlt)) ?>">
                                            <img class="medal-card-photo" src="<?= htmlspecialchars($photo) ?>" alt="<?= htmlspecialchars($photoAlt) ?>" loading="lazy">
                                        </a>
                                    <?php else: ?>
                                        <span class="medal-card-photo is-empty" title="No photo uploaded"><?= medal_icon($medal, 22) ?></span>
                                    <?php endif; ?>
                                    <div>
                                        <span class="medal-card-label"><?= medal_icon($medal, 14) ?><?= $label ?><?= $entry['tie'] ? ' (tied)' : '' ?></span>
                                        <?php if ($team): ?>
                                            <strong><?= htmlspecialchars($team) ?></strong>
                                            <?php if ($athletes): ?><span><?= htmlspecialchars(implode(', ', $athletes)) ?></span><?php endif; ?>
                                            <?php if ($entry['coach']): ?><small>Coach: <?= htmlspecialchars($entry['coach']) ?></small><?php endif; ?>
                                        <?php else: ?><span class="consolidation-none">Not awarded</span><?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <?php if ($event['submitted_at'] || $event['publication_state'] === 'locked'): ?>
                            <div class="medal-card-foot">
                                <?php if ($event['submitted_at']): ?>
                                    <small class="consolidation-time">Submitted <time datetime="<?= htmlspecialchars(date('c', strtotime($event['submitted_at']))) ?>"><?= htmlspecialchars($formatTime($event['submitted_at'])) ?></time><?= $event['submitted_by_name'] ? ' · ' . htmlspecialchars($event['submitted_by_name']) : '' ?></small>
                                <?php endif; ?>
                                <?php if ($event['publication_state'] === 'locked'): ?><small class="consolidation-flag">Corrected<?= $event['corrected_at'] ? ' ' . htmlspecialchars($formatTime($event['corrected_at'])) : '' ?></small><?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="table-card"><table class="score-table consolidation-table">
                <thead><tr><th>Event</th><?php foreach (CONSOLIDATION_MEDALS as $medal => $label): ?><th><?= $report ? '' : medal_icon($medal, 18) . ' ' ?><?= $label ?></th><?php endforeach; ?></tr></thead>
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
                        <?php else: foreach (array_keys(CONSOLIDATION_MEDALS) as $medal): ?>
                            <td class="consolidation-winner">
                            <?php foreach (medal_entries($event, $medal) ?: [['team' => '', 'athletes' => [], 'coach' => '', 'photo' => null, 'tie' => false]] as $entry):
                                $team = $entry['team'];
                                $athletes = $entry['athletes'];
                                $photo = $team ? result_photo_url($entry['photo'], (int)$event['id'], $medal) : null;
                                $photoAlt = 'Photo of ' . (count($athletes) === 1 ? $athletes[0] : $team . ' ' . CONSOLIDATION_MEDALS[$medal] . ' winners'); ?>
                                <?php if ($entry['tie']): ?><small class="consolidation-flag">Tied</small><?php endif; ?>
                                <?php if ($team): ?>
                                    <?php if ($photo && $report): ?>
                                        <img class="consolidation-photo" src="<?= htmlspecialchars($photo) ?>" alt="<?= htmlspecialchars($photoAlt) ?>">
                                    <?php elseif ($photo): ?>
                                        <a class="consolidation-photo-link" href="<?= htmlspecialchars($photo) ?>" data-result-photo aria-haspopup="dialog" aria-label="Enlarge <?= htmlspecialchars(strtolower($photoAlt)) ?>">
                                            <img class="consolidation-photo" src="<?= htmlspecialchars($photo) ?>" alt="<?= htmlspecialchars($photoAlt) ?>" loading="lazy">
                                        </a>
                                    <?php endif; ?>
                                    <strong><?= htmlspecialchars($team) ?></strong>
                                    <?php if ($athletes): ?><span><?= htmlspecialchars(implode(', ', $athletes)) ?></span><?php endif; ?>
                                    <?php if ($entry['coach']): ?><small>Coach: <?= htmlspecialchars($entry['coach']) ?></small><?php endif; ?>
                                    <?php if (!$photo && !$entry['tie']): ?><small class="consolidation-none">No photo uploaded</small><?php endif; ?>
                                <?php else: ?><span class="consolidation-none">Not awarded</span><?php endif; ?>
                            <?php endforeach; ?>
                            </td>
                        <?php endforeach; endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</section>
    <?php endforeach;
}

$pdo = db();
$sports = $pdo->query('SELECT id, name, icon FROM sports WHERE active=1 ORDER BY name')->fetchAll();
$sportId = filter_input(INPUT_GET, 'sport', FILTER_VALIDATE_INT) ?: null;
$category = in_array($_GET['category'] ?? '', CONSOLIDATION_CATEGORIES, true) ? $_GET['category'] : null;

// Only results that are final and published (or locked after a correction) count as medals.
$sql = "SELECT e.id, e.sport_id, e.name, e.division, e.category, e.gender, e.event_type, e.status,
        s.name AS sport_name, s.icon, r.publication_state, r.updated_at AS result_updated_at,
        r.gold_team, r.gold_player, r.gold_coach, r.gold_photo, r.silver_team, r.silver_player, r.silver_coach, r.silver_photo,
        r.bronze_team, r.bronze_player, r.bronze_coach, r.bronze_photo,
        r.gold_tie_team, r.gold_tie_player, r.gold_tie_coach, r.silver_tie_team, r.silver_tie_player, r.silver_tie_coach,
        r.bronze_tie_team, r.bronze_tie_player, r.bronze_tie_coach,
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
            foreach (medal_entries($event, $medal) as $entry) {
                $tally[$entry['team']] ??= ['gold' => 0, 'silver' => 0, 'bronze' => 0];
                $tally[$entry['team']][$medal]++;
            }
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
                    foreach (medal_entries($event, $medal) ?: [['team' => '', 'athletes' => [], 'coach' => '', 'tie' => false]] as $entry) {
                        fputcsv($out, [...$base, $label . ($entry['tie'] ? ' (tied)' : ''), $entry['team'], implode('; ', $entry['athletes']),
                            $entry['coach'], $event['publication_state'] === 'locked' ? 'Final (corrected)' : 'Final',
                            $formatTime($event['submitted_at']), $event['submitted_by_name'] ?? '', $formatTime($event['corrected_at'])]);
                    }
                }
            }
        }
    }
    exit;
}

$admin = current_admin();
$scopeLabel = ($selectedSport['name'] ?? 'All sports') . ' · ' . ($category ?? 'All categories');

if (($_GET['export'] ?? '') === 'report') {
    // A clean, printable report. The browser's print dialog saves it as a PDF, photos included.
    $reportTitle = 'Medal Consolidation Report — ' . $scopeLabel;
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($reportTitle) ?></title>
<style>
@page{size:A4;margin:12mm}
*{box-sizing:border-box}
body{margin:0;font:12px/1.4 "Segoe UI",Arial,sans-serif;color:#12301b;background:#f3f6f3}
.report{max-width:900px;margin:0 auto;padding:24px;background:#fff}
.report-toolbar{position:sticky;top:0;display:flex;gap:12px;align-items:center;justify-content:center;padding:12px;background:#054a15;color:#fff;font-size:14px}
.report-toolbar button{font:inherit;font-weight:700;padding:8px 16px;border:0;border-radius:6px;background:#57c917;color:#06280d;cursor:pointer}
.report-head{display:flex;gap:16px;align-items:center;border-bottom:3px solid #087d24;padding-bottom:12px;margin-bottom:14px}
.report-head img{height:56px}
.report-head h1{margin:0;font-size:22px;color:#087d24}
.report-head p{margin:2px 0 0;color:#5f6f64}
.report-summary{display:flex;gap:10px;margin:0 0 16px}
.report-summary div{flex:1;border:1px solid #dcebd9;border-radius:8px;padding:8px 10px}
.report-summary b{display:block;font-size:20px;color:#087d24}
h2{font-size:18px;color:#087d24;margin:22px 0 8px;border-bottom:2px solid #087d24;padding-bottom:4px}
h3{font-size:14px;margin:12px 0 6px;color:#054a15}
h3 small{font-weight:400;color:#5f6f64}
table{width:100%;border-collapse:collapse}
.consolidation-table{table-layout:fixed}
.consolidation-table th:first-child{width:31%}
th{background:#e7f2e5;text-align:left;font-size:10px;text-transform:uppercase;letter-spacing:.06em;padding:6px}
td{border-top:1px solid #dcebd9;padding:6px;vertical-align:top}
.c{text-align:center}
tr,.consolidation-photo{break-inside:avoid}
.consolidation-event strong,.consolidation-winner strong{display:block}
.consolidation-event small,.consolidation-winner small,.consolidation-winner span{display:block;color:#5f6f64;font-size:10.5px}
.consolidation-winner span{color:#12301b}
.consolidation-time{color:#054a15!important}
.consolidation-flag{color:#9a5b00!important;font-weight:700}
.consolidation-pending,.consolidation-none{color:#5f6f64;font-style:italic}
.consolidation-photo{display:block;width:72px;height:72px;object-fit:cover;border-radius:6px;border:1px solid #dcebd9;margin:0 0 4px}
.table-card{margin:0}
.report-foot{margin-top:24px;color:#5f6f64;font-size:10px;text-align:center}
@media print{body{background:#fff}.report{padding:0;max-width:none}.report-toolbar{display:none}}
</style>
</head>
<body>
<div class="report-toolbar">Choose <strong>Save as PDF</strong> as the printer to download this report. <button type="button" onclick="window.print()">Save as PDF / Print</button></div>
<main class="report">
    <header class="report-head">
        <img src="<?= app_url('assets/leyte-meet-logo-web.png') ?>" alt="">
        <div>
            <h1>Medal Consolidation Report</h1>
            <p><?= htmlspecialchars($scopeLabel) ?> · Generated <?= date('M j, Y g:i A') ?> by <?= htmlspecialchars($admin['name']) ?></p>
            <p>Only final, published results are counted.</p>
        </div>
    </div>
    <div class="report-summary">
        <div><b><?= $finalCount ?></b>Events with final results</div>
        <div><b><?= $eventCount - $finalCount ?></b>Events still pending</div>
        <div><b><?= $medalCount ?></b>Medals awarded</div>
    </div>
    <h2>Medal tally by area</h2>
    <table>
        <thead><tr><th>Rank</th><th>Area</th><th class="c">Gold</th><th class="c">Silver</th><th class="c">Bronze</th><th class="c">Total</th></tr></thead>
        <tbody>
        <?php $rank = 0; foreach ($tally as $team => $row): $rank++; ?>
            <tr><td><?= $rank ?></td><td><strong><?= htmlspecialchars($team) ?></strong></td><td class="c"><?= $row['gold'] ?></td><td class="c"><?= $row['silver'] ?></td><td class="c"><?= $row['bronze'] ?></td><td class="c"><strong><?= $row['gold'] + $row['silver'] + $row['bronze'] ?></strong></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if (!$groups): ?><p>No events match this sport and category.</p><?php endif; ?>
    <?php render_consolidation_groups($groups, $formatTime, true); ?>
    <p class="report-foot">Leyte Provincial Athletic Meet 2026 · Medal Consolidation Report</p>
</main>
<script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
</body>
</html>
    <?php
    exit;
}

// The on-screen list is paged by event; the tally, CSV and PDF report always cover every event.
$perPage = CONSOLIDATION_PER_PAGE;
$pageCount = max(1, (int)ceil($eventCount / $perPage));
$page = min(max(1, filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1), $pageCount);
$firstShown = ($page - 1) * $perPage;
$pageGroups = [];
$index = 0;
foreach ($groups as $sportKey => $group) {
    foreach ($group['categories'] as $cat => $events) {
        foreach ($events as $event) {
            if ($index >= $firstShown && $index < $firstShown + $perPage) {
                $pageGroups[$sportKey]['sport'] ??= $group['sport'];
                $pageGroups[$sportKey]['totals'][$cat] ??= [count(array_filter($events, fn($e) => $e['is_final'])), count($events)];
                $pageGroups[$sportKey]['categories'][$cat][] = $event;
            }
            $index++;
        }
    }
}
$pageUrl = fn(int $number): string => $filterUrl($sportId, $category, $number > 1 ? ['page' => $number] : []) . '#consolidation-events';

page_head('Medal Consolidation');
?>
<div class="admin-hero">
    <div>
        <span class="eyebrow">Official medal winners · read only</span>
        <h1>Medal Consolidation</h1>
        <p class="admin-subtitle">Signed in as <?= htmlspecialchars($admin['name']) ?> · <?= htmlspecialchars(role_label($admin['role'])) ?></p>
    </div>
    <div class="consolidation-actions">
        <a class="btn" href="<?= htmlspecialchars($filterUrl($sportId, $category, ['export' => 'report'])) ?>" target="_blank" rel="noopener">Download PDF report</a>
        <a class="btn secondary" href="<?= htmlspecialchars($filterUrl($sportId, $category, ['export' => 'csv'])) ?>">Download CSV</a>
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
        <thead><tr><th><span class="th-pill">Rank</span></th><th><span class="th-pill">Area</span></th><th class="c"><?= medal_icon('gold', 22) ?><span>Gold</span></th><th class="c"><?= medal_icon('silver', 22) ?><span>Silver</span></th><th class="c"><?= medal_icon('bronze', 22) ?><span>Bronze</span></th><th class="c"><span class="th-pill">Total</span></th></tr></thead>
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
<?php if ($groups): ?>
    <p class="consolidation-scope" id="consolidation-events">
        Showing events <strong><?= $firstShown + 1 ?>–<?= min($firstShown + $perPage, $eventCount) ?></strong> of <strong><?= $eventCount ?></strong><?= $pageCount > 1 ? ' · page ' . $page . ' of ' . $pageCount : '' ?>.
    </p>
<?php endif; ?>
<?php render_consolidation_groups($pageGroups, $formatTime, false); ?>
<?php if ($pageCount > 1): ?>
    <nav class="pagination" aria-label="Consolidation pages">
        <?php if ($page > 1): ?><a href="<?= htmlspecialchars($pageUrl($page - 1)) ?>" rel="prev">Previous</a><?php else: ?><span aria-disabled="true">Previous</span><?php endif; ?>
        <?php for ($number = 1; $number <= $pageCount; $number++):
            // Long lists keep the first, last and nearby pages, with gaps between.
            if ($pageCount > 9 && $number !== 1 && $number !== $pageCount && abs($number - $page) > 2) {
                if ($number === 2 || $number === $pageCount - 1) echo '<span class="pagination-gap" aria-hidden="true">…</span>';
                continue;
            } ?>
            <?php if ($number === $page): ?><span class="active" aria-current="page"><?= $number ?></span><?php else: ?><a href="<?= htmlspecialchars($pageUrl($number)) ?>"><?= $number ?></a><?php endif; ?>
        <?php endfor; ?>
        <?php if ($page < $pageCount): ?><a href="<?= htmlspecialchars($pageUrl($page + 1)) ?>" rel="next">Next</a><?php else: ?><span aria-disabled="true">Next</span><?php endif; ?>
    </nav>
<?php endif; ?>
<dialog class="result-modal" id="result-photo-modal" aria-label="Winner photo">
    <button class="result-modal-close" type="button" data-modal-close aria-label="Close photo" autofocus>×</button>
    <img id="result-modal-image" class="result-modal-image" alt="">
</dialog>
<?php page_foot(); ?>
