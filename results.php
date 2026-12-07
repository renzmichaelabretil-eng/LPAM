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
$selectedSport=null;
foreach ($sports as $sport) { if ((int)$sport['id'] === $id) { $selectedSport=$sport; break; } }
$sportLeaders=$selectedSport ? medal_standings($id) : [];
page_head('Event Results','results');
?>
<div class="admin-hero">
<div>
<span class="eyebrow">Verified competition results</span>
<h1>Event Results</h1>
</div>
</div>
<div class="filters">
<a class="filter
<?= !$id?'selected':'' ?>" href="<?= app_url('results.php') ?>">All sports</a>
<?php foreach($sports as $sport): ?><a class="filter
<?= $id===$sport['id']?'selected':'' ?>" href="<?= app_url('results.php') ?>?sport=<?= $sport['id'] ?>">
<?= sport_icon($sport['name'],$sport['icon'],16) ?><?= htmlspecialchars($sport['name']) ?></a>
<?php endforeach;
?></div>
<div class="content-tools" data-content-controls data-target="#results-list" data-item=".event-card" data-page-size="8"><label class="content-search"><span>Search results</span><input type="search" placeholder="Event, sport, Area, athlete, or coach"></label><button type="button" class="btn" data-search-button>Search</button><button type="button" class="btn secondary" data-list-toggle data-label="results" aria-expanded="true">Hide results</button><p class="content-count" data-content-count></p></div>
<?php if ($selectedSport): ?>
<section class="sport-leaderboard">
<div class="section-heading"><div><h2 class="section-title"><?= sport_icon($selectedSport['name'],$selectedSport['icon'],24) ?> <?= htmlspecialchars($selectedSport['name']) ?> Medal Standing</h2><p class="tally-note">Final / verified events only</p></div></div>
<div class="table-card leaderboard"><table class="score-table"><thead><tr><th><span class="th-pill">Rank</span></th><th><span class="th-pill">Area</span></th><th class="c"><?= medal_icon('gold',22) ?><span>Gold</span></th><th class="c"><?= medal_icon('silver',22) ?><span>Silver</span></th><th class="c"><?= medal_icon('bronze',22) ?><span>Bronze</span></th><th class="c"><span class="th-pill">Total</span></th></tr></thead><tbody>
<?php foreach($sportLeaders as $i=>$team): $rank=$i+1; $total=(int)$team['gold']+(int)$team['silver']+(int)$team['bronze']; $tier=$rank<=3?['','gold','silver','bronze'][$rank]:''; ?><tr class="<?= area_brand_class($team['team']) ?>"><td class="rank"><span class="rank-badge <?= $tier ?>"><?= $rank ?></span></td><td class="team"><?= area_logo_bg($team['team']) ?><strong><?= htmlspecialchars($team['team']) ?></strong></td><td class="c"><span class="count c-gold"><?= (int)$team['gold'] ?></span></td><td class="c"><span class="count c-silver"><?= (int)$team['silver'] ?></span></td><td class="c"><span class="count c-bronze"><?= (int)$team['bronze'] ?></span></td><td class="c total"><strong><?= $total ?></strong></td></tr><?php endforeach; ?>
</tbody></table></div>
</section>
<?php endif; ?>
<div class="updates" id="results-list">
<?php if(!$events): ?><div class="update-card">No events match this selection.</div>
<?php endif;
foreach ($events as $e):
    $hasWinners = !empty($e['gold_team']);
    $schedule = $e['scheduled_at'] ? date('M j, g:i A', strtotime($e['scheduled_at'])) : 'Schedule TBA';
    $eventDetails = array_filter([
        $e['sport_name'],
        $schedule,
        $e['venue'],
    ]);
?>
<article class="update-card event-card<?= $hasWinners ? ' has-published-winners' : '' ?>">
    <header class="event-card-header">
        <div>
            <h3><span class="title-ic"><?= sport_icon($e['sport_name'], $e['icon'], 22) ?></span><?= htmlspecialchars($e['name']) ?></h3>
            <p><?= htmlspecialchars(implode(' · ', $eventDetails)) ?></p>
        </div>
        <span class="status <?= htmlspecialchars($e['status']) ?>"><?= $hasWinners ? 'Winners declared' : htmlspecialchars($e['status']) ?></span>
    </header>
    <?php render_event_classification($e); ?>
    <?php if ($hasWinners): ?>
        <ul class="winners" aria-label="Medal winners" role="list">
        <?php foreach (['gold' => 'Gold', 'silver' => 'Silver', 'bronze' => 'Bronze'] as $medal => $label):
            foreach (medal_entries($e, $medal) ?: [['team' => '', 'athletes' => [], 'coach' => '', 'photo' => null, 'tie' => false]] as $entry):
            $team = $entry['team'];
            $athletes = $entry['athletes'];
            $isTeam = count($athletes) > 1;
            $coach = $entry['coach'];
            $name = ($isTeam ? $team : ($athletes[0] ?? $team)) ?: ($e['gold_team'] ? 'Not awarded' : 'Winner details pending');
            $medalLabel = $label . ($isTeam ? ' medal team' : ' medalist') . ($entry['tie'] ? ' (tied)' : '');
            $photo = result_photo_url($entry['photo'], (int)$e['id'], $medal);
            $details = [
                'medal' => $medal, 'medalLabel' => $medalLabel, 'name' => $name, 'athletes' => $isTeam ? $athletes : null,
                'area' => $team, 'coach' => $coach, 'photo' => $photo,
                'event' => $e['name'], 'sport' => $e['sport_name'], 'division' => $e['division'],
                'schedule' => $schedule, 'venue' => $e['venue'],
            ];
        ?>
            <li class="winner winner-<?= $medal ?>">
                <div class="winner-copy">
                    <span class="winner-medal"><?= medal_icon($medal, 26) ?> <?= $medalLabel ?></span>
                    <h4><?= htmlspecialchars($name) ?></h4>
                    <?php if ($isTeam): ?>
                        <ul class="winner-athletes" aria-label="Winning athletes">
                            <?php foreach ($athletes as $athlete): ?><li><?= htmlspecialchars($athlete) ?></li><?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if ((!$isTeam && $athletes && $team) || $coach): ?>
                        <dl class="winner-details">
                            <?php if (!$isTeam && $athletes && $team): ?><div><dt>Area</dt><dd><?= htmlspecialchars($team) ?></dd></div><?php endif; ?>
                            <?php if ($coach): ?><div><dt>Coach</dt><dd><?= htmlspecialchars($coach) ?></dd></div><?php endif; ?>
                        </dl>
                    <?php endif; ?>
                    <button class="winner-details-trigger" type="button" data-winner-details="<?= htmlspecialchars(json_encode($details, JSON_INVALID_UTF8_SUBSTITUTE)) ?>" aria-haspopup="dialog" aria-label="View <?= htmlspecialchars(strtolower($medalLabel) . ' details for ' . $name) ?>">View details</button>
                </div>
                <?php if ($photo): ?>
                    <a class="athlete-photo-trigger" href="<?= htmlspecialchars($photo) ?>" data-result-photo aria-label="Enlarge photo of <?= htmlspecialchars($name) ?>" aria-haspopup="dialog">
                        <img class="athlete-photo" src="<?= htmlspecialchars($photo) ?>" alt="<?= htmlspecialchars('Photo of ' . $name) ?>" width="96" height="96" loading="lazy">
                        <span class="athlete-photo-expand"><?= icon('expand', 15) ?></span>
                    </a>
                <?php endif; ?>
            </li>
        <?php endforeach; endforeach; ?>
        </ul>
    <?php else: ?>
        <p class="event-result-pending">Results pending verification</p>
    <?php endif; ?>
</article>
<?php endforeach; ?>
</div>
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
