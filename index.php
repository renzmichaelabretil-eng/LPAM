<?php
require_once __DIR__ . '/includes/medals.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/medal_tally_block.php';
require_once __DIR__ . '/includes/medal_map_block.php';

$areas = delegations();
page_head('Home', 'home');
?>
<section class="hero" aria-labelledby="home-title">
    <span class="eyebrow">Official results portal</span>
    <h1 class="hero-title" id="home-title">
        Leyte Provincial Athletic Meet <span class="hero-title-year">2026</span>
    </h1>
    <p class="hero-description">Follow verified medal standings, sports results, event schedules, and meet updates.</p>
    <div class="hero-event-meta">
        <div class="hero-date">05—09 DECEMBER 2026 · JARO, LEYTE</div>
        <div class="games-countdown" data-games-start="<?= MEET_START_AT ?>" aria-live="polite">
            <span class="countdown-label">Opening day countdown</span>
            <div class="countdown-units"><span><b data-unit="days">--</b><small data-days-label>Days</small></span></div>
        </div>
    </div>
</section>
<div class="medal-tracker home-tally">
<?php render_medal_tally(app_url('index.php'), 'Medal Standings', 'h2'); ?>
</div>
<?php render_medal_map(); ?>
<section class="home-participation" aria-label="Meet participation">
    <ul class="meet-stats" role="list">
        <li><strong><?= count($areas) ?></strong> <span>Areas</span></li>
        <li><strong>25+</strong> <span>Sports</span></li>
        <li><strong>1,000+</strong> <span>Athletes</span></li>
    </ul>
    <h2 id="participating-areas" class="section-title">Participating Areas</h2>
    <ul class="home-areas" aria-labelledby="participating-areas" role="list">
        <?php foreach ($areas as $area): $logo = area_logo_path($area['name']); ?>
            <li>
                <?php if ($logo): ?><img src="<?= htmlspecialchars(app_url($logo)) ?>" width="96" height="96" alt="" loading="lazy"><?php endif; ?>
                <span><?= htmlspecialchars($area['name']) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<audio id="meet-soundtrack" src="<?= app_url('assets/provincial-meet-ost-128k.mp3') ?>" preload="metadata"></audio>
<button class="soundtrack-toggle" type="button" data-soundtrack-toggle aria-controls="meet-soundtrack" aria-label="Play official meet soundtrack" title="Play official meet soundtrack" hidden>
    <span class="soundtrack-disc"><img src="<?= app_url('assets/soundtrack-eagle.webp') ?>" width="40" height="40" alt=""></span>
</button>
<?php page_foot(); ?>
