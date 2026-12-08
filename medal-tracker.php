<?php
require_once __DIR__ . '/includes/medals.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/sport_details.php';
require_once __DIR__ . '/includes/medal_tally_block.php';

$sports = db()->query('SELECT * FROM sports WHERE active=1 ORDER BY name')->fetchAll();
page_head('Medal Tracker', 'medal-tracker');
?>
<div class="medal-tracker">
<?php render_medal_tally(app_url('medal-tracker.php')); ?>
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
