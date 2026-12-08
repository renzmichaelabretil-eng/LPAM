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
const CONSOLIDATION_PER_PAGE = 18; // Event cards per screen page.
const CONSOLIDATION_NO_ENTRY = [['team' => '', 'athletes' => [], 'coach' => '', 'photo' => null, 'tie' => false]];

/** "Secondary Boys · Individual" style detail line for an event. */
function consolidation_event_detail(array $event): string
{
    $detail = array_filter([$event['gender_label'] !== 'Open' ? $event['gender_label'] : null, $event['division'], $event['event_type']]);
    return implode(' · ', array_unique($detail));
}

/** "Submitted …" and "Corrected …" notes shared by the screen cards and the report. */
function consolidation_event_notes(array $event, callable $formatTime): string
{
    $html = '';
    if ($event['submitted_at']) {
        $html .= '<small class="consolidation-time">Submitted <time datetime="' . htmlspecialchars(date('c', strtotime($event['submitted_at']))) . '">'
            . htmlspecialchars($formatTime($event['submitted_at'])) . '</time>'
            . ($event['submitted_by_name'] ? ' · ' . htmlspecialchars($event['submitted_by_name']) : '') . '</small>';
    }
    if ($event['publication_state'] === 'locked') {
        $html .= '<small class="consolidation-flag">Corrected' . ($event['corrected_at'] ? ' ' . htmlspecialchars($formatTime($event['corrected_at'])) : '') . '</small>';
    }
    return $html;
}

/** On-screen winners: one card per event, grouped by sport and category. */
function render_consolidation_cards(array $groups, callable $formatTime): void
{
    foreach ($groups as $group):
        $sportFinal = array_sum(array_column($group['totals'], 0));
        $sportTotal = array_sum(array_column($group['totals'], 1)); ?>
<section class="cons-sport">
    <div class="cons-sport-head">
        <span class="cons-sport-icon"><?= sport_icon($group['sport']['name'], $group['sport']['icon'], 30) ?></span>
        <h3><?= htmlspecialchars($group['sport']['name']) ?></h3>
        <span class="cons-sport-count<?= $sportFinal === $sportTotal ? ' is-done' : '' ?>"><?= $sportFinal ?> / <?= $sportTotal ?> final</span>
    </div>
    <?php foreach ($group['categories'] as $cat => $events):
        [$finalInCategory, $totalInCategory] = $group['totals'][$cat]; ?>
        <div class="cons-category">
            <h4><?= htmlspecialchars($cat) ?> <small><?= $finalInCategory ?> of <?= $totalInCategory ?> events final</small></h4>
            <div class="cons-cards">
            <?php foreach ($events as $event): $detail = consolidation_event_detail($event); ?>
                <article class="cons-card<?= $event['is_final'] ? '' : ' is-pending' ?>">
                    <div class="cons-card-head">
                        <strong><?= htmlspecialchars($event['name']) ?></strong>
                        <?php if ($detail): ?><small><?= htmlspecialchars($detail) ?></small><?php endif; ?>
                        <?php if ($event['publication_state'] === 'locked'): ?><span class="cons-badge">Corrected</span><?php endif; ?>
                    </div>
                    <?php if (!$event['is_final']): ?>
                        <p class="cons-pending">Results pending</p>
                    <?php else: ?>
                        <ul class="cons-medals">
                        <?php foreach (CONSOLIDATION_MEDALS as $medal => $label):
                            foreach (medal_entries($event, $medal) ?: CONSOLIDATION_NO_ENTRY as $entry):
                                $team = $entry['team'];
                                $athletes = $entry['athletes'];
                                $photo = $team ? result_photo_url($entry['photo'], (int)$event['id'], $medal) : null;
                                $photoAlt = 'Photo of ' . (count($athletes) === 1 ? $athletes[0] : $team . ' ' . $label . ' winners'); ?>
                            <li class="cons-medal cons-medal--<?= $medal ?>">
                                <?php if ($photo): ?>
                                    <a class="cons-photo" href="<?= htmlspecialchars($photo) ?>" data-result-photo aria-haspopup="dialog" aria-label="Enlarge <?= htmlspecialchars(strtolower($photoAlt)) ?>">
                                        <img src="<?= htmlspecialchars($photo) ?>" alt="<?= htmlspecialchars($photoAlt) ?>" loading="lazy">
                                    </a>
                                <?php else: ?>
                                    <span class="cons-photo is-empty" title="No photo uploaded"><?= medal_icon($medal, 22) ?></span>
                                <?php endif; ?>
                                <div class="cons-medal-body">
                                    <span class="cons-medal-label"><?= $label ?><?= $entry['tie'] ? ' · tied' : '' ?></span>
                                    <?php if ($team): ?>
                                        <strong><?= htmlspecialchars($team) ?></strong>
                                        <?php if ($athletes): ?><span><?= htmlspecialchars(implode(', ', $athletes)) ?></span><?php endif; ?>
                                        <?php if ($entry['coach']): ?><small>Coach: <?= htmlspecialchars($entry['coach']) ?></small><?php endif; ?>
                                    <?php else: ?><span class="cons-none">Not awarded</span><?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if ($event['submitted_at']): ?>
                        <div class="cons-card-foot"><?= consolidation_event_notes(['publication_state' => ''] + $event, $formatTime) ?></div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</section>
    <?php endforeach;
}

/** Printable winners: one table per sport and category, photos included. */
function render_consolidation_report(array $groups, callable $formatTime): void
{
    foreach ($groups as $group):
        $sportFinal = array_sum(array_column($group['totals'], 0));
        $sportTotal = array_sum(array_column($group['totals'], 1)); ?>
<section class="r-sport">
    <h2 class="r-sport-head"><span><?= htmlspecialchars($group['sport']['name']) ?></span><small><?= $sportFinal ?> of <?= $sportTotal ?> events final</small></h2>
    <?php foreach ($group['categories'] as $cat => $events):
        [$finalInCategory, $totalInCategory] = $group['totals'][$cat]; ?>
        <table class="r-table r-winners">
            <colgroup><col class="r-col-event"><col><col><col></colgroup>
            <thead>
                <tr class="r-cat-row"><th colspan="4"><?= htmlspecialchars($cat) ?> <small><?= $finalInCategory ?> of <?= $totalInCategory ?> final</small></th></tr>
                <tr><th>Event</th><th class="r-gold">Gold</th><th class="r-silver">Silver</th><th class="r-bronze">Bronze</th></tr>
            </thead>
            <tbody>
            <?php foreach ($events as $event): $detail = consolidation_event_detail($event); ?>
                <tr<?= $event['is_final'] ? '' : ' class="is-pending"' ?>>
                    <td class="r-event">
                        <strong><?= htmlspecialchars($event['name']) ?></strong>
                        <?php if ($detail): ?><small><?= htmlspecialchars($detail) ?></small><?php endif; ?>
                        <?= consolidation_event_notes($event, $formatTime) ?>
                    </td>
                    <?php if (!$event['is_final']): ?>
                        <td colspan="3" class="r-pending">Results pending</td>
                    <?php else: foreach (CONSOLIDATION_MEDALS as $medal => $label): ?>
                        <td class="r-winner">
                        <?php foreach (medal_entries($event, $medal) ?: CONSOLIDATION_NO_ENTRY as $entry):
                            $team = $entry['team'];
                            $athletes = $entry['athletes'];
                            $photo = $team ? result_photo_url($entry['photo'], (int)$event['id'], $medal) : null; ?>
                            <div class="r-entry">
                                <?php if ($photo): ?><img class="r-photo" src="<?= htmlspecialchars($photo) ?>" alt=""><?php endif; ?>
                                <div>
                                    <?php if ($entry['tie']): ?><small class="consolidation-flag">Tied</small><?php endif; ?>
                                    <?php if ($team): ?>
                                        <strong><?= htmlspecialchars($team) ?></strong>
                                        <?php if ($athletes): ?><span><?= htmlspecialchars(implode(', ', $athletes)) ?></span><?php endif; ?>
                                        <?php if ($entry['coach']): ?><small>Coach: <?= htmlspecialchars($entry['coach']) ?></small><?php endif; ?>
                                    <?php else: ?><span class="r-none">Not awarded</span><?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        </td>
                    <?php endforeach; endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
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

// Final / total counts per category, used by both the screen and the report headings.
foreach ($groups as &$group) {
    foreach ($group['categories'] as $cat => $events) {
        $group['totals'][$cat] = [count(array_filter($events, fn($e) => $e['is_final'])), count($events)];
    }
}
unset($group);

$admin = current_admin();
$scopeLabel = ($selectedSport['name'] ?? 'All sports') . ' · ' . ($category ?? 'All categories');
$completion = $eventCount ? (int)round($finalCount / $eventCount * 100) : 0;
$areasWithMedals = count(array_filter($tally, fn($row) => $row['gold'] + $row['silver'] + $row['bronze'] > 0));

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
@page{size:A4;margin:14mm 12mm 16mm;@bottom-left{content:"Leyte Provincial Athletic Meet 2026 · Medal Consolidation Report";font:9px "Segoe UI",Arial,sans-serif;color:#6b7c70}@bottom-right{content:"Page " counter(page) " of " counter(pages);font:9px "Segoe UI",Arial,sans-serif;color:#6b7c70}}
*{box-sizing:border-box}
html{-webkit-print-color-adjust:exact;print-color-adjust:exact}
body{margin:0;font:11px/1.4 "Segoe UI",Arial,sans-serif;color:#13261a;background:#e9efe9}
.report{max-width:840px;margin:24px auto;padding:30px 34px;background:#fff;box-shadow:0 10px 40px rgba(0,0,0,.12)}
.report-toolbar{position:sticky;top:0;z-index:2;display:flex;gap:14px;align-items:center;justify-content:center;flex-wrap:wrap;padding:12px;background:#054a15;color:#fff;font-size:13px}
.report-toolbar button{font:inherit;font-weight:700;padding:8px 18px;border:0;border-radius:6px;background:#57c917;color:#06280d;cursor:pointer}
/* Letterhead */
.r-head{display:grid;grid-template-columns:auto 1fr auto;gap:16px;align-items:center;padding:0 0 14px;border-bottom:4px solid #087d24}
.r-head img{height:64px;width:auto}
.r-head .r-kicker{margin:0;font-size:9.5px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:#4f6b56}
.r-head h1{margin:2px 0 0;font-size:24px;line-height:1.1;color:#087d24;letter-spacing:-.01em}
.r-head .r-scope{margin:4px 0 0;font-size:12px;font-weight:600;color:#13261a}
.r-meta{text-align:right;font-size:9.5px;color:#4f6b56;line-height:1.55}
.r-meta b{color:#13261a}
.r-note{margin:8px 0 16px;font-size:9.5px;color:#5f6f64}
/* Summary */
.r-summary{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin:0 0 18px}
.r-summary>div{padding:9px 11px;border:1px solid #d5e6d2;border-left:4px solid #087d24;border-radius:6px;background:#f6faf5}
.r-summary b{display:block;font-size:20px;line-height:1.1;color:#087d24}
.r-summary span{font-size:9.5px;font-weight:600;color:#4f6b56}
.r-summary .r-bar{height:4px;margin-top:5px;border-radius:4px;background:#dbe9d8;overflow:hidden}
.r-summary .r-bar i{display:block;height:100%;background:#087d24}
/* Section headings */
.r-title{display:flex;align-items:baseline;justify-content:space-between;margin:0 0 8px;font-size:15px;color:#087d24}
.r-title small{font-size:9.5px;font-weight:600;color:#5f6f64}
.r-sport{margin:22px 0 0}
.r-sport-head{display:flex;justify-content:space-between;align-items:center;margin:0 0 8px;padding:7px 12px;border-radius:6px;background:#087d24;color:#fff;font-size:14px;break-after:avoid}
.r-sport-head small{font-size:9.5px;font-weight:600;opacity:.9}
/* Tables */
.r-table{width:100%;border-collapse:collapse;margin:0 0 12px}
.r-table th{padding:6px 8px;text-align:left;font-size:9px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:#13261a;background:#eef5ec;border-bottom:1px solid #c9dec5}
.r-table td{padding:7px 8px;border-bottom:1px solid #e1ece0;vertical-align:top}
.r-table tr{break-inside:avoid}
.r-table .c{text-align:center}
.r-gold{background:#fbeec2!important}.r-silver{background:#e8ecef!important}.r-bronze{background:#f5dcc8!important}
.r-tally td{font-size:11.5px}
.r-tally tbody tr:nth-child(-n+3) td{background:#fbfdf9;font-weight:700}
.r-tally .r-rank{display:inline-grid;place-items:center;width:20px;height:20px;border-radius:50%;background:#e8f1e6;font-size:10px;font-weight:800}
.r-tally tr:nth-child(1) .r-rank{background:#f2c94c}.r-tally tr:nth-child(2) .r-rank{background:#c9d1d8}.r-tally tr:nth-child(3) .r-rank{background:#dfa679}
.r-tally .r-total{font-weight:800;color:#087d24}
.r-winners{table-layout:fixed}
.r-col-event{width:28%}
.r-cat-row th{padding:5px 8px;background:#fff;border-bottom:2px solid #087d24;font-size:11px;letter-spacing:.04em;color:#087d24}
.r-cat-row small{font-weight:600;letter-spacing:0;text-transform:none;color:#5f6f64}
.r-event strong{display:block;font-size:11.5px}
.r-event small{display:block;margin-top:2px;font-size:9px;color:#5f6f64}
.r-winner{overflow-wrap:anywhere}
.r-entry{display:flex;gap:6px;align-items:flex-start}
.r-entry+.r-entry{margin-top:6px;padding-top:6px;border-top:1px dashed #d5e6d2}
.r-entry strong{display:block;font-size:11px}
.r-entry span,.r-entry small{display:block;font-size:9.5px;color:#3e5244}
.r-entry small{color:#5f6f64}
.r-photo{width:40px;height:40px;flex:none;object-fit:cover;border-radius:4px;border:1px solid #d5e6d2}
.is-pending td{background:#fafbfa}
.r-pending,.r-none{color:#7a887e;font-style:italic}
.consolidation-time{color:#054a15!important}
.consolidation-flag{color:#9a5b00!important;font-weight:700}
/* Sign-off */
.r-sign{display:grid;grid-template-columns:1fr 1fr;gap:40px;margin:34px 0 0;break-inside:avoid}
.r-sign div{font-size:10px;color:#4f6b56}
.r-sign b{display:block;margin-top:32px;padding-top:4px;border-top:1px solid #13261a;font-size:11px;color:#13261a}
@media print{body{background:#fff}.report{margin:0;padding:0;max-width:none;box-shadow:none}.report-toolbar{display:none}}
@media(max-width:640px){.report{margin:0;padding:18px}.r-head{grid-template-columns:auto 1fr}.r-meta{grid-column:1/-1;text-align:left}.r-summary{grid-template-columns:1fr 1fr}}
</style>
</head>
<body>
<div class="report-toolbar">Choose <strong>Save as PDF</strong> as the printer to download this report. <button type="button" onclick="window.print()">Save as PDF / Print</button></div>
<main class="report">
    <header class="r-head">
        <img src="<?= app_url('assets/leyte-meet-logo-web.webp') ?>" alt="">
        <div>
            <p class="r-kicker">Leyte Provincial Athletic Meet 2026</p>
            <h1>Medal Consolidation Report</h1>
            <p class="r-scope"><?= htmlspecialchars($scopeLabel) ?></p>
        </div>
        <div class="r-meta">
            Generated <b><?= date('M j, Y') ?></b><br><?= date('g:i A') ?><br>
            By <b><?= htmlspecialchars($admin['name']) ?></b>
        </div>
    </header>
    <p class="r-note">Only final, published results are counted. Results still pending are listed so nothing is missed.</p>

    <div class="r-summary">
        <div><b><?= $finalCount ?> <small style="font-size:12px;color:#5f6f64">/ <?= $eventCount ?></small></b><span>Events with final results</span><div class="r-bar"><i style="width:<?= $completion ?>%"></i></div></div>
        <div><b><?= $eventCount - $finalCount ?></b><span>Events still pending</span></div>
        <div><b><?= $medalCount ?></b><span>Medals awarded</span></div>
        <div><b><?= $completion ?>%</b><span>Complete</span></div>
    </div>

    <h2 class="r-title">Medal tally by area <small><?= htmlspecialchars($scopeLabel) ?></small></h2>
    <table class="r-table r-tally">
        <thead><tr><th style="width:9%">Rank</th><th>Area</th><th class="c r-gold" style="width:12%">Gold</th><th class="c r-silver" style="width:12%">Silver</th><th class="c r-bronze" style="width:12%">Bronze</th><th class="c" style="width:12%">Total</th></tr></thead>
        <tbody>
        <?php $rank = 0; foreach ($tally as $team => $row): $rank++; ?>
            <tr><td><span class="r-rank"><?= $rank ?></span></td><td><?= htmlspecialchars($team) ?></td><td class="c"><?= $row['gold'] ?></td><td class="c"><?= $row['silver'] ?></td><td class="c"><?= $row['bronze'] ?></td><td class="c r-total"><?= $row['gold'] + $row['silver'] + $row['bronze'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <?php if (!$groups): ?><p>No events match this sport and category.</p><?php endif; ?>
    <?php render_consolidation_report($groups, $formatTime); ?>

    <div class="r-sign">
        <div>Prepared by<b><?= htmlspecialchars($admin['name']) ?></b><?= htmlspecialchars(role_label($admin['role'])) ?></div>
        <div>Verified by<b>&nbsp;</b>Signature over printed name</div>
    </div>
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
                $pageGroups[$sportKey]['totals'] = $group['totals'];
                $pageGroups[$sportKey]['categories'][$cat][] = $event;
            }
            $index++;
        }
    }
}
$pageUrl = fn(int $number): string => $filterUrl($sportId, $category, $number > 1 ? ['page' => $number] : []) . '#consolidation-events';

page_head('Medal Consolidation');
?>
<div class="admin-hero cons-hero">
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

<form class="cons-toolbar" method="get">
    <label class="cons-field">
        <span>Sport</span>
        <select name="sport" onchange="this.form.submit()">
            <option value="">All sports</option>
            <?php foreach ($sports as $sport): ?>
                <option value="<?= (int)$sport['id'] ?>" <?= (int)$sport['id'] === $sportId ? 'selected' : '' ?>><?= htmlspecialchars($sport['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <div class="cons-field">
        <span id="consolidation-category-label">Category</span>
        <div class="results-chips" role="group" aria-labelledby="consolidation-category-label">
            <a class="results-chip <?= !$category ? 'is-active' : '' ?>" href="<?= htmlspecialchars($filterUrl($sportId, null)) ?>">All</a>
            <?php foreach (CONSOLIDATION_CATEGORIES as $cat): ?>
                <a class="results-chip <?= $category === $cat ? 'is-active' : '' ?>" href="<?= htmlspecialchars($filterUrl($sportId, $cat)) ?>"><?= $cat ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if ($category): ?><input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>"><?php endif; ?>
    <noscript><button class="btn secondary">Apply</button></noscript>
    <p class="cons-scope">Generated <?= date('M j, Y g:i A') ?> · only final, published results count.</p>
</form>

<div class="cons-stats">
    <div class="cons-stat cons-stat--progress">
        <span>Events with final results</span>
        <b><?= $finalCount ?> <small>/ <?= $eventCount ?></small></b>
        <div class="cons-bar" role="progressbar" aria-valuenow="<?= $completion ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Events complete"><i style="width:<?= $completion ?>%"></i></div>
    </div>
    <div class="cons-stat<?= $eventCount - $finalCount ? ' is-warn' : '' ?>"><span>Still pending</span><b><?= $eventCount - $finalCount ?></b></div>
    <div class="cons-stat"><span>Medals awarded</span><b><?= $medalCount ?></b></div>
    <div class="cons-stat"><span>Areas with medals</span><b><?= $areasWithMedals ?> <small>/ <?= count($tally) ?></small></b></div>
</div>

<div class="cons-layout">
    <aside class="cons-tally" aria-labelledby="cons-tally-title">
        <div class="cons-panel-head"><h2 id="cons-tally-title">Medal tally</h2><p><?= htmlspecialchars($scopeLabel) ?></p></div>
        <table class="cons-tally-table">
            <thead><tr><th scope="col">#</th><th scope="col">Area</th><th scope="col" class="c"><?= medal_icon('gold', 18) ?><span class="sr-only">Gold</span></th><th scope="col" class="c"><?= medal_icon('silver', 18) ?><span class="sr-only">Silver</span></th><th scope="col" class="c"><?= medal_icon('bronze', 18) ?><span class="sr-only">Bronze</span></th><th scope="col" class="c">Total</th></tr></thead>
            <tbody>
            <?php $rank = 0; foreach ($tally as $team => $row): $rank++; $tier = $rank <= 3 ? ['', 'gold', 'silver', 'bronze'][$rank] : '';
                $logo = area_logo_path($team); ?>
                <tr class="<?= $tier ? 'is-' . $tier : '' ?>">
                    <td><span class="cons-rank"><?= $rank ?></span></td>
                    <td class="cons-area"><?php if ($logo): ?><img src="<?= app_url($logo) ?>" alt="" width="26" height="26" loading="lazy"><?php endif; ?><span><?= htmlspecialchars($team) ?></span></td>
                    <td class="c"><?= $row['gold'] ?></td>
                    <td class="c"><?= $row['silver'] ?></td>
                    <td class="c"><?= $row['bronze'] ?></td>
                    <td class="c cons-total"><?= $row['gold'] + $row['silver'] + $row['bronze'] ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </aside>

    <section class="cons-main" id="consolidation-events" aria-labelledby="cons-events-title">
        <div class="cons-panel-head">
            <h2 id="cons-events-title">Winners by event</h2>
            <?php if ($groups): ?><p>Events <strong><?= $firstShown + 1 ?>–<?= min($firstShown + $perPage, $eventCount) ?></strong> of <strong><?= $eventCount ?></strong><?= $pageCount > 1 ? ' · page ' . $page . ' of ' . $pageCount : '' ?></p><?php endif; ?>
        </div>
        <?php if (!$groups): ?><p class="empty">No events match this sport and category.</p><?php endif; ?>
        <?php render_consolidation_cards($pageGroups, $formatTime); ?>
        <?php if ($pageCount > 1): ?>
            <nav class="pagination cons-pagination" aria-label="Consolidation pages">
                <?php if ($page > 1): ?><a href="<?= htmlspecialchars($pageUrl($page - 1)) ?>" rel="prev">‹ Prev</a><?php else: ?><span aria-disabled="true">‹ Prev</span><?php endif; ?>
                <?php for ($number = 1; $number <= $pageCount; $number++):
                    // Long lists keep the first, last and nearby pages, with gaps between.
                    if ($pageCount > 9 && $number !== 1 && $number !== $pageCount && abs($number - $page) > 2) {
                        if ($number === 2 || $number === $pageCount - 1) echo '<span class="pagination-gap" aria-hidden="true">…</span>';
                        continue;
                    } ?>
                    <?php if ($number === $page): ?><span class="active" aria-current="page"><?= $number ?></span><?php else: ?><a href="<?= htmlspecialchars($pageUrl($number)) ?>"><?= $number ?></a><?php endif; ?>
                <?php endfor; ?>
                <?php if ($page < $pageCount): ?><a href="<?= htmlspecialchars($pageUrl($page + 1)) ?>" rel="next">Next ›</a><?php else: ?><span aria-disabled="true">Next ›</span><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</div>
<dialog class="result-modal" id="result-photo-modal" aria-label="Winner photo">
    <button class="result-modal-close" type="button" data-modal-close aria-label="Close photo" autofocus>×</button>
    <img id="result-modal-image" class="result-modal-image" alt="">
</dialog>
<?php page_foot(); ?>
