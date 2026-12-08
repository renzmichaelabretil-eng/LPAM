<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';

function app_url(string $path = '/'): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    // Admin pages live one directory deeper, but every link belongs at the app root.
    $base = str_contains($script, '/admin/') ? dirname(dirname($script)) : dirname($script);

    return rtrim($base, '/.') . '/' . ltrim($path, '/');
}

/**
 * The event's category (Elementary / Secondary / Open) and gender. Older events kept
 * both inside the division text ("Secondary Girls"), so read them from there when unset.
 */
function event_category_gender(array $event): array
{
    $category = trim($event['category'] ?? '') ?: 'Open';
    $division = trim($event['division'] ?? '');
    $gender = trim($event['gender'] ?? '') ?: 'Open';
    if ($category === 'Open' && preg_match('/^(Elementary|Secondary)(?:\s+(Boys|Girls|Mixed))?(?=\s|$)/i', $division, $legacyDivision)) {
        $category = ucfirst(strtolower($legacyDivision[1]));
        if ($gender === 'Open' && isset($legacyDivision[2])) {
            $gender = ucfirst(strtolower($legacyDivision[2]));
        }
    }
    return [$category, $gender];
}

function render_event_classification(array $event): void
{
    [$category, $gender] = event_category_gender($event);
    $division = trim($event['division'] ?? '');
    $showDivision = !in_array(strtolower($division), ['', 'open', strtolower($category), strtolower("$category $gender")], true);
    ?>
    <dl class="result-event-details">
        <div class="result-event-category"><dt>Category</dt><dd><?= htmlspecialchars($category) ?></dd></div>
        <?php if ($showDivision): ?>
            <div class="result-event-division"><dt>Division / class</dt><dd><?= htmlspecialchars($division) ?></dd></div>
        <?php endif; ?>
        <?php if ($gender !== 'Open'): ?><div><dt>Gender</dt><dd><?= htmlspecialchars($gender) ?></dd></div><?php endif; ?>
        <?php if (!empty($event['event_type'])): ?><div><dt>Event type</dt><dd><?= htmlspecialchars($event['event_type']) ?></dd></div><?php endif; ?>
    </dl>
    <?php
}

function page_head(string $title, string $active = ''): void
{
    $scriptPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $adminPage = basename($scriptPath);
    $isAdminRoute = str_contains($scriptPath, '/admin/');
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title) ?> | Leyte Provincial Athletic Meet</title>
    <link rel="icon" type="image/png" sizes="64x64" href="<?= app_url('assets/leyte-meet-favicon.png') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@500;600;700;800&amp;family=Inter:wght@400;500;600;700&amp;display=swap">
    <link rel="preload" as="image" href="<?= app_url('assets/leyte-meet-logo-web.webp') ?>" type="image/webp">
    <link rel="stylesheet" href="<?= app_url('assets/style.css') ?>?v=<?= @filemtime(__DIR__ . '/../assets/style.css') ?: 1 ?>">
</head>
<body<?= $active === 'home' ? ' class="home-page"' : '' ?>>
    <?= medal_defs() ?>
    <div class="bg-lights" aria-hidden="true"><span class="beam b1"></span><span class="beam b2"></span><span class="beam b3"></span><span class="orb o1"></span><span class="orb o2"></span></div>
    <header class="site-header<?= is_admin() ? ' site-header--admin' : '' ?>">
        <a class="brand" href="<?= app_url() ?>">
            <img class="brand-logo" src="<?= app_url('assets/leyte-meet-logo-web.webp') ?>" alt="DepEd Leyte Division Athletic Meet logo">
        </a>
        <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="site-navigation" aria-label="Open navigation menu"><span></span><span></span><span></span></button>
        <nav id="site-navigation" class="<?= is_admin() ? 'admin-nav' : '' ?>" aria-label="<?= is_admin() ? 'Admin' : 'Main' ?>">
            <?php if (is_admin()): ?>
                <?php
                $me = current_admin();
                $isDesk = $isAdminRoute && (in_array($adminPage, ['index.php', 'event.php'], true) || str_ends_with($scriptPath, '/admin/'));
                $navLink = function (string $href, string $label, bool $on) {
                    return '<a class="admin-nav-link' . ($on ? ' active' : '') . '"' . ($on ? ' aria-current="page"' : '') . ' href="' . app_url($href) . '">' . $label . '</a>';
                };
                $primary = [];
                if (can_access_results_desk()) $primary[] = $navLink('admin/', 'Results desk', $isDesk);
                if (can_access_results_desk() || can_view_consolidation()) $primary[] = $navLink('admin/progress.php', 'Progress', $isAdminRoute && $adminPage === 'progress.php');
                if (can_view_consolidation()) $primary[] = $navLink('admin/consolidation.php', 'Consolidation', $isAdminRoute && $adminPage === 'consolidation.php');
                $events = [];
                if (is_sports_admin()) {
                    $events[] = $navLink('admin/sports.php', 'Sports &amp; events', $isAdminRoute && $adminPage === 'sports.php');
                    $events[] = $navLink('admin/entry_review.php', 'Entry approvals', $isAdminRoute && $adminPage === 'entry_review.php');
                }
                if (is_area_coordinator()) $events[] = $navLink('admin/entries.php', 'My entries', $isAdminRoute && $adminPage === 'entries.php');
                $manage = [];
                if (is_super_admin()) {
                    $manage[] = $navLink('admin/areas.php', 'Areas', $isAdminRoute && $adminPage === 'areas.php');
                    $manage[] = $navLink('admin/users.php', 'Administrators', $isAdminRoute && $adminPage === 'users.php');
                    $manage[] = $navLink('admin/audit.php', 'Audit log', $isAdminRoute && $adminPage === 'audit.php');
                    $manage[] = $navLink('admin/update.php', 'Announcements', $isAdminRoute && $adminPage === 'update.php');
                }
                $manageActive = $isAdminRoute && in_array($adminPage, ['areas.php', 'users.php', 'audit.php', 'update.php'], true);
                $meName = trim($me['name'] ?? '') ?: ($me['email'] ?? 'Administrator');
                $initials = strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', preg_replace('/@.*/', '', $meName)), 0, 2))));
                ?>
                <div class="admin-nav-main">
                    <?php if ($primary): ?><div class="admin-nav-group"><span class="admin-nav-label">Results</span><?= implode('', $primary) ?></div><?php endif; ?>
                    <?php if ($events): ?><div class="admin-nav-group"><span class="admin-nav-label">Sports &amp; entries</span><?= implode('', $events) ?></div><?php endif; ?>
                    <?php if ($manage): ?>
                        <div class="admin-nav-group admin-nav-menu" data-admin-menu>
                            <button class="admin-nav-link admin-nav-more<?= $manageActive ? ' active' : '' ?>" type="button" aria-expanded="false" aria-haspopup="true"><span>Manage</span><svg width="10" height="10" viewBox="0 0 10 10" aria-hidden="true"><path d="M1.5 3.5 5 7l3.5-3.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                            <span class="admin-nav-label">Manage</span>
                            <div class="admin-nav-dropdown"><?= implode('', $manage) ?></div>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="admin-nav-account">
                    <a class="admin-nav-portal" href="<?= app_url() ?>" title="Open the public portal"><svg width="14" height="14" viewBox="0 0 16 16" aria-hidden="true"><path d="M9 2h5v5M14 2 7.5 8.5M12 9.5V13a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1h3.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Public portal</span></a>
                    <span class="admin-nav-user" title="<?= htmlspecialchars($meName) ?>">
                        <span class="admin-nav-avatar" aria-hidden="true"><?= htmlspecialchars($initials ?: 'A') ?></span>
                        <span class="admin-nav-who"><b><?= htmlspecialchars($meName) ?></b><small><?= htmlspecialchars(role_label($me['role'] ?? '')) ?></small></span>
                    </span>
                    <a class="login admin-nav-signout" href="<?= app_url('logout.php') ?>">Sign out</a>
                </div>
            <?php else: ?>
                <?php $now = time(); $meetIsLive = $now >= strtotime(MEET_START_AT) && $now < strtotime(MEET_END_AT); ?>
                <a <?= $active === 'home' ? 'class="active" aria-current="page"' : '' ?> href="<?= app_url() ?>">Home</a>
                <a <?= $active === 'medal-tracker' ? 'class="active" aria-current="page"' : '' ?> href="<?= app_url('medal-tracker.php') ?>">Medal Tracker</a>
                <a class="results-nav-link <?= $active === 'results' ? 'active' : '' ?>" href="<?= app_url('results.php') ?>">Results
                    <span class="results-live-badge" data-live-start="<?= MEET_START_AT ?>" data-live-end="<?= MEET_END_AT ?>" <?= $meetIsLive ? '' : 'hidden' ?>>Live</span>
                </a>
                <a class="<?= $active === 'sports' ? 'active' : '' ?>" href="<?= app_url('sports.php') ?>">Sports Details</a>
                <a class="<?= $active === 'calendar' ? 'active' : '' ?>" href="<?= app_url('calendar.php') ?>">Calendar</a>
                <a class="<?= $active === 'about' ? 'active' : '' ?>" href="<?= app_url('updates.php') ?>">About</a>
                <a class="login" href="<?= app_url('login.php') ?>">Admin sign in</a>
            <?php endif; ?>
        </nav>
    </header>
    <div class="top-pattern" aria-hidden="true"></div>
    <main>
    <?php
}

function page_foot(): void
{
    ?>
    </main>
    <div class="bottom-pattern" aria-hidden="true"></div>
    <footer>
        <img class="footer-deped-logo" loading="lazy" decoding="async" width="660" height="189" src="<?= app_url('assets/footer-deped-logo.webp') ?>" alt="Department of Education, Bagong Pilipinas, and Schools Division of Leyte">
        <p class="footer-copyright">© 2026 DepEd Leyte Division Athletic Meet Medal Tracker System</p>
        <img class="footer-meet-logo" loading="lazy" decoding="async" width="660" height="202" src="<?= app_url('assets/footer-meet-logo.webp') ?>" alt="Leyte Provincial Athletic Meet 2026">
    </footer>
    <script>window.csrfToken=<?= json_encode(csrf_token()) ?>;<?php if (is_admin()): ?>window.presenceUrl=<?= json_encode(app_url('admin/presence.php')) ?>;<?php endif; ?></script>
    <script src="<?= app_url('assets/app.js') ?>?v=<?= @filemtime(__DIR__ . '/../assets/app.js') ?: 1 ?>"></script>
</body>
</html>
    <?php
}

function admin_nav(string $active): void
{
    // Admin navigation is intentionally rendered only in the main site header.
}
