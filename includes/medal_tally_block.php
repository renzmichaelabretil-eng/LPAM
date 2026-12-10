<?php
require_once __DIR__ . '/official_tally.php';
/**
 * Podium and official medal table, shown on the homepage and the Medal Tracker page.
 * $pageUrl is where the Overall / Elementary / Secondary links point.
 */
function render_medal_tally(string $pageUrl, string $title = 'Medal Tracker', string $titleTag = 'h1'): void
{
    $levelKey = strtolower((string)filter_input(INPUT_GET, 'level'));
    $levelKey = array_key_exists($levelKey, MEDAL_TALLY_LEVELS) ? $levelKey : '';
    $levelLabel = MEDAL_TALLY_LEVELS[$levelKey];
    // The certified final standing replaces the computed tally once it is set.
    $official = official_medal_standings(null);
    $podium = $official ?? medal_standings();
    $leaders = $levelKey ? ($official ? official_medal_standings($levelLabel) : medal_standings(null, $levelLabel)) : $podium;
    $tallyUpdatedAt = $official ? null : medal_tally_updated_at();
    $hasMedals = array_sum(array_map(fn($team) => (int)$team['gold'] + (int)$team['silver'] + (int)$team['bronze'], $podium)) > 0;
?>
<section class="tracker-podium" aria-labelledby="medal-tracker-title">
<<?= $titleTag ?> id="medal-tracker-title" class="medal-tracker-title"><?= htmlspecialchars($title) ?></<?= $titleTag ?>>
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
<?php foreach (MEDAL_TALLY_LEVELS as $key => $label): ?><a class="filter<?= $key === $levelKey ? ' selected' : '' ?>" href="<?= htmlspecialchars($pageUrl . ($key ? '?level=' . $key : '') . '#medal-table') ?>"<?= $key === $levelKey ? ' aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach; ?>
</nav>
<div class="section-heading">
<div><h2 class="section-title"><?= $levelKey ? $levelLabel . ' Medal Table' : 'Official Medal Table' ?></h2><p class="tally-note"><?= $levelKey ? $levelLabel . ' events only · ' : '' ?>Ranked by Gold, then Silver, then Bronze · <?= $official ? htmlspecialchars(OFFICIAL_FINAL_TALLY_NOTE) : 'Final / verified events only' ?><?= $tallyUpdatedAt ? ' · Updated ' . htmlspecialchars(date('M j, g:i A', strtotime($tallyUpdatedAt))) : '' ?></p></div>
<div class="tally-actions">
<?php if ($leaders): ?>
<span class="tally-share" data-tally-share
    data-title="<?= htmlspecialchars($levelKey ? $levelLabel . ' Medal Table' : 'Official Medal Table') ?>"
    data-updated="<?= $tallyUpdatedAt ? htmlspecialchars(date('F j, Y · g:i A', strtotime($tallyUpdatedAt))) : '' ?>"
    data-level="<?= htmlspecialchars($levelKey) ?>"
    data-logo="<?= htmlspecialchars(app_url('assets/leyte-meet-logo-web.png')) ?>" hidden>
<button type="button" class="tally-share-btn" data-tally-copy><?= icon('copy', 15) ?><span>Copy image</span></button>
<button type="button" class="tally-share-btn" data-tally-download><?= icon('download', 15) ?><span>Download</span></button>
<span class="tally-share-status" role="status" aria-live="polite"></span>
</span>
<?php endif; ?>
<a href="<?= app_url('results.php') ?>">View all results <span class="arr"><?= icon("arrow",14) ?></span></a>
</div>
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
<?php
}
