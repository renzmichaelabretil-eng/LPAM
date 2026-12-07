<?php
require_once __DIR__ . '/db.php';

const STORED_RESULT_PHOTO = 'db';
const MAX_ATHLETES_PER_MEDAL = 30;
/** Form value for a result where no bronze medal is given; stored as an empty bronze. */
const NO_BRONZE_AWARDED = 'none';

function result_athlete_names(?string $names): array
{
    // Previous results stored a single name or a manually entered team name string.
    return preg_split('/\r?\n/', trim($names ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
}

/**
 * Everyone who won one medal of an event: the main winner, plus a tied winner when two
 * athletes or teams share the medal (for example two golds after a dead heat).
 * Only the main winner carries a photo.
 */
function medal_entries(array $row, string $medal): array
{
    $entries = [];
    if (!empty($row[$medal . '_team'])) {
        $entries[] = [
            'team' => $row[$medal . '_team'], 'athletes' => result_athlete_names($row[$medal . '_player'] ?? null),
            'coach' => $row[$medal . '_coach'] ?? '', 'photo' => $row[$medal . '_photo'] ?? null, 'tie' => false,
        ];
    }
    if (!empty($row[$medal . '_tie_team'])) {
        $entries[] = [
            'team' => $row[$medal . '_tie_team'], 'athletes' => result_athlete_names($row[$medal . '_tie_player'] ?? null),
            'coach' => $row[$medal . '_tie_coach'] ?? '', 'photo' => null, 'tie' => true,
        ];
    }
    return $entries;
}

function result_photo_url(?string $photo, int $eventId, string $medal): ?string
{
    if (!$photo) return null;
    return $photo === STORED_RESULT_PHOTO
        ? app_url('result-photo.php') . '?event=' . $eventId . '&medal=' . $medal
        : app_url($photo);
}

/** The authoritative, active delegation roster for medal entry and standings. */
function delegations(): array
{
    return db()->query('SELECT id, name FROM delegations WHERE active=1 ORDER BY id')->fetchAll();
}

/** Matches Area 2-A and Area IIA to the same logo and palette key. */
function area_brand_key(string $name): string
{
    $key = preg_replace('/[^a-z0-9]/', '', preg_replace('/^\s*area\s*/i', '', strtolower($name)));
    if (preg_match('/^(iv|v|i{1,3})([a-z]?)$/', $key, $m)) {
        $key = ['i' => 1, 'ii' => 2, 'iii' => 3, 'iv' => 4, 'v' => 5][$m[1]] . $m[2];
    }
    return $key;
}

function area_logo_path(string $name): ?string
{
    $key = area_brand_key($name);
    $path = "assets/areas/area-$key.webp";
    return $key !== '' && is_file(__DIR__ . '/../' . $path) ? $path : null;
}

/** Faded background logo for an area row on the leaderboards. */
function area_logo_bg(string $name): string
{
    $path = area_logo_path($name);
    return $path ? '<img class="team-logo" src="' . app_url($path) . '" alt="" aria-hidden="true" loading="lazy">' : '';
}

/**
 * A stable CSS class for each delegation so the official tables can carry the
 * delegation's own colour palette without storing presentation data in MySQL.
 */
function area_brand_class(string $name): string
{
    $key = area_brand_key($name);

    return in_array($key, ['1', '2a', '2b', '3', '4', '5a', '5b'], true)
        ? 'delegation-area-' . $key
        : 'delegation-default';
}

/** SQL for an event's level; older events kept it only at the start of the division text. */
const EVENT_LEVEL_SQL = "CASE WHEN e.category IN ('Elementary','Secondary') THEN e.category
    WHEN e.division LIKE 'Elementary%' THEN 'Elementary' WHEN e.division LIKE 'Secondary%' THEN 'Secondary' ELSE 'Open' END";

/** The tally levels shown on the medal tracker: query value => label. */
const MEDAL_TALLY_LEVELS = ['' => 'Overall', 'elementary' => 'Elementary', 'secondary' => 'Secondary'];

/**
 * Calculates standings from the source results, so the public tally cannot drift
 * from corrected results. Only competition results marked final are counted.
 * $level limits the tally to Elementary or Secondary events.
 */
function medal_standings(?int $sportId = null, ?string $level = null): array
{
    $level = in_array($level, ['Elementary', 'Secondary'], true) ? $level : null;
    $sportFilter = ($sportId ? ' AND e.sport_id=?' : '') . ($level ? ' AND (' . EVENT_LEVEL_SQL . ')=?' : '');
    $filterParams = array_values(array_filter([$sportId, $level]));
    $sql = "SELECT d.name AS team,
        COALESCE(m.gold, 0) AS gold, COALESCE(m.silver, 0) AS silver,
        COALESCE(m.bronze, 0) AS bronze
        FROM delegations d
        LEFT JOIN (
            SELECT team, SUM(gold) AS gold, SUM(silver) AS silver, SUM(bronze) AS bronze
            FROM (
                SELECT r.gold_team AS team, 1 AS gold, 0 AS silver, 0 AS bronze
                FROM results r JOIN events e ON e.id=r.event_id
                WHERE e.status='final' AND r.publication_state IN ('published','locked') AND r.gold_team IS NOT NULL{$sportFilter}
                UNION ALL
                SELECT r.silver_team, 0, 1, 0 FROM results r JOIN events e ON e.id=r.event_id
                WHERE e.status='final' AND r.publication_state IN ('published','locked') AND r.silver_team IS NOT NULL{$sportFilter}
                UNION ALL
                SELECT r.bronze_team, 0, 0, 1 FROM results r JOIN events e ON e.id=r.event_id
                WHERE e.status='final' AND r.publication_state IN ('published','locked') AND r.bronze_team IS NOT NULL{$sportFilter}
                UNION ALL
                SELECT r.gold_tie_team, 1, 0, 0 FROM results r JOIN events e ON e.id=r.event_id
                WHERE e.status='final' AND r.publication_state IN ('published','locked') AND r.gold_tie_team IS NOT NULL{$sportFilter}
                UNION ALL
                SELECT r.silver_tie_team, 0, 1, 0 FROM results r JOIN events e ON e.id=r.event_id
                WHERE e.status='final' AND r.publication_state IN ('published','locked') AND r.silver_tie_team IS NOT NULL{$sportFilter}
                UNION ALL
                SELECT r.bronze_tie_team, 0, 0, 1 FROM results r JOIN events e ON e.id=r.event_id
                WHERE e.status='final' AND r.publication_state IN ('published','locked') AND r.bronze_tie_team IS NOT NULL{$sportFilter}
            ) medals GROUP BY team
        ) m ON m.team=d.name
        WHERE d.active=1
        ORDER BY gold DESC, silver DESC, bronze DESC, d.name";
    $statement = db()->prepare($sql);
    $statement->execute($filterParams ? array_merge(...array_fill(0, 6, $filterParams)) : []);
    return $statement->fetchAll();
}

function medal_tally_updated_at(): ?string
{
    return db()->query("SELECT MAX(r.updated_at) FROM results r JOIN events e ON e.id=r.event_id WHERE e.status='final' AND r.publication_state IN ('published','locked')")->fetchColumn() ?: null;
}
