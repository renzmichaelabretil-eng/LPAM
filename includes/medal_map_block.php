<?php
/**
 * Map of the Schools Division of Leyte, with each Area's rank and medals.
 * Follows the same Overall / Elementary / Secondary choice as the medal table (?level=).
 */
const MEDAL_MAP_MUNICIPALITIES = [
    '1' => ['Alangalang', 'Babatngon', 'Palo', 'San Miguel', 'Sta. Fe', 'Tanauan', 'Tolosa'],
    '2a' => ['Barugo', 'Capoocan', 'Carigara', 'Jaro', 'Pastrana', 'Tunga'],
    '2b' => ['Burauen', 'Dagami', 'Dulag', 'Julita', 'La Paz', 'Tabontabon'],
    '3' => ['Calubian', 'Leyte', 'San Isidro', 'Tabango', 'Villaba'],
    '4' => ['Albuera', 'Isabel', 'Kananga', 'Matag-ob', 'Merida', 'Palompon'],
    '5a' => ['Abuyog', 'Javier', 'MacArthur', 'Mahaplag', 'Mayorga'],
    '5b' => ['Bato', 'Hilongos', 'Hindang', 'Inopacan', 'Matalom'],
];
/** Cities on the map that belong to their own schools divisions. */
const MEDAL_MAP_CITIES = ['tacloban' => 'Tacloban City', 'ormoc' => 'Ormoc City', 'baybay' => 'Baybay City'];

function render_medal_map(): void
{
    $levelKey = strtolower((string)filter_input(INPUT_GET, 'level'));
    $levelKey = array_key_exists($levelKey, MEDAL_TALLY_LEVELS) ? $levelKey : '';
    $levelLabel = MEDAL_TALLY_LEVELS[$levelKey];
    $shapes = require __DIR__ . '/leyte_map_shapes.php';

    // Rank each Area the same way as the medal table: the order medal_standings() returns.
    $areas = [];
    foreach (medal_standings(null, $levelKey ? $levelLabel : null) as $i => $team) {
        $key = area_brand_key($team['team']);
        if (!isset($shapes[$key], MEDAL_MAP_MUNICIPALITIES[$key]) || isset($areas[$key])) continue;
        $gold = (int)$team['gold']; $silver = (int)$team['silver']; $bronze = (int)$team['bronze'];
        $areas[$key] = [
            'key' => $key, 'name' => $team['team'], 'rank' => $i + 1,
            'gold' => $gold, 'silver' => $silver, 'bronze' => $bronze, 'total' => $gold + $silver + $bronze,
            'logo' => ($logo = area_logo_path($team['team'])) ? app_url($logo) : null,
            'towns' => MEDAL_MAP_MUNICIPALITIES[$key],
        ];
    }
    if (!$areas) return;
    $count = count($areas);
    $hasMedals = array_sum(array_column($areas, 'total')) > 0;
    $selected = reset($areas);
    $ordinal = fn(int $n) => $n . (in_array($n % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th'));
?>
<section class="medal-map" id="medal-map" aria-labelledby="medal-map-title" data-medal-map>
<div class="section-heading">
<div><h2 class="section-title" id="medal-map-title">Medal Map</h2><p class="tally-note"><?= $levelKey ? htmlspecialchars($levelLabel) . ' events only · ' : '' ?>Select an Area on the map to see its medals</p></div>
</div>
<div class="medal-map-layout">
<div class="medal-map-canvas">
<svg viewBox="58 40 1352 2096" role="group" aria-label="Map of the Schools Division of Leyte by Area" focusable="false">
<?php foreach (MEDAL_MAP_CITIES as $key => $name): $s = $shapes[$key]; ?>
<g class="medal-map-city" transform="translate(<?= $s['x'] ?> <?= $s['y'] ?>)"><title><?= $name ?> (separate schools division)</title><path d="<?= $s['d'] ?>"/></g>
<?php endforeach; ?>
<?php foreach ($areas as $key => $a): $s = $shapes[$key]; ?>
<g class="medal-map-area <?= area_brand_class($a['name']) ?><?= $a === $selected ? ' is-selected' : '' ?>" data-area-key="<?= $key ?>" transform="translate(<?= $s['x'] ?> <?= $s['y'] ?>)" tabindex="0" role="button" aria-pressed="<?= $a === $selected ? 'true' : 'false' ?>" aria-label="<?= htmlspecialchars($a['name']) ?>: rank <?= $a['rank'] ?> of <?= $count ?>, <?= $a['gold'] ?> gold, <?= $a['silver'] ?> silver, <?= $a['bronze'] ?> bronze">
<path d="<?= $s['d'] ?>"/>
</g>
<?php endforeach; ?>
<?php foreach (MEDAL_MAP_CITIES as $key => $name): $s = $shapes[$key]; ?>
<text class="medal-map-city-label" x="<?= $s['cx'] ?>" y="<?= $s['cy'] ?>" aria-hidden="true"><?= str_replace(' City', '', $name) ?></text>
<?php endforeach; ?>
<?php foreach ($areas as $key => $a): $s = $shapes[$key]; $tier = $hasMedals && $a['rank'] <= 3 ? ['', 'gold', 'silver', 'bronze'][$a['rank']] : ''; ?>
<g class="medal-map-badge<?= $tier ? ' ' . $tier : '' ?>" transform="translate(<?= $s['cx'] ?> <?= $s['cy'] ?>)" aria-hidden="true">
<?php if ($hasMedals): ?><circle r="62"/><text y="3"><?= $a['rank'] ?></text><?php endif; ?>
<text class="medal-map-badge-name" y="<?= $hasMedals ? 112 : 0 ?>"><?= htmlspecialchars(preg_replace('/^Area\s*/i', '', $a['name'])) ?></text>
</g>
<?php endforeach; ?>
</svg>
</div>
<div class="medal-map-detail" aria-live="polite">
<div class="medal-map-card <?= area_brand_class($selected['name']) ?>" data-medal-map-card>
<div class="medal-map-card-head">
<img data-field="logo" src="<?= htmlspecialchars((string)$selected['logo']) ?>" width="72" height="72" alt=""<?= $selected['logo'] ? '' : ' hidden' ?>>
<div>
<span class="eyebrow" data-field="rank"><?= $hasMedals ? $ordinal($selected['rank']) . ' of ' . $count : 'Awaiting results' ?></span>
<h3 data-field="name"><?= htmlspecialchars($selected['name']) ?></h3>
</div>
</div>
<ul class="medal-map-counts" role="list">
<li class="gold"><?= medal_icon('gold', 30) ?><b data-field="gold"><?= $selected['gold'] ?></b><span>Gold</span></li>
<li class="silver"><?= medal_icon('silver', 30) ?><b data-field="silver"><?= $selected['silver'] ?></b><span>Silver</span></li>
<li class="bronze"><?= medal_icon('bronze', 30) ?><b data-field="bronze"><?= $selected['bronze'] ?></b><span>Bronze</span></li>
<li class="total"><b data-field="total"><?= $selected['total'] ?></b><span>Total</span></li>
</ul>
<p class="medal-map-towns"><span>Municipalities</span><span data-field="towns"><?= htmlspecialchars(implode(', ', $selected['towns'])) ?></span></p>
</div>
<ol class="medal-map-list" role="list">
<?php foreach ($areas as $key => $a): ?>
<li><button type="button" class="<?= area_brand_class($a['name']) ?>" data-area-key="<?= $key ?>" aria-pressed="<?= $a === $selected ? 'true' : 'false' ?>"><span class="medal-map-list-rank"><?= $hasMedals ? $a['rank'] : '–' ?></span><span class="medal-map-list-name"><?= htmlspecialchars($a['name']) ?></span><span class="medal-map-list-medals"><?= $a['gold'] ?>·<?= $a['silver'] ?>·<?= $a['bronze'] ?></span></button></li>
<?php endforeach; ?>
</ol>
</div>
</div>
<script type="application/json" data-medal-map-data><?= json_encode(array_map(fn($a) => $a + ['rankLabel' => $hasMedals ? $ordinal($a['rank']) . ' of ' . $count : 'Awaiting results', 'brand' => area_brand_class($a['name'])], $areas), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?></script>
</section>
<?php
}
