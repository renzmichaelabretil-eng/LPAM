<?php
require_once __DIR__ . '/includes/medals.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/sport_details.php';

$levelKey = strtolower((string)filter_input(INPUT_GET, 'level'));
$levelKey = array_key_exists($levelKey, MEDAL_TALLY_LEVELS) ? $levelKey : '';
$levelLabel = MEDAL_TALLY_LEVELS[$levelKey];
$podium = medal_standings();
$leaders = $levelKey ? medal_standings(null, $levelLabel) : $podium;
$tallyUpdatedAt = medal_tally_updated_at();
$hasMedals = array_sum(array_map(fn($team) => (int)$team['gold'] + (int)$team['silver'] + (int)$team['bronze'], $podium)) > 0;
$sports = db()->query('SELECT * FROM sports WHERE active=1 ORDER BY name')->fetchAll();
page_head('Medal Tracker', 'medal-tracker');
?>
<div class="medal-tracker">
<section class="tracker-podium" aria-labelledby="medal-tracker-title">
<h1 id="medal-tracker-title" class="medal-tracker-title">Medal Tracker</h1>
<div class="medal-podium<?= $hasMedals ? '' : ' is-empty' ?>" role="group" aria-label="Top three delegations">
<?php if (!$hasMedals): ?>
<div class="podium-placeholder">
<?= medal_icon('gold',46) ?>
<strong>Medal standings begin<br>December 5, 2026</strong>
<span>Verified results will appear here as events conclude.</span>
</div>
<?php else: foreach ([[1,'silver'],[0,'gold'],[2,'bronze']] as [$idx,$tier]):
    $t = $podium[$idx] ?? null;
    $logo = $t ? area_logo_path($t['team']) : null; ?>
<div class="podium <?= $tier ?>">
<div class="podium-top">
<div class="podium-emblem<?= $logo ? ' has-logo' : '' ?>">
    <?php if ($logo): ?><img class="podium-area-logo" src="<?= htmlspecialchars(app_url($logo)) ?>" width="80" height="80" alt=""><?php endif; ?>
    <?= medal_icon($tier, 38) ?>
</div>
<span class="podium-team"><?= $t?htmlspecialchars($t['team']):'To be decided' ?></span>
</div>
<div class="podium-step">
<b><?= $idx+1 ?></b>
<small><?= $t?((int)$t['gold'].' Gold · '.(int)$t['silver'].' Silver · '.(int)$t['bronze'].' Bronze'):'—' ?></small>
</div>
</div>
<?php endforeach; ?>
<?php endif; ?>
</div>
</section>
<section id="medal-table">
<nav class="filters tally-levels" aria-label="Medal tally level">
<?php foreach (MEDAL_TALLY_LEVELS as $key => $label): ?><a class="filter<?= $key === $levelKey ? ' selected' : '' ?>" href="<?= htmlspecialchars(app_url('medal-tracker.php') . ($key ? '?level=' . $key : '') . '#medal-table') ?>"<?= $key === $levelKey ? ' aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach; ?>
</nav>
<div class="section-heading">
<div><h2 class="section-title"><?= $levelKey ? $levelLabel . ' Medal Table' : 'Official Medal Table' ?></h2><p class="tally-note"><?= $levelKey ? $levelLabel . ' events only · ' : '' ?>Ranked by Gold, then Silver, then Bronze · Final / verified events only<?= $tallyUpdatedAt ? ' · Updated ' . htmlspecialchars(date('M j, g:i A', strtotime($tallyUpdatedAt))) : '' ?></p></div>
<a href="<?= app_url('results.php') ?>">View all results <span class="arr"><?= icon("arrow",14) ?></span></a>
</div>
<div class="table-card leaderboard">
<table class="score-table">
<thead>
<tr>
<th><span class="th-pill">Rank</span></th>
<th><span class="th-pill">Area</span></th>
<th class="c"><?= medal_icon('gold',22) ?><span>Gold</span></th>
<th class="c"><?= medal_icon('silver',22) ?><span>Silver</span></th>
<th class="c"><?= medal_icon('bronze',22) ?><span>Bronze</span></th>
<th class="c"><span class="th-pill">Total</span></th>
</tr>
</thead>
<tbody>
<?php if (!$leaders): ?><tr>
<td colspan="6" class="empty">No medals have been published yet.</td>
</tr>
<?php endif;
foreach($leaders as $i=>$team):
    $total=$team['gold']+$team['silver']+$team['bronze'];
    $rank=$i+1;
    $tier=$rank <= 3 ? ['','gold','silver','bronze'][$rank] : ''; ?><tr class="row <?= area_brand_class($team['team']) ?> <?= $tier ? 'top top-'.$tier : '' ?>" style="--i:<?= $i ?>">
<td class="rank"><span class="rank-badge <?= $tier ?>"><?= $rank ?></span></td>
<td class="team">
<?= area_logo_bg($team['team']) ?>
<strong><?= htmlspecialchars($team['team']) ?></strong>
</td>
<td class="c"><span class="count c-gold" data-count="<?= (int)$team['gold'] ?>"><?= (int)$team['gold'] ?></span></td>
<td class="c"><span class="count c-silver" data-count="<?= (int)$team['silver'] ?>"><?= (int)$team['silver'] ?></span></td>
<td class="c"><span class="count c-bronze" data-count="<?= (int)$team['bronze'] ?>"><?= (int)$team['bronze'] ?></span></td>
<td class="c total"><strong data-count="<?= $total ?>"><?= $total ?></strong></td>
</tr>
<?php endforeach;
?></tbody>
</table>
</div>
</section>
<section class="tracker-sports">
<div class="section-heading">
<h2 class="section-title">Sports Desk</h2>
<a href="<?= app_url('results.php') ?>">Explore more results <span class="arr"><?= icon("arrow",14) ?></span></a>
</div>
<div class="grid">
<?php foreach($sports as $sport): $venue = sport_venue($sport['name']); ?><a class="sport-card" href="<?= app_url('sports.php') ?>">
<span class="sport-icon"><?= sport_icon($sport['name'],$sport['icon'],30) ?></span>
<h3>
<?= htmlspecialchars($sport['name']) ?></h3>
<p>
<?= htmlspecialchars($venue ?: ($sport['description'] ?: 'Venue to be announced.')) ?></p>
</a>
<?php endforeach;
?></div>
</section>
</div>
<?php page_foot();
?>
