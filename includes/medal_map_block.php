<?php
require_once __DIR__ . '/official_tally.php';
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
/** Where each Area's label sits (map units): the widest open part of each Area, clear of the city labels. */
const MEDAL_MAP_PINS = [
    '1' => [915, 600], '2a' => [760, 450], '2b' => [980, 930], '3' => [275, 380],
    '4' => [320, 900], '5a' => [1150, 1330], '5b' => [865, 1800],
];

function render_medal_map(): void
{
    $levelKey = strtolower((string)filter_input(INPUT_GET, 'level'));
    $levelKey = array_key_exists($levelKey, MEDAL_TALLY_LEVELS) ? $levelKey : '';
    $levelLabel = MEDAL_TALLY_LEVELS[$levelKey];
    $shapes = require __DIR__ . '/leyte_map_shapes.php';

    // Rank each Area the same way as the medal table: the official standing when set, else medal_standings().
    $level = $levelKey ? $levelLabel : null;
    $areas = [];
    foreach (official_medal_standings($level) ?? medal_standings(null, $level) as $i => $team) {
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
<defs>
<pattern id="medal-map-sea" width="44" height="44" patternUnits="userSpaceOnUse"><circle cx="4" cy="4" r="2.6" fill="#ffffff"/></pattern>
<pattern id="medal-map-hatch" width="20" height="20" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="20" height="20" fill="#eef2ef"/><rect width="7" height="20" fill="#dde4df"/></pattern>
<linearGradient id="medal-map-sheen" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff" stop-opacity=".32"/><stop offset=".5" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity=".16"/></linearGradient>
</defs>
<rect class="medal-map-sea" x="58" y="40" width="1352" height="2096" fill="url(#medal-map-sea)"/>
<g class="medal-map-compass" transform="translate(1290 170)" aria-hidden="true"><circle r="70"/><path d="M0-56 18 0H-18Z" class="north"/><path d="M0 56 18 0H-18Z"/><text y="-88">N</text></g>
<g class="medal-map-land">
<?php foreach (MEDAL_MAP_CITIES as $key => $name): $s = $shapes[$key]; ?>
<g class="medal-map-city" transform="translate(<?= $s['x'] ?> <?= $s['y'] ?>)"><title><?= $name ?> (separate schools division)</title><path d="<?= $s['d'] ?>"/></g>
<?php endforeach; ?>
<?php foreach ($areas as $key => $a): $s = $shapes[$key]; ?>
<g class="medal-map-area <?= area_brand_class($a['name']) ?><?= $a === $selected ? ' is-selected' : '' ?>" data-area-key="<?= $key ?>" transform="translate(<?= $s['x'] ?> <?= $s['y'] ?>)" tabindex="0" role="button" aria-pressed="<?= $a === $selected ? 'true' : 'false' ?>" aria-label="<?= htmlspecialchars($a['name']) ?>: rank <?= $a['rank'] ?> of <?= $count ?>, <?= $a['gold'] ?> gold, <?= $a['silver'] ?> silver, <?= $a['bronze'] ?> bronze">
<path d="<?= $s['d'] ?>"/><path class="medal-map-sheen" d="<?= $s['d'] ?>"/></g>
<?php endforeach; ?>
</g>
<?php foreach (MEDAL_MAP_CITIES as $key => $name): $s = $shapes[$key]; ?>
<text class="medal-map-city-label" x="<?= $s['cx'] + ($key === 'tacloban' ? 40 : 0) ?>" y="<?= $s['cy'] ?>" aria-hidden="true"><?= str_replace(' City', '', $name) ?></text>
<?php endforeach; ?>
<?php foreach ($areas as $key => $a): $s = $shapes[$key]; [$px, $py] = MEDAL_MAP_PINS[$key] ?? [$s['cx'], $s['cy']]; $tier = $hasMedals && $a['rank'] <= 3 ? ['', 'gold', 'silver', 'bronze'][$a['rank']] : ''; $short = strtoupper(preg_replace('/^Area\s*/i', '', $a['name'])); ?>
<g class="medal-map-badge <?= area_brand_class($a['name']) ?><?= $tier ? ' ' . $tier : '' ?><?= $hasMedals ? '' : ' is-unranked' ?>" transform="translate(<?= $px ?> <?= $py ?>)" aria-hidden="true">
<rect class="medal-map-pill" x="<?= $hasMedals ? -78 : -58 ?>" y="-29" width="<?= $hasMedals ? 156 : 116 ?>" height="58" rx="29"/>
<?php if ($hasMedals): ?><circle class="medal-map-rank" cx="-49" r="23"/><text class="medal-map-rank-number" x="-49" y="1"><?= $a['rank'] ?></text><?php endif; ?>
<text class="medal-map-badge-name" x="<?= $hasMedals ? 18 : 0 ?>" y="1"><?= htmlspecialchars($short) ?></text>
</g>
<?php endforeach; ?>
<g class="medal-map-legend" transform="translate(110 1840)" aria-hidden="true">
<rect width="440" height="<?= $hasMedals ? 250 : 120 ?>" rx="28"/>
<text class="medal-map-legend-title" x="34" y="58">LEYTE DIVISION</text>
<?php if ($hasMedals): foreach (['gold' => 'Rank 1', 'silver' => 'Rank 2', 'bronze' => 'Rank 3'] as $i => $label): $row = array_search($i, ['gold', 'silver', 'bronze'], true); ?>
<circle class="medal-map-legend-dot <?= $i ?>" cx="54" cy="<?= 112 + $row * 46 ?>" r="15"/><text x="86" y="<?= 112 + $row * 46 ?>"><?= $label ?></text>
<?php endforeach; endif; ?>
<rect class="medal-map-legend-city" x="250" y="<?= $hasMedals ? 97 : 80 ?>" width="34" height="30" rx="6"/><text x="298" y="<?= $hasMedals ? 112 : 95 ?>">City</text>
</g>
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
