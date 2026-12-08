<?php require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/medals.php';
require_once __DIR__ . '/includes/layout.php';
$pdo=db();
$sports=$pdo->query('SELECT * FROM sports WHERE active=1 ORDER BY name')->fetchAll();
$id=filter_input(INPUT_GET,'sport',FILTER_VALIDATE_INT);
$sql="SELECT r.*,e.*,s.name AS sport_name,s.icon FROM events e JOIN sports s ON s.id=e.sport_id
    LEFT JOIN results r ON r.event_id=e.id AND e.status='final' AND r.publication_state IN ('published','locked')
    WHERE e.archived_at IS NULL AND e.status<>'archived'";
$params=[];
if($id) {
    $sql.=' AND e.sport_id=?';
    $params[]=$id;
}
$sql.=" ORDER BY CASE
    WHEN COALESCE(r.gold_team, '') <> '' THEN 0
    WHEN e.status IN ('completed', 'final') THEN 1
    WHEN e.status = 'ongoing' THEN 2
    ELSE 3
END, e.scheduled_at DESC, e.name, e.id";
$stmt=$pdo->prepare($sql);
$stmt->execute($params);
$events=$stmt->fetchAll();

// Per-sport counts for the sport picker: events with published winners, out of all events.
$sportCounts=[];
foreach ($pdo->query("SELECT e.sport_id, COUNT(*) AS total,
        SUM(e.status='final' AND r.publication_state IN ('published','locked') AND COALESCE(r.gold_team,'')<>'') AS done
    FROM events e LEFT JOIN results r ON r.event_id=e.id
    WHERE e.archived_at IS NULL AND e.status<>'archived' GROUP BY e.sport_id") as $row) {
    $sportCounts[(int)$row['sport_id']]=['total'=>(int)$row['total'],'done'=>(int)$row['done']];
}
$selectedSport=null;
foreach ($sports as $sport) { if ((int)$sport['id'] === $id) { $selectedSport=$sport; break; } }
$sportLeaders=$selectedSport ? medal_standings($id) : [];

$withResults=0; $divisions=[];
foreach ($events as $e) {
    if (!empty($e['gold_team'])) $withResults++;
    [$category,$gender]=event_category_gender($e);
    $divisions[$category.' '.$gender]=[$category,$gender];
}
$divisionOrder=['Elementary'=>0,'Secondary'=>1,'Open'=>2];
uksort($divisions, fn($a,$b)=>[$divisionOrder[$divisions[$a][0]] ?? 3,$a] <=> [$divisionOrder[$divisions[$b][0]] ?? 3,$b]);
$divisionLabel=fn(string $category,string $gender)=>$category==='Open'&&$gender==='Open' ? 'Open' : ($gender==='Open' ? $category : "$category $gender");
$pending=count($events)-$withResults;
page_head(($selectedSport ? $selectedSport['name'].' ' : '').'Results','results');
?>
<section class="results-hero">
    <div class="results-hero-copy">
        <span class="eyebrow">Verified competition results</span>
        <h1><?php if ($selectedSport): ?><span class="results-hero-ic"><?= sport_icon($selectedSport['name'],$selectedSport['icon'],40) ?></span><?= htmlspecialchars($selectedSport['name']) ?> Results<?php else: ?>Event Results<?php endif; ?></h1>
        <p><?= $selectedSport ? 'Medal standing and every verified result for ' . htmlspecialchars($selectedSport['name']) . '.' : 'Every verified result from the meet. Pick a sport to see its medal standing.' ?></p>
    </div>
    <dl class="results-hero-stats">
        <div><dt>With results</dt><dd><?= $withResults ?></dd></div>
        <div class="is-pending"><dt>Awaiting</dt><dd><?= $pending ?></dd></div>
        <div><dt>Events</dt><dd><?= count($events) ?></dd></div>
    </dl>
</section>

<nav class="results-sports" aria-label="Choose a sport">
    <a class="results-sport<?= !$id ? ' is-active' : '' ?>" href="<?= app_url('results.php') ?>"<?= !$id ? ' aria-current="page"' : '' ?>><span class="results-sport-name">All sports</span></a>
    <?php foreach($sports as $sport): $c=$sportCounts[(int)$sport['id']] ?? ['total'=>0,'done'=>0]; $on=$id===(int)$sport['id']; ?>
        <a class="results-sport<?= $on ? ' is-active' : '' ?><?= $c['done'] ? '' : ' is-empty' ?>" href="<?= app_url('results.php') ?>?sport=<?= $sport['id'] ?>"<?= $on ? ' aria-current="page"' : '' ?>>
            <?= sport_icon($sport['name'],$sport['icon'],18) ?><span class="results-sport-name"><?= htmlspecialchars($sport['name']) ?></span><span class="results-sport-count" title="<?= $c['done'] ?> of <?= $c['total'] ?> events with results"><?= $c['done'] ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<?php if ($selectedSport && $sportLeaders): ?>
<section class="sport-leaderboard results-standing">
<div class="section-heading"><div><h2 class="section-title"><?= htmlspecialchars($selectedSport['name']) ?> Medal Standing</h2><p class="tally-note">Final / verified events only</p></div></div>
<div class="table-card leaderboard"><table class="score-table"><thead><tr><th><span class="th-pill">Rank</span></th><th><span class="th-pill">Area</span></th><th class="c"><?= medal_icon('gold',22) ?><span>Gold</span></th><th class="c"><?= medal_icon('silver',22) ?><span>Silver</span></th><th class="c"><?= medal_icon('bronze',22) ?><span>Bronze</span></th><th class="c"><span class="th-pill">Total</span></th></tr></thead><tbody>
<?php foreach($sportLeaders as $i=>$team): $rank=$i+1; $total=(int)$team['gold']+(int)$team['silver']+(int)$team['bronze']; $tier=$rank<=3?['','gold','silver','bronze'][$rank]:''; ?><tr class="<?= area_brand_class($team['team']) ?>"><td class="rank"><span class="rank-badge <?= $tier ?>"><?= $rank ?></span></td><td class="team"><?= area_logo_bg($team['team']) ?><strong><?= htmlspecialchars($team['team']) ?></strong></td><td class="c"><span class="count c-gold"><?= (int)$team['gold'] ?></span></td><td class="c"><span class="count c-silver"><?= (int)$team['silver'] ?></span></td><td class="c"><span class="count c-bronze"><?= (int)$team['bronze'] ?></span></td><td class="c total"><strong><?= $total ?></strong></td></tr><?php endforeach; ?>
</tbody></table></div>
</section>
<?php endif; ?>

<section class="results-browser" data-results-browser data-page-size="12" aria-label="Event results">
    <div class="results-toolbar">
        <label class="results-search">
            <span class="visually-hidden">Search results</span>
            <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="m13 13 4.5 4.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            <input type="search" placeholder="Search event, athlete, Area or coach" data-results-search autocomplete="off">
        </label>
        <div class="results-filter-row">
            <?php if (count($divisions) > 1): ?>
            <div class="results-chips" role="group" aria-label="Division">
                <button type="button" class="results-chip is-active" data-results-division="" aria-pressed="true">All divisions</button>
                <?php foreach ($divisions as $key => [$category,$gender]): ?>
                    <button type="button" class="results-chip" data-results-division="<?= htmlspecialchars($key) ?>" aria-pressed="false"><?= htmlspecialchars($divisionLabel($category,$gender)) ?></button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php if ($withResults && $pending): ?>
            <div class="results-chips results-chips--state" role="group" aria-label="Result status">
                <button type="button" class="results-chip is-active" data-results-state="" aria-pressed="true">All</button>
                <button type="button" class="results-chip" data-results-state="final" aria-pressed="false">With results</button>
                <button type="button" class="results-chip" data-results-state="pending" aria-pressed="false">Awaiting</button>
            </div>
            <?php endif; ?>
        </div>
        <p class="results-count" data-results-count aria-live="polite"></p>
    </div>

    <div class="results-grid" id="results-list">
    <?php foreach ($events as $e):
        $hasWinners = !empty($e['gold_team']);
        $schedule = $e['scheduled_at'] ? date('M j, g:i A', strtotime($e['scheduled_at'])) : null;
        [$category,$gender] = event_category_gender($e);
        $division = trim($e['division'] ?? '');
        $meta = array_filter([$id ? null : $e['sport_name'], $schedule, $e['venue'], $e['event_type'] && $e['event_type'] !== 'Individual' ? $e['event_type'] : null]);
        $extraDivision = !in_array(strtolower($division), ['', 'open', strtolower($category), strtolower("$category $gender")], true) ? $division : '';
    ?>
        <article class="result-card<?= $hasWinners ? '' : ' is-pending' ?>" data-division="<?= htmlspecialchars("$category $gender") ?>" data-state="<?= $hasWinners ? 'final' : 'pending' ?>">
            <header class="result-card-head">
                <span class="result-card-ic"><?= sport_icon($e['sport_name'], $e['icon'], 22) ?></span>
                <div class="result-card-title">
                    <h3><?= htmlspecialchars($e['name']) ?></h3>
                    <?php if ($meta || $extraDivision): ?><p><?= htmlspecialchars(implode(' · ', array_filter([$extraDivision, ...$meta]))) ?></p><?php endif; ?>
                </div>
                <span class="result-division result-division--<?= strtolower($gender) ?>"><?= htmlspecialchars($divisionLabel($category,$gender)) ?></span>
            </header>
            <?php if ($hasWinners): ?>
                <ol class="result-podium" aria-label="Medal winners">
                <?php foreach (['gold' => 'Gold', 'silver' => 'Silver', 'bronze' => 'Bronze'] as $medal => $label):
                    $entries = medal_entries($e, $medal);
                    if (!$entries): ?>
                        <li class="podium-row podium-<?= $medal ?> is-empty"><span class="podium-medal"><?= medal_icon($medal, 24) ?></span><span class="podium-who"><b>Not awarded</b></span></li>
                    <?php continue; endif;
                    foreach ($entries as $entry):
                        $team = $entry['team'];
                        $athletes = $entry['athletes'];
                        $isTeam = count($athletes) > 1;
                        $name = ($isTeam ? $team : ($athletes[0] ?? $team)) ?: 'Winner details pending';
                        $medalLabel = $label . ($isTeam ? ' medal team' : ' medalist') . ($entry['tie'] ? ' (tied)' : '');
                        $photo = result_photo_url($entry['photo'], (int)$e['id'], $medal);
                        $details = [
                            'medal' => $medal, 'medalLabel' => $medalLabel, 'name' => $name, 'athletes' => $isTeam ? $athletes : null,
                            'area' => $team, 'coach' => $entry['coach'], 'photo' => $photo,
                            'event' => $e['name'], 'sport' => $e['sport_name'], 'division' => $divisionLabel($category, $gender) . ($extraDivision ? " · $extraDivision" : ''),
                            'schedule' => $schedule ?? 'Schedule TBA', 'venue' => $e['venue'],
                        ];
                    ?>
                        <li class="podium-row podium-<?= $medal ?>">
                            <button type="button" class="podium-btn" data-winner-details="<?= htmlspecialchars(json_encode($details, JSON_INVALID_UTF8_SUBSTITUTE)) ?>" aria-haspopup="dialog" aria-label="<?= htmlspecialchars($medalLabel . ': ' . $name . ($team && $team !== $name ? ', ' . $team : '') . '. View details') ?>">
                                <span class="podium-medal"><?= medal_icon($medal, 24) ?></span>
                                <?php if ($photo): ?><img class="podium-photo" src="<?= htmlspecialchars($photo) ?>" alt="" width="34" height="34" loading="lazy"><?php endif; ?>
                                <span class="podium-who">
                                    <b><?= htmlspecialchars($name) ?><?= $entry['tie'] ? ' <em>tie</em>' : '' ?></b>
                                    <?php if ($isTeam): ?><small><?= htmlspecialchars(implode(', ', $athletes)) ?></small><?php elseif ($entry['coach']): ?><small>Coach: <?= htmlspecialchars($entry['coach']) ?></small><?php endif; ?>
                                </span>
                                <?php if ($team && $team !== $name): ?><span class="podium-area <?= area_brand_class($team) ?>"><?= htmlspecialchars(preg_replace('/^Area\s+/i', '', $team)) ?></span><?php endif; ?>
                            </button>
                        </li>
                    <?php endforeach; endforeach; ?>
                </ol>
            <?php else: ?>
                <p class="result-card-pending"><span aria-hidden="true">⏳</span> Awaiting verified results</p>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    </div>
    <p class="results-empty" data-results-empty <?= $events ? 'hidden' : '' ?>><?= $events ? 'No results match your search.' : 'No events for this sport yet.' ?></p>
    <nav class="pagination results-pagination" aria-label="Result pages" data-results-pages hidden></nav>
</section>

<dialog class="result-details-modal" id="winner-details-modal" aria-labelledby="winner-details-title">
    <button class="result-modal-close" type="button" data-modal-close aria-label="Close winner details" autofocus>×</button>
    <div class="result-details-heading">
        <div>
            <span class="result-details-medal" data-winner-medal-label></span>
            <h2 id="winner-details-title"></h2>
        </div>
        <a class="athlete-photo-trigger" data-winner-photo data-result-photo aria-haspopup="dialog" aria-label="Enlarge winner photo" hidden>
            <img class="athlete-photo" alt="" width="96" height="96">
            <span class="athlete-photo-expand"><?= icon('expand', 15) ?></span>
        </a>
    </div>
    <dl class="result-details-list">
        <?php foreach (['area' => 'Area', 'athletes' => 'Athletes', 'coach' => 'Coach', 'event' => 'Event', 'sport' => 'Sport', 'division' => 'Division', 'schedule' => 'Schedule', 'venue' => 'Venue'] as $field => $label): ?>
            <div data-winner-field="<?= $field ?>"><dt><?= $label ?></dt><dd></dd></div>
        <?php endforeach; ?>
    </dl>
</dialog>
<dialog class="result-modal" id="result-photo-modal" aria-label="Winner photo">
    <button class="result-modal-close" type="button" data-modal-close aria-label="Close photo" autofocus>×</button>
    <img id="result-modal-image" class="result-modal-image" alt="">
</dialog>
<?php page_foot();
?>
