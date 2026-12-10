<?php
/**
 * The certified final medal standing (2026 Leyte Provincial Sports Meet, Official Medal Standing
 * prepared by the LPSM Records & Results Recorder and noted by the Division Sports Coordinator).
 * When this is set, the public medal tables show these numbers instead of the totals computed
 * from individual event results. Paragames was a demonstration sport and is not counted.
 * Set OFFICIAL_FINAL_TALLY to [] to go back to the computed tally.
 *
 * Level => Area => [gold, silver, bronze]. Overall is Elementary plus Secondary.
 */
const OFFICIAL_FINAL_TALLY = [
    'Elementary' => [
        'Area 1' => [23, 15, 33], 'Area 2A' => [8, 15, 12], 'Area 2B' => [9, 9, 34], 'Area 3' => [11, 33, 22],
        'Area 4' => [97, 54, 23], 'Area 5A' => [10, 29, 23], 'Area 5B' => [10, 17, 28],
    ],
    'Secondary' => [
        'Area 1' => [76, 41, 46], 'Area 2A' => [5, 24, 36], 'Area 2B' => [16, 37, 39], 'Area 3' => [19, 40, 54],
        'Area 4' => [104, 73, 73], 'Area 5A' => [39, 34, 41], 'Area 5B' => [20, 29, 40],
    ],
];

const OFFICIAL_FINAL_TALLY_NOTE = 'Official final medal standing · Paragames (demonstration sport) not counted';

/** The official standing for a level (null = overall), in medal-table order, or null when none is set. */
function official_medal_standings(?string $level): ?array
{
    if (!OFFICIAL_FINAL_TALLY) return null;
    $rows = [];
    foreach (OFFICIAL_FINAL_TALLY as $tallyLevel => $areas) {
        if ($level !== null && $tallyLevel !== $level) continue;
        foreach ($areas as $team => [$gold, $silver, $bronze]) {
            $rows[$team] ??= ['team' => $team, 'gold' => 0, 'silver' => 0, 'bronze' => 0];
            $rows[$team]['gold'] += $gold;
            $rows[$team]['silver'] += $silver;
            $rows[$team]['bronze'] += $bronze;
        }
    }
    $rows = array_values($rows);
    usort($rows, fn($a, $b) => [$b['gold'], $b['silver'], $b['bronze'], $a['team']] <=> [$a['gold'], $a['silver'], $a['bronze'], $b['team']]);
    return $rows;
}
